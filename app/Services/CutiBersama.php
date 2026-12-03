<?php

namespace App\Services;

use App\Models\Holiday;
use App\Models\JatahCuti;
use App\Models\PemakaianCuti;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Potong cuti untuk hari libur: dari jatah periode berjalan tiap pegawai,
 * dan jika sudah habis, dari jatah periode berikutnya.
 */
class CutiBersama
{
    private const JATAH_BARU = 12;

    /** @return array{ini: int, depan: int, lewati: int} */
    public function potong(Holiday $holiday): array
    {
        $hasil = ['ini' => 0, 'depan' => 0, 'lewati' => 0];
        $tanggal = Carbon::parse($holiday->date)->startOfDay();

        // Sabtu & Minggu memang libur, tidak memotong cuti
        if ($tanggal->isWeekend()) {
            return $hasil;
        }

        $users = User::where('active', 1)->whereNull('tanggal_keluar')->get();

        foreach ($users as $user) {
            $tmk = $user->tmk ? Carbon::parse($user->tmk)->startOfDay() : null;

            if (!$tmk || $tanggal->lt($tmk)) {
                $hasil['lewati']++;
                continue;
            }

            // Penomoran periode sama dengan halaman cuti: 0 sebelum genap 1 tahun, lalu tahun penuh + 1
            $tahunPenuh = 0;
            while ($tmk->copy()->addYears($tahunPenuh + 1)->lte($tanggal)) {
                $tahunPenuh++;
            }
            $periode = $tahunPenuh < 1 ? 0 : $tahunPenuh + 1;

            $jatah = JatahCuti::where('uid', $user->id)->where('tahun_ke', $periode)->lockForUpdate()->first();
            $depan = !$jatah || (float) $jatah->sisa_cuti < 1;

            if ($depan) {
                $jatah = JatahCuti::where('uid', $user->id)->where('tahun_ke', $periode + 1)->lockForUpdate()->first()
                    ?? JatahCuti::create([
                        'uid' => $user->id,
                        'tahun_ke' => $periode + 1,
                        'tahun' => $tanggal->year + 1,
                        'jumlah_cuti' => self::JATAH_BARU,
                        'cuti_dipakai' => 0,
                        'sisa_cuti' => self::JATAH_BARU,
                        'keterangan' => 'Dibuat otomatis saat potong cuti bersama',
                    ]);
            }

            $this->ubahSaldo($jatah, 1);

            $pemakaian = PemakaianCuti::create([
                'uid' => $user->id,
                'jatah_cuti_id' => $jatah->id,
                'tanggal_mulai' => $tanggal->toDateString(),
                'tanggal_selesai' => $tanggal->toDateString(),
                'jumlah_hari' => 1,
                'alasan' => 'Cuti Bersama: ' . $holiday->name,
                'tanggal_pengajuan' => now(),
                'status_final' => 'disetujui',
            ]);

            DB::table('cuti_bersama_potongan')->insert([
                'holiday_id' => $holiday->id,
                'uid' => $user->id,
                'jatah_cuti_id' => $jatah->id,
                'pemakaian_cuti_id' => $pemakaian->id,
                'tahun_depan' => $depan,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $hasil[$depan ? 'depan' : 'ini']++;
        }

        return $hasil;
    }

    public function kembalikan(Holiday $holiday): void
    {
        $catatan = DB::table('cuti_bersama_potongan')->where('holiday_id', $holiday->id)->get();

        foreach ($catatan as $row) {
            if ($jatah = JatahCuti::find($row->jatah_cuti_id)) {
                $this->ubahSaldo($jatah, -1);
            }
            PemakaianCuti::whereKey($row->pemakaian_cuti_id)->delete();
        }

        DB::table('cuti_bersama_potongan')->where('holiday_id', $holiday->id)->delete();

        // Potongan yang dibuat sebelum ada tabel catatan
        if ($catatan->isEmpty() && Schema::hasColumn('pemakaian_cuti', 'jenis_cuti')) {
            $lama = PemakaianCuti::where('tanggal_mulai', Carbon::parse($holiday->date)->toDateString())
                ->where('jenis_cuti', 'cuti_bersama')->get();

            foreach ($lama as $pemakaian) {
                if ($jatah = JatahCuti::find($pemakaian->jatah_cuti_id)) {
                    $this->ubahSaldo($jatah, -1);
                }
                $pemakaian->delete();
            }
        }
    }

    /** Selisih diterapkan langsung agar penyesuaian pinjam cuti pada sisa_cuti tidak hilang. */
    private function ubahSaldo(JatahCuti $jatah, int $hari): void
    {
        $jatah->cuti_bersama = (float) $jatah->cuti_bersama + $hari;
        $jatah->cuti_dipakai = (float) $jatah->cuti_dipakai + $hari;
        $jatah->sisa_cuti = (float) $jatah->sisa_cuti - $hari;
        $jatah->save();
    }
}
