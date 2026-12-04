<?php

namespace App\Http\Requests\Auth;

use App\Models\User;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class LoginRequest extends FormRequest
{
    private ?array $akun = null;

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'username' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string'],
        ];
    }

    public function messages(): array
    {
        return ['username.required' => 'Username atau email wajib diisi.'];
    }

    /**
     * Attempt to authenticate the request's credentials.
     *
     * @throws \Illuminate\Validation\ValidationException
     */
    public function authenticate(): void
{
    $this->ensureIsNotRateLimited();

    if (! Auth::attempt($this->akun() + ['password' => $this->input('password')], $this->boolean('remember'))) {
        RateLimiter::hit($this->throttleKey());

        throw ValidationException::withMessages([
            'username' => 'Username/email atau password salah.',
        ]);
    }

    // TAMBAHKAN KODE INI (BARU)
    $user = Auth::user();

    // Cek apakah user aktif
    if (!$user->active) {
        Auth::logout();
        throw ValidationException::withMessages([
            'username' => 'Akun Anda tidak aktif. Silakan hubungi administrator.',
        ]);
    }

    // Cek tanggal keluar
    if ($user->tanggal_keluar !== null && $user->tanggal_keluar <= now()->toDateString()) {
        Auth::logout();
        throw ValidationException::withMessages([
            'username' => 'Akun Anda sudah tidak aktif sejak ' . date('d/m/Y', strtotime($user->tanggal_keluar)) . '.',
        ]);
    }
    // SAMPAI SINI

    RateLimiter::clear($this->throttleKey());
}

    /**
     * Kolom "username" boleh diisi email atau username. Email didahulukan karena pasti milik satu orang.
     *
     * @return array{email: string}|array{username: string}
     */
    private function akun(): array
    {
        if ($this->akun !== null) {
            return $this->akun;
        }

        $isian = trim((string) $this->input('username'));

        if (str_contains($isian, '@')) {
            $email = User::whereRaw('LOWER(email) = ?', [mb_strtolower($isian)])->value('email');

            if ($email !== null) {
                return $this->akun = ['email' => $email];
            }
        }

        // Huruf besar/kecil dan spasi ganda pada username tidak dibedakan
        return $this->akun = ['username' => User::cariUsername($isian)->value('username') ?? $isian];
    }

    /**
     * Ensure the login request is not rate limited.
     *
     * @throws \Illuminate\Validation\ValidationException
     */
    public function ensureIsNotRateLimited(): void
    {
        if (! RateLimiter::tooManyAttempts($this->throttleKey(), 5)) {
            return;
        }

        event(new Lockout($this));

        $seconds = RateLimiter::availableIn($this->throttleKey());

        throw ValidationException::withMessages([
            'username' => trans('auth.throttle', [
                'seconds' => $seconds,
                'minutes' => ceil($seconds / 60),
            ]),
        ]);
    }

    /**
     * Get the rate limiting throttle key for the request.
     */
    public function throttleKey(): string
    {
        // Dihitung per akun, supaya berganti antara email dan username tidak menambah jatah percobaan
        $akun = $this->akun();
        $kunci = User::where(array_key_first($akun), reset($akun))->value('id')
            ?? User::rapikanUsername($this->input('username'));

        return Str::transliterate(Str::lower((string) $kunci).'|'.$this->ip());
    }
}
