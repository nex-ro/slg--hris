<?php

namespace App\Services;

use App\Models\JatahCuti;
use App\Models\Kehadiran;
use App\Models\PemakaianCuti;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Cuti yang lahir dari input absensi (status C1 = cuti 1 hari, C2 = cuti setengah hari).
 *
 * Alur:
 *  1. Absensi diisi C1/C2        -> dibuat pengajuan cuti "diproses", kuota dipesan (reserved),
 *                                   muncul di riwayat cuti, absensi diberi keterangan "menunggu ACC HRD".
 *  2. HRD menyetujui             -> reserved pindah ke cuti_dipakai (jatah terpotong), absensi tercatat disetujui.
 *  3. HRD menolak                -> kuota dikembalikan (tidak dipotong), absensi tercatat ditolak.
 *  4. Status absensi diganti     -> pengajuan dibatalkan dan kuota dikembalikan.
 *
 * Hanya menyentuh cuti ber-sumber "absensi"; cuti lama / cuti biasa tidak diubah.
 */
class CutiAbsensi
{
    public const SUMBER = 'absensi';

    private const HARI = ['C1' => 1.0, 'C2' => 0.5];

    public function berlaku(?string $status): bool
    {
        return $status !== null && isset(self::HARI[$status]);
    }

    /** Pesan kesalahan bila C1/C2 tidak bisa diajukan; null jika aman. Tanpa efek samping. */
    public function cek(int $uid, string $tanggal, ?string $status): ?string
    {
        if (!$this->berlaku($status)) {
            return null;
        }

        $tgl = Carbon::parse($tanggal)->startOfDay();
        if ($tgl->isWeekend()) {
            return null; // akhir pekan tidak memotong jatah
        }

        $user = User::find($uid);
        if (!$user) {
            return 'Pegawai tidak ditemukan.';
        }

        $hari = self::HARI[$status];
        $jatah = $this->jatahUntuk($user, $pesan);
        if (!$jatah) {
            return $pesan;
        }

        // Pengajuan absensi di tanggal yang sama akan digantikan, jadi kuotanya dihitung kembali
        $diganti = PemakaianCuti::where('uid', $uid)->where('sumber', self::SUMBER)
            ->whereDate('tanggal_mulai', $tgl->toDateString())
            ->whereIn('status_final', ['diproses', 'disetujui'])->get();
        $kembali = $diganti->where('jatah_cuti_id', $jatah->id)->sum(fn ($p) => (float) $p->jumlah_hari);

        if ((float) $jatah->sisa_cuti + $kembali < $hari) {
            return "Sisa cuti {$user->name} tidak cukup untuk {$status}. Sisa: " . (float) $jatah->sisa_cuti . ' hari, dibutuhkan: ' . $hari . ' hari.';
        }

        // Batas pinjaman 4 hari tidak berlaku di sini: C1/C2 dari absensi belum tentu disetujui HRD
        if ($pesan = app(PeriodeCuti::class)->tolakPinjaman($user, $jatah, $hari, true)) {
            return $pesan;
        }

        $bentrok = PemakaianCuti::where('uid', $uid)
            ->where('status_final', '!=', 'ditolak')
            ->whereNotIn('id', $diganti->pluck('id'))
            ->whereDate('tanggal_mulai', '<=', $tgl->toDateString())
            ->whereDate('tanggal_selesai', '>=', $tgl->toDateString())
            ->exists();

        return $bentrok
            ? "{$user->name} sudah punya pengajuan cuti pada " . $tgl->format('d-m-Y') . '.'
            : null;
    }

    /** Buat pengajuan cuti untuk baris absensi C1/C2 yang baru. Mengembalikan pesan kesalahan atau null. */
    public function ajukan(Kehadiran $kehadiran, ?User $oleh = null): ?string
    {
        $status = $kehadiran->status;
        if (!$this->berlaku($status)) {
            return null;
        }

        $tanggal = Carbon::parse($kehadiran->tanggal)->startOfDay();
        if ($tanggal->isWeekend()) {
            return null;
        }

        if ($pesan = $this->cek((int) $kehadiran->uid, $tanggal->toDateString(), $status)) {
            return $pesan;
        }

        return DB::transaction(function () use ($kehadiran, $status, $tanggal, $oleh) {
            // Pengajuan absensi lama di tanggal yang sama (mis. C1 diganti C2) dibatalkan dahulu
            $this->lepas($kehadiran, $oleh, 'Digantikan input absensi baru');

            $user = User::find($kehadiran->uid);
            $jatah = $this->jatahUntuk($user, $pesan);
            if (!$jatah) {
                return $pesan;
            }

            $hari = self::HARI[$status];
            $pelaku = $oleh?->name ?? 'sistem';
            $cuti = PemakaianCuti::create([
                'uid' => $user->id,
                'jatah_cuti_id' => $jatah->id,
                'tanggal_mulai' => $tanggal->toDateString(),
                'tanggal_selesai' => $tanggal->toDateString(),
                'cuti_setengah_hari' => $status === 'C2',
                'jumlah_hari' => $hari,
                'alasan' => "Cuti {$status} dari input absensi",
                'tanggal_pengajuan' => now()->toDateString(),
                'status_final' => 'diproses',
                // Satu-satunya langkah ACC: HRD (siapa pun ber-role HRD; tercatat saat memutuskan)
                'status_diketahui_hrd' => 'diproses',
                'catatan' => $this->catatan("Diajukan otomatis dari input absensi {$status} oleh {$pelaku}. Menunggu ACC HRD."),
                'is_manual' => false,
                'sumber' => self::SUMBER,
                'kehadiran_id' => $kehadiran->id,
            ]);

            // Pesan kuota, sama seperti pengajuan cuti biasa
            $jatah->sisa_cuti = (float) $jatah->sisa_cuti - $hari;
            $jatah->cuti_reserved = (float) $jatah->cuti_reserved + $hari;
            $jatah->save();

            $this->tulisAbsensi($cuti, $kehadiran);

            return null;
        });
    }

