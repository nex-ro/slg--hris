<?php

namespace App\Services;

use App\Models\JatahCuti;
use App\Models\PemakaianCuti;
use App\Models\User;
use Carbon\Carbon;

/**
 * Periode cuti = jumlah tahun kerja penuh sejak TMK (0 = belum genap 1 tahun),
 * sama dengan "tahun ke" pada pemberian jatah otomatis.
 * Pegawai di bawah 1 tahun belum punya jatah, tetapi boleh meminjam dari jatah tahun ke-1.
 */
class PeriodeCuti
{
    /** Batas pinjaman sebelum genap 1 tahun, sudah termasuk cuti bersama. */
    public const MAKS_PINJAM_BARU = 4;

    private const JATAH_TAHUNAN = 12;

    public static function tahunPenuh($tmk, $pada = null): int
    {
        $tmk = Carbon::parse($tmk)->startOfDay();
        $pada = Carbon::parse($pada ?? now())->startOfDay();

        $tahun = 0;
        while ($tmk->copy()->addYears($tahun + 1)->lte($pada)) {
            $tahun++;
        }

        return $tahun;
    }

    public function pegawaiBaru(User $user): bool
    {
        return $user->tmk && self::tahunPenuh($user->tmk) === 0;
    }

    /** Jatah tahun ke-1 yang bisa dipinjam pegawai baru; dibuat bila belum ada. */
    public function siapkanTahunPertama(User $user): ?JatahCuti
    {
        if (!$this->pegawaiBaru($user) || !$user->active || $user->tanggal_keluar
            || Carbon::parse($user->tmk)->startOfDay()->isFuture()) {
            return null;
        }

        return JatahCuti::firstOrCreate(
            ['uid' => $user->id, 'tahun_ke' => 1],
            [
                // Tahun yang sama dengan yang dipakai perintah cuti:update-jatah, agar tidak dobel
                'tahun' => Carbon::parse($user->tmk)->addYear()->addDay()->year,
                'jumlah_cuti' => self::JATAH_TAHUNAN,
                'cuti_dipakai' => 0,
                'sisa_cuti' => self::JATAH_TAHUNAN,
                'keterangan' => 'Jatah tahun ke-1 (bisa dipinjam sebelum genap 1 tahun)',
            ]
        );
    }

    /** Sisa hari yang masih boleh dipinjam dari jatah tahun ke-1. */
    public function sisaPinjam(JatahCuti $jatah): float
    {
        $dipakai = PemakaianCuti::where('jatah_cuti_id', $jatah->id)
            ->where(fn ($q) => $q->whereNull('status_final')->orWhere('status_final', '!=', 'ditolak'))
            ->sum('jumlah_hari');

        // Pinjaman yang dicatat manual lewat jatah (tanpa riwayat pemakaian) tetap terhitung
        $dipakai = max((float) $dipakai, (float) $jatah->pinjam_tahun_prev);

        return max(0, self::MAKS_PINJAM_BARU - $dipakai);
    }

    /** Pesan penolakan bila pegawai baru melanggar aturan pinjam; null bila boleh. */
    public function tolakPinjaman(User $user, JatahCuti $jatah, float $hari, bool $abaikanBatas = false): ?string
    {
        if (!$this->pegawaiBaru($user) || (int) $jatah->tahun_ke === 0) {
            return null;
        }

        if ((int) $jatah->tahun_ke !== 1) {
            return 'Pegawai di bawah 1 tahun hanya bisa meminjam jatah tahun ke-1.';
        }

        // Input manual HRD boleh melebihi batas; setelahnya pegawai tidak bisa meminjam lagi
        if ($abaikanBatas) {
            return null;
        }

        $sisa = $this->sisaPinjam($jatah);
        if ($hari <= $sisa) {
            return null;
        }

        if ($sisa <= 0) {
            return 'Jatah pinjaman cuti sudah habis (batas ' . self::MAKS_PINJAM_BARU . ' hari sudah terpakai).';
        }

        return 'Pegawai di bawah 1 tahun hanya bisa meminjam maksimal ' . self::MAKS_PINJAM_BARU
            . ' hari (termasuk cuti bersama). Sisa pinjaman: ' . $sisa . ' hari, dibutuhkan: ' . $hari . ' hari.';
    }

