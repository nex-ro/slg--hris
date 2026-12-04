<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Login berakhir tepat session.max_age menit (1 minggu) setelah login,
 * walaupun halaman terus dibuka atau memakai "ingat saya".
 */
class BatasiUmurLogin
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::user();

        if (!$user) {
            return $next($request);
        }

        $login = $request->session()->get('login_sejak');
        $sudahTercatat = $login && (int) $login['uid'] === (int) $user->id;

        if ($sudahTercatat) {
            $habis = now()->timestamp - $login['waktu'] >= config('session.max_age') * 60;
        } else {
            // Sesi hilang lalu masuk lagi lewat cookie "ingat saya": tidak boleh memperpanjang
            $habis = Auth::viaRemember();
        }

        if (!$habis) {
            if (!$sudahTercatat) {
                $request->session()->put('login_sejak', ['uid' => $user->id, 'waktu' => now()->timestamp]);
            }

            return $next($request);
        }

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        // Biarkan menjawab "belum login" agar halaman yang terbuka bisa memberi tahu user
        if ($request->is('csrf-token')) {
            return $next($request);
        }

        $pesan = 'Sesi login Anda sudah berakhir. Silakan login lagi.';

        if ($request->expectsJson() && !$request->header('X-Inertia')) {
            return response()->json(['message' => $pesan], 401);
        }

        // 303 agar permintaan PUT/DELETE tidak diulang ke halaman login
        return redirect()->guest(route('login'))->with('status', $pesan)->setStatusCode(303);
    }
}
