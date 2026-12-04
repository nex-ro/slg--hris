<?php

namespace App\Services;

use App\Mail\KlaimDinasDiajukan;
use App\Mail\StatusKlaimDinasDiupdate;
use App\Mail\StatusSuratDinasDiupdate;
use App\Mail\SuratDinasDiajukan;
use App\Mail\SuratDinasPemohon;
use App\Mail\UndanganBergabungPegawai;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\Log;
use Symfony\Component\Mime\Address;

/**
 * Satu pintu untuk semua email (mailable, notifikasi, maupun antrean):
 * alamat milik user yang opsi "Terima email"-nya dimatikan dibuang tepat sebelum dikirim.
 */
class SaringPenerimaEmail
{
    /** Tetap dikirim walaupun "Terima email" dimatikan: dinas luar, klaim, undangan akun, reset password. */
    private const SELALU_DIKIRIM = [
        SuratDinasPemohon::class,
        SuratDinasDiajukan::class,
        StatusSuratDinasDiupdate::class,
        KlaimDinasDiajukan::class,
        StatusKlaimDinasDiupdate::class,
        UndanganBergabungPegawai::class,
        ResetPassword::class,
    ];

    private const KOLOM = ['To' => 'getTo', 'Cc' => 'getCc', 'Bcc' => 'getBcc'];

    /** @return false|null false membatalkan pengiriman */
    public function handle(MessageSending $event): ?bool
    {
        $jenis = $event->data['__laravel_mailable'] ?? $event->data['__laravel_notification'] ?? null;

        if (in_array($jenis, self::SELALU_DIKIRIM, true)) {
            return null;
        }

        try {
            $diblokir = User::where('terima_email', false)
                ->pluck('email')
                ->map(fn ($email) => strtolower(trim((string) $email)))
                ->filter()
                ->flip();
        } catch (\Throwable $e) {
            // Mis. kolom belum dimigrasi: email tetap dikirim seperti biasa
            Log::warning('Gagal memeriksa opsi terima email: ' . $e->getMessage());

            return null;
        }

        if ($diblokir->isEmpty()) {
            return null;
        }

        $message = $event->message;
        $tersisa = 0;

        foreach (self::KOLOM as $header => $ambil) {
            $semua = $message->{$ambil}();
            $boleh = array_values(array_filter($semua, fn (Address $a) => !$diblokir->has(strtolower($a->getAddress()))));
            $tersisa += count($boleh);

            if (count($boleh) !== count($semua)) {
                $message->getHeaders()->remove($header);
                if ($boleh) {
                    $message->{strtolower($header)}(...$boleh);
                }
            }
        }

        return $tersisa === 0 ? false : null;
    }
}