    /**
     * Hari dari jatah periode ini yang sudah dipakai oleh periode sebelumnya: cuti (termasuk cuti
     * bersama, disetujui maupun diproses) yang tanggalnya sebelum periode ini mulai.
     */
    public function dipinjamSebelumnya(?JatahCuti $jatah, $tmk): float
    {
        if (!$jatah) {
            return 0;
        }

        $tercatat = (float) $jatah->pinjam_tahun_prev;
        if (!$tmk || (int) $jatah->tahun_ke < 1) {
            return $tercatat;
        }

        $mulai = Carbon::parse($tmk)->startOfDay()->addYears((int) $jatah->tahun_ke);
        $dipakai = (float) PemakaianCuti::where('jatah_cuti_id', $jatah->id)
            ->where(fn ($q) => $q->whereNull('status_final')->orWhere('status_final', '!=', 'ditolak'))
            ->whereDate('tanggal_mulai', '<', $mulai->toDateString())
            ->sum('jumlah_hari');

        // Pinjaman yang dicatat manual tanpa data pemakaian tetap terhitung
        return max($tercatat, $dipakai);
    }

    /**
     * Data kartu jatah pada halaman cuti pegawai. Urutan tetap:
     * [0] periode berjalan, [1] periode berikutnya, [2] periode sebelumnya (bila ada).
     *
     * @return array{jatahCuti: list<array>, periodInfo: array}
     */
    public function ringkasan(User $user): array
    {
        $today = now()->startOfDay();
        $tmk = ($user->tmk ? Carbon::parse($user->tmk) : $today->copy())->startOfDay();
        $years = self::tahunPenuh($tmk);
        $baru = $this->pegawaiBaru($user);

        $mulai = $tmk->copy()->addYears($years);
        $selesai = $mulai->copy()->addYear()->subDay();

        $kursor = $mulai->copy();
        $months = 0;
        while ($kursor->copy()->addMonth()->lte($today)) {
            $kursor->addMonth();
            $months++;
        }
        $masaKerja = [
            'tmk' => $user->tmk,
            'masa_kerja_tahun' => $years,
            'masa_kerja_bulan' => $months,
            'masa_kerja_hari' => max(0, (int) $kursor->diffInDays($today, false)),
            'total_hari_kerja' => max(0, (int) $tmk->diffInDays($today, false)),
        ];

        $this->siapkanTahunPertama($user);
        $cari = fn (int $periode) => JatahCuti::where('uid', $user->id)->where('tahun_ke', $periode)->first();
        $range = fn (Carbon $a, Carbon $b) => $a->format('d M Y') . ' - ' . $b->format('d M Y');

        $baris = fn (?JatahCuti $j, int $periode, array $extra) => $extra + [
            'id' => $j?->id,
            'tahun' => $j?->tahun,
            'tahun_ke' => $periode,
            'jumlah_cuti' => $j->jumlah_cuti ?? 0,
            'cuti_dipakai' => $j->cuti_dipakai ?? 0,
            'cuti_reserved' => $j->cuti_reserved ?? 0,
            'sisa_cuti' => $j->sisa_cuti ?? 0,
            'dipinjam_sebelumnya' => $this->dipinjamSebelumnya($j, $user->tmk),
            'pinjam_tahun_2' => $j->pinjam_tahun_next ?? 0,
            'cuti_bersama' => $j->cuti_bersama ?? 0,
            'is_current' => false,
            'is_borrowable' => false,
            'is_periode_0' => false,
            'is_empty' => !$j,
            'batas_pinjam' => null,
        ] + $masaKerja;

        $depan = $cari($years + 1);
        $batas = $baru && $depan ? min($this->sisaPinjam($depan), max(0, (float) $depan->sisa_cuti)) : null;

        $jatah = [
            $baris($cari($years), $years, [
                'is_current' => true,
                'is_periode_0' => $years === 0,
                'periode_range' => $range($mulai, $selesai),
            ]),
            $baris($depan, $years + 1, [
                'is_borrowable' => (bool) $depan && ($years > 0 || $baru),
                'batas_pinjam' => $batas,
                'label' => $years === 0 ? 'Tahun ke-1 (pinjaman)' : 'Periode ' . ($years + 1) . ' (Dapat Dipinjam)',
                'periode_range' => $range($selesai->copy()->addDay(), $selesai->copy()->addYear()),
            ]),
        ];

        if ($years > 1 && ($lalu = $cari($years - 1))) {
            $jatah[] = $baris($lalu, $years - 1, [
                'label' => 'Periode ' . ($years - 1) . ' (Sebelumnya)',
                'periode_range' => $range($mulai->copy()->subYear(), $mulai->copy()->subDay()),
            ]);
        }

        return [
            'jatahCuti' => $jatah,
            'periodInfo' => [
                'current' => $years,
                'start' => $mulai->format('d F Y'),
                'end' => $selesai->format('d F Y'),
                'is_periode_0' => $years === 0,
                'days_until_first_year' => $years === 0 ? max(0, (int) $today->diffInDays($tmk->copy()->addYear(), false)) : 0,
            ],
        ];
    }
}
