<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\PencatatAktivitas;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Mencatat aktivitas user yang login: tambah, ubah, hapus, ACC/tolak, dan unduh/cetak.
 */
class CatatAktivitas
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::user();

        if (!$user || !PencatatAktivitas::perluDicatat($request)) {
            return $next($request);
        }

        // Diambil sebelum diproses: data pegawai bisa sudah terhapus sesudahnya
        $sasaran = preg_match('#^pegawai/(\d+)(/invite)?$#', $request->path(), $m)
            ? User::whereKey($m[1])->value('name')
            : ($request->is('pegawai') ? $request->input('name') : null);

        $response = $next($request);

        PencatatAktivitas::dariRequest($request, $user, $response, is_string($sasaran) ? $sasaran : null);

        return $response;
    }
}
