<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;

class ActivityLogController extends Controller
{
    /** Kolom tabel yang boleh disortir => kolom database */
    private const KOLOM = [
        'waktu' => 'created_at',
        'user' => 'user_name',
        'aksi' => 'aksi',
    ];

    /** Zona waktu yang ditampilkan di halaman (WIB); data disimpan memakai zona waktu aplikasi */
    private const ZONA = 'Asia/Jakarta';

    public function index(Request $request)
    {
        // Sortir dilakukan di database agar berlaku untuk semua halaman, bukan hanya 50 baris yang tampil
        $kunci = (string) $request->query('urut');
        $urut = array_key_exists($kunci, self::KOLOM)
            ? ['key' => $kunci, 'arah' => $request->query('arah') === 'desc' ? 'desc' : 'asc']
            : null;

        $filter = [
            'user' => trim((string) $request->query('user')),
            'aksi' => trim((string) $request->query('aksi')),
            'dari' => $this->tanggal($request->query('dari')),
            'sampai' => $this->tanggal($request->query('sampai')),
        ];

        $logs = ActivityLog::query()
            ->when($filter['user'] !== '', fn ($q) => $q->where('user_name', 'like', '%' . $filter['user'] . '%'))
            ->when($filter['aksi'] !== '', fn ($q) => $q->where('aksi', $filter['aksi']))
            ->when($filter['dari'], fn ($q) => $q->where('created_at', '>=', $this->waktu($filter['dari'])->startOfDay()->setTimezone(config('app.timezone'))))
            ->when($filter['sampai'], fn ($q) => $q->where('created_at', '<=', $this->waktu($filter['sampai'])->endOfDay()->setTimezone(config('app.timezone'))))
            ->when($urut, fn ($q) => $q->orderBy(self::KOLOM[$urut['key']], $urut['arah']))
            ->orderByDesc('id')
            ->paginate(50)
            ->withQueryString();

        return Inertia::render('Admin/LogAktivitas', [
            'logs' => $logs,
            'urut' => $urut,
            'filter' => $filter,
            'daftarUser' => ActivityLog::query()->whereNotNull('user_name')->distinct()->orderBy('user_name')->pluck('user_name'),
            'daftarAksi' => ActivityLog::query()->distinct()->orderBy('aksi')->pluck('aksi'),
        ]);
    }

    /** Tanggal dari URL (YYYY-MM-DD); selain itu diabaikan */
    private function tanggal(mixed $nilai): ?string
    {
        return is_string($nilai) && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $nilai, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1])
            ? $nilai
            : null;
    }

    private function waktu(string $tanggal): Carbon
    {
        return Carbon::createFromFormat('Y-m-d', $tanggal, self::ZONA);
    }
}
