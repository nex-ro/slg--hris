<?php

namespace App\Services;

use App\Models\Setting;
use App\Models\SuratDinas;
use Closure;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Nomor surat perjalanan dinas: "389/HO-SPD/12/2026"
 * (urutan surat dalam tahun itu / HO-SPD / bulan / tahun). Urutan mulai dari 1 lagi tiap tahun.
 */
class NomorSuratDinas
{
    public const BELUM_ADA = 'Menunggu Penetapan HRD';

    private const KODE = 'HO-SPD';
    private const ZONA = 'Asia/Jakarta';
    private const KUNCI = 'dinas_nomor_kunci';

    /** Nomor setelah urutan terbesar tahun ini, termasuk yang diubah manual oleh HRD. */
    public function berikutnya(): string
    {
        $kini = Carbon::now(self::ZONA);
        $pola = '~^\s*(\d+)\s*/\s*' . self::KODE . '\s*/\s*\d{1,2}\s*/\s*' . $kini->year . '\s*$~i';

        $terbesar = SuratDinas::where('nomor_surat', 'like', '%' . self::KODE . '%' . $kini->year . '%')
            ->pluck('nomor_surat')
            ->map(fn ($nomor) => preg_match($pola, $nomor, $m) ? (int) $m[1] : 0)
            ->max() ?? 0;

        return sprintf('%d/%s/%s/%d', $terbesar + 1, self::KODE, $kini->format('m'), $kini->year);
    }

    /**
     * Jalankan $simpan dengan nomor baru. Dikunci agar dua pengajuan bersamaan tidak mendapat nomor sama.
     *
     * @template T
     * @param  Closure(string): T  $simpan
     * @return T
     */
    public function terbitkan(Closure $simpan): mixed
    {
        Setting::firstOrCreate(['key' => self::KUNCI]);

        return DB::transaction(function () use ($simpan) {
            Setting::where('key', self::KUNCI)->lockForUpdate()->first();

            return $simpan($this->berikutnya());
        });
    }
}
