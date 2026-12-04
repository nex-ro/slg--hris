<?php

namespace App\Providers;

use App\Services\PencatatAktivitas;
use App\Services\SaringPenerimaEmail;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Vite::prefetch(concurrency: 3);
        $this->catatLoginLogout();
        $this->emailLupaPassword();
        // User yang tidak ingin menerima email tidak dikirimi apa pun
        Event::listen(MessageSending::class, SaringPenerimaEmail::class);
    }

    /** Email "lupa password": berbahasa Indonesia dan menyertakan username untuk login. */
    private function emailLupaPassword(): void
    {
        ResetPassword::toMailUsing(function ($user, string $token) {
            $url = url(route('password.reset', ['token' => $token, 'email' => $user->getEmailForPasswordReset()], false));
            $menit = config('auth.passwords.' . config('auth.defaults.passwords') . '.expire');

            return (new MailMessage)
                ->subject('Reset Password Akun MY-SLG')
                ->view('emails.reset-password', [
                    'nama' => $user->name,
                    'username' => $user->username,
                    'resetUrl' => $url,
                    'menit' => $menit,
                ]);
        });
    }

    /** Log aktivitas: login, logout, dan percobaan login yang gagal. */
    private function catatLoginLogout(): void
    {
        Event::listen(function (Login $event) {
            // Masuk lagi lewat "ingat saya" langsung diakhiri BatasiUmurLogin, tidak perlu dicatat
            if (Auth::guard($event->guard)->viaRemember()) {
                return;
            }
            PencatatAktivitas::simpan(request(), $event->user, 'Login', 'Login ke sistem');
        });

        Event::listen(function (Logout $event) {
            if (!$event->user) {
                return;
            }
            $manual = request()->is('logout');
            PencatatAktivitas::simpan(request(), $event->user, 'Logout', $manual ? 'Logout dari sistem' : 'Logout otomatis (sesi berakhir)');
        });

        Event::listen(function (Failed $event) {
            $username = (string) ($event->credentials['username'] ?? $event->credentials['email'] ?? '');
            PencatatAktivitas::simpan(request(), $event->user, 'Login gagal', 'Percobaan login gagal' . ($username !== '' ? " untuk {$username}" : ''), false);
        });
    }
}
