<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class PencatatAktivitas
{
    /** Isian yang nilainya tidak pernah disimpan ke log. */
    private const RAHASIA = '/password|token|secret|otp|nik|ktp|npwp|rekening|bpjs|gaji|salary|ttd|signature|tanda_?tangan/i';

    /** Permintaan yang tidak dicatat (login/logout dicatat lewat event). */
    private const DIABAIKAN = ['login', 'logout', 'csrf-token', 'cuti/calculate', '*parse-excel'];

    /** Urutan penting: pola yang lebih khusus lebih dulu. */
    private const MODUL = [
        '#^roles/sync-users#' => 'sinkron role user',
        '#^roles#' => 'role & akses',
        '#^org-options#' => 'pilihan divisi/jabatan',
        '#^companies#' => 'data perusahaan',
        '#^pegawai/\d+/invite#' => 'undangan pegawai',
        '#jatah-cuti#' => 'jatah cuti',
        '#cuti#' => 'cuti',
        '#sakit#' => 'sakit',
        '#dinas-luar/claim|klaim|^claim#' => 'claim dinas',
        '#dinas-luar/settings#' => 'pengaturan tanda tangan dinas',
        '#dinas-luar#' => 'perjalanan dinas',
        '#resign|^dokumen#' => 'dokumen resign',
        '#perizinan|izin#' => 'izin keluar kantor',
        '#katering#' => 'katering',
        '#zkaccess#' => 'log mesin absensi',
        '#holidays#' => 'hari libur',
        '#absen|kehadiran#' => 'absensi',
        '#^pegawai#' => 'data pegawai',
        '#inventaris#' => 'inventaris',
        '#^profile#' => 'profil',
        '#password#' => 'password',
    ];

    public static function perluDicatat(Request $request): bool
    {
        if ($request->is(...self::DIABAIKAN)) {
            return false;
        }

        if (in_array($request->method(), ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
            return true;
        }

        return $request->isMethod('GET') && self::unduhan($request->path());
    }

    public static function dariRequest(Request $request, User $user, Response $response, ?string $namaSasaran): void
    {
        $path = $request->path();
        $aksi = self::aksi($request, $path);
        [$berhasil, $pesan] = self::hasil($request, $response);

        $deskripsi = $aksi . ' ' . self::modul($path);
        if ($namaSasaran) {
            $deskripsi .= ': ' . $namaSasaran;
        } elseif (preg_match('#/(\d+)(/|$)#', $path, $m)) {
            $deskripsi .= ' #' . $m[1];
        }

        $detail = array_filter([
            'isian' => self::bersihkan($request->isMethod('GET') ? $request->query() : array_merge($request->post(), $request->json()->all(), $request->allFiles())),
            'pesan' => $pesan,
        ]);

        self::simpan($request, $user, $aksi, $deskripsi, $berhasil, $detail ?: null);
    }

    public static function simpan(?Request $request, ?User $user, string $aksi, string $deskripsi, bool $berhasil = true, ?array $detail = null): void
    {
        // Pencatatan tidak boleh membuat aktivitas utama gagal (mis. tabel belum dimigrasi)
        try {
            ActivityLog::create([
                'user_id' => $user?->id,
                'user_name' => $user?->name,
                'aksi' => $aksi,
                'deskripsi' => Str::limit($deskripsi, 490),
                'berhasil' => $berhasil,
                'method' => $request?->method(),
                'path' => $request ? Str::limit('/' . ltrim($request->path(), '/'), 250, '') : null,
                'ip' => $request?->ip(),
                'user_agent' => Str::limit((string) $request?->userAgent(), 250, ''),
                'detail' => $detail,
            ]);
        } catch (\Throwable $e) {
            Log::warning('Gagal mencatat aktivitas user: ' . $e->getMessage());
        }
    }

    private static function unduhan(string $path): bool
    {
        return (bool) preg_match('#pdf|download|export|print|/excel$|/nota$#i', $path);
    }

    private static function aksi(Request $request, string $path): string
    {
        if (self::unduhan($path)) {
            return 'Unduh/Cetak';
        }

        if (preg_match('#reject#i', $path)) {
            return 'Tolak';
        }

        if (preg_match('#approv|status#i', $path)) {
            foreach (['status', 'action', 'aksi', 'keputusan', 'status_pengajuan'] as $kunci) {
                $nilai = $request->input($kunci);
                if (is_string($nilai) && preg_match('#tolak|reject#i', $nilai)) {
                    return 'Tolak';
                }
                if (is_string($nilai) && preg_match('#setuj|approve|terima#i', $nilai)) {
                    return 'Setujui';
                }
            }

            return preg_match('#approve#i', $path) ? 'Setujui' : 'Ubah';
        }

        if ($request->isMethod('DELETE') || preg_match('#delete|destroy|clear#i', $path)) {
            return 'Hapus';
        }

        if (str_ends_with($path, '/invite') || str_contains($path, 'verification-notification')) {
            return 'Kirim';
        }

        if (str_contains($path, 'sync')) {
            return 'Sinkron';
        }

        if ($request->isMethod('PUT') || $request->isMethod('PATCH') || str_contains($path, 'update')) {
            return 'Ubah';
        }

        return 'Tambah/Kirim';
    }

    private static function modul(string $path): string
    {
        foreach (self::MODUL as $pola => $nama) {
            if (preg_match($pola, $path)) {
                return $nama;
            }
        }

        return '/' . $path;
    }

    /** @return array{0: bool, 1: ?string} berhasil dan pesan dari sistem */
    private static function hasil(Request $request, Response $response): array
    {
        $baru = $request->hasSession() ? (array) $request->session()->get('_flash.new', []) : [];

        foreach (['error', 'warning'] as $kunci) {
            if (in_array($kunci, $baru, true)) {
                return [false, Str::limit((string) $request->session()->get($kunci), 300)];
            }
        }

        if (in_array('errors', $baru, true)) {
            $errors = $request->session()->get('errors');

            return [false, Str::limit(implode(' ', $errors?->all() ?? []), 300)];
        }

        $json = null;
        if ($response instanceof \Illuminate\Http\JsonResponse) {
            $json = $response->getData(true);
        }

        if ($response->getStatusCode() >= 400 || (is_array($json) && ($json['success'] ?? null) === false)) {
            return [false, Str::limit((string) ($json['message'] ?? 'Kode ' . $response->getStatusCode()), 300)];
        }

        // Middleware role menolak dengan mengalihkan ke beranda
        if ($response instanceof RedirectResponse && ! $request->is('profile')
            && rtrim($response->getTargetUrl(), '/') === rtrim(url('/'), '/')) {
            return [false, 'Akses ditolak'];
        }

        return [true, null];
    }

    private static function bersihkan(array $data, int $tingkat = 0): array
    {
        $hasil = [];

        foreach (array_slice($data, 0, 30, true) as $kunci => $nilai) {
            if (in_array($kunci, ['_token', '_method'], true)) {
                continue;
            }

            if (preg_match(self::RAHASIA, (string) $kunci)) {
                $hasil[$kunci] = '[disembunyikan]';
            } elseif ($nilai instanceof UploadedFile) {
                $hasil[$kunci] = '[file] ' . Str::limit($nilai->getClientOriginalName(), 100);
            } elseif (is_array($nilai)) {
                $hasil[$kunci] = $tingkat < 2 ? self::bersihkan($nilai, $tingkat + 1) : '[' . count($nilai) . ' data]';
            } elseif (is_string($nilai)) {
                $hasil[$kunci] = str_starts_with($nilai, 'data:') ? '[gambar/file]' : Str::limit($nilai, 150);
            } else {
                $hasil[$kunci] = $nilai;
            }
        }

        if (count($data) > 30) {
            $hasil['...'] = (count($data) - 30) . ' isian lain';
        }

        return $hasil;
    }
}