    /** Dipanggil setelah status cuti berubah (disetujui / ditolak / diproses) agar absensi ikut tercatat. */
    public function sinkron(PemakaianCuti $cuti): void
    {
        if ($cuti->sumber !== self::SUMBER) {
            return;
        }

        $kehadiran = Kehadiran::firstOrNew([
            'uid' => $cuti->uid,
            'tanggal' => Carbon::parse($cuti->tanggal_mulai)->toDateString(),
        ]);
        $this->tulisAbsensi($cuti, $kehadiran);
    }

    /** Batalkan pengajuan absensi aktif pada baris ini (status absensi diganti) dan kembalikan kuota. */
    public function lepas(Kehadiran $kehadiran, ?User $oleh = null, string $alasan = 'Status absensi diubah'): void
    {
        $aktif = PemakaianCuti::where('sumber', self::SUMBER)
            ->where('uid', $kehadiran->uid)
            ->whereDate('tanggal_mulai', Carbon::parse($kehadiran->tanggal)->toDateString())
            ->whereIn('status_final', ['diproses', 'disetujui'])
            ->get();

        foreach ($aktif as $cuti) {
            $jatah = $cuti->jatahCuti;
            $hari = (float) $cuti->jumlah_hari;
            if ($jatah) {
                if ($cuti->status_final === 'disetujui') {
                    $jatah->cuti_dipakai = max(0, (float) $jatah->cuti_dipakai - $hari);
                } else {
                    $jatah->cuti_reserved = max(0, (float) $jatah->cuti_reserved - $hari);
                }
                $jatah->sisa_cuti = (float) $jatah->sisa_cuti + $hari;
                $jatah->save();
            }

            foreach (['status_diketahui_atasan', 'status_diketahui_hrd', 'status_disetujui'] as $kolom) {
                if ($cuti->$kolom) {
                    $cuti->$kolom = 'ditolak';
                }
            }
            $cuti->status_final = 'ditolak';
            $cuti->catatan = $this->catatan("Dibatalkan ({$alasan}) oleh " . ($oleh?->name ?? 'sistem') . '. Jatah dikembalikan.', $cuti->catatan);
            $cuti->save();
        }
    }

    private function tulisAbsensi(PemakaianCuti $cuti, Kehadiran $kehadiran): void
    {
        $kode = $cuti->cuti_setengah_hari ? 'C2' : 'C1';
        $hari = (float) $cuti->jumlah_hari;
        $nama = $kode === 'C1' ? 'Cuti 1 hari' : 'Cuti setengah hari';

        [$status, $keterangan] = match ($cuti->status_final) {
            'disetujui' => [$kode, "{$nama} ({$kode}) DISETUJUI HRD " . now()->format('d/m/Y H:i') . " - jatah dipotong {$hari} hari (Cuti #{$cuti->id})"],
            'ditolak' => [null, "Pengajuan {$nama} ({$kode}) DITOLAK HRD " . now()->format('d/m/Y H:i') . " - jatah tidak dipotong (Cuti #{$cuti->id})"],
            default => [$kode, "{$nama} ({$kode}) menunggu ACC HRD - jatah dipesan {$hari} hari (Cuti #{$cuti->id})"],
        };

        $kehadiran->status = $status;
        if ($status === null) {
            $kehadiran->jam_kedatangan = null;
            $kehadiran->jam_pulang = null;
        }
        $kehadiran->keterangan = $keterangan;
        $kehadiran->save();

        if ((int) $cuti->kehadiran_id !== (int) $kehadiran->id) {
            $cuti->kehadiran_id = $kehadiran->id;
            $cuti->save();
        }
    }

    /** Jatah periode berjalan; pegawai di bawah 1 tahun memakai jatah tahun ke-1 (pinjaman). */
    private function jatahUntuk(?User $user, ?string &$pesan = null): ?JatahCuti
    {
        if (!$user || !$user->tmk) {
            $pesan = 'TMK pegawai belum diisi, jatah cuti tidak dapat ditentukan.';
            return null;
        }

        $periode = PeriodeCuti::tahunPenuh($user->tmk);
        $jatah = JatahCuti::where('uid', $user->id)->where('tahun_ke', $periode)->first();
        if (!$jatah && $periode === 0) {
            $jatah = app(PeriodeCuti::class)->siapkanTahunPertama($user);
        }

        if (!$jatah) {
            $pesan = "Jatah cuti periode berjalan untuk {$user->name} belum ada.";
        }

        return $jatah;
    }

    private function catatan(string $baris, ?string $lama = null): string
    {
        return '[' . now()->format('d/m/Y H:i') . "]\n{$baris}\n\n" . ($lama ?? '');
    }
}
