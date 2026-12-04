<?php

namespace App\Console\Commands;

use App\Models\JatahCuti;
use App\Models\User;
use App\Services\PeriodeCuti;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;

/**
 * Melengkapi jatah cuti semua pegawai aktif: periode berjalan dan periode depan (untuk dipinjam).
 * Pegawai di bawah 1 tahun hanya mendapat jatah tahun ke-1 (bisa dipinjam maks. 4 hari).
 */
class IsiJatahCutiCommand extends Command
{
    protected $signature = 'cuti:isi-jatah
        {--reset : HAPUS seluruh riwayat pemakaian cuti dan jatah cuti, lalu isi ulang dari nol}
        {--dry-run : Hanya tampilkan yang akan dilakukan, tanpa mengubah data}
        {--force : Jangan minta konfirmasi saat --reset}';

    protected $description = 'Isi jatah cuti periode berjalan dan periode depan berdasarkan TMK';

    private const JATAH = 12;

    /** Urutan hapus: catatan yang menunjuk ke tabel lain lebih dulu. */
    private const TABEL = ['cuti_bersama_potongan', 'pemakaian_cuti', 'jatah_cuti'];

    public function handle(): int
    {
        $reset = (bool) $this->option('reset');
        $dryRun = (bool) $this->option('dry-run');
        $tabel = array_values(array_filter(self::TABEL, fn ($t) => Schema::hasTable($t)));

        if ($reset) {
            $this->warn('Mode RESET: data berikut akan dihapus seluruhnya');
            $this->table(['Tabel', 'Jumlah baris'], array_map(fn ($t) => [$t, DB::table($t)->count()], $tabel));

            if (!$dryRun) {
                if (!$this->option('force') && !$this->confirm('Yakin menghapus SEMUA pemakaian dan jatah cuti?', false)) {
                    $this->info('Dibatalkan. Tidak ada data yang diubah.');

                    return self::FAILURE;
                }

                $this->info('Cadangan disimpan di: ' . $this->cadangkan($tabel));
            }
        }

        [$baru, $dilewati] = DB::transaction(function () use ($reset, $dryRun, $tabel) {
            if ($reset && !$dryRun) {
                foreach ($tabel as $t) {
                    DB::table($t)->delete();
                }
            }

            return $this->isi($reset, $dryRun);
        });

        if ($baru) {
            $this->table(['ID', 'Nama', 'TMK', 'Masa kerja (thn)', 'Tahun ke', 'Tahun', 'Jatah'], $baru);
        }

        if ($dilewati) {
            $this->warn('Pegawai yang dilewati (perbaiki TMK-nya di halaman Pegawai):');
            $this->table(['ID', 'Nama', 'Alasan'], $dilewati);
        }

        $this->info(($dryRun ? '[PRATINJAU, belum ada yang diubah] Jatah yang akan dibuat: ' : 'Jatah dibuat: ') . count($baru));

        return self::SUCCESS;
    }

    /** @return array{0: list<array>, 1: list<array>} */
    private function isi(bool $reset, bool $dryRun): array
    {
        $baru = [];
        $dilewati = [];

        $users = User::where('active', 1)->whereNull('tanggal_keluar')->orderBy('name')->get();

        foreach ($users as $user) {
            $tmk = $user->tmk ? Carbon::parse($user->tmk)->startOfDay() : null;

            if (!$tmk || $tmk->year < 1950 || $tmk->isFuture()) {
                $dilewati[] = [$user->id, $user->name, !$tmk ? 'TMK kosong' : 'TMK tidak valid: ' . $tmk->toDateString()];
                continue;
            }

            $tahunPenuh = PeriodeCuti::tahunPenuh($tmk);
            $periodeList = $tahunPenuh === 0 ? [1] : [$tahunPenuh, $tahunPenuh + 1];

            foreach ($periodeList as $periode) {
                // Saat reset semua jatah dianggap belum ada; tanpa reset, jatah yang ada tidak disentuh
                if (!$reset && JatahCuti::where('uid', $user->id)->where('tahun_ke', $periode)->exists()) {
                    continue;
                }

                $tahun = $tmk->copy()->addYears($periode)->addDay()->year;

                if (!$dryRun) {
                    JatahCuti::create([
                        'uid' => $user->id,
                        'tahun_ke' => $periode,
                        'tahun' => $tahun,
                        'jumlah_cuti' => self::JATAH,
                        'cuti_dipakai' => 0,
                        'sisa_cuti' => self::JATAH,
                        'pinjam_tahun_prev' => 0,
                        'pinjam_tahun_next' => 0,
                        'keterangan' => $periode > $tahunPenuh
                            ? "Jatah tahun ke-{$periode} (periode depan, bisa dipinjam)"
                            : "Jatah cuti tahun ke-{$periode} (TMK: {$tmk->format('d-m-Y')})",
                    ]);
                }

                $baru[] = [$user->id, $user->name, $tmk->toDateString(), $tahunPenuh, $periode, $tahun, self::JATAH];
            }
        }

        return [$baru, $dilewati];
    }

    /** Salinan isi tabel sebelum dihapus. Gagal menulis = batal sebelum ada yang terhapus. */
    private function cadangkan(array $tabel): string
    {
        $data = [];
        foreach ($tabel as $t) {
            $data[$t] = DB::table($t)->get();
        }

        $folder = storage_path('app/backup-cuti');
        File::ensureDirectoryExists($folder);
        $file = $folder . DIRECTORY_SEPARATOR . 'cuti-' . now()->format('Ymd-His') . '.json';

        if (File::put($file, json_encode($data, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR)) === false) {
            throw new \RuntimeException("Gagal menulis cadangan ke {$file}");
        }

        return $file;
    }
}
