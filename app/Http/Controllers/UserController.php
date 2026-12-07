<?php

namespace App\Http\Controllers;

use App\Models\OrgOption;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

use Illuminate\Http\Request;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use App\Models\Holiday;
use App\Models\JatahCuti;
use App\Models\Kehadiran;
use Carbon\Carbon;
use App\Models\Perizinan;
use App\Models\SuratDinas;
use App\Models\KlaimDinas;
use App\Models\Sakit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use App\Mail\UndanganBergabungPegawai;

class UserController extends Controller
{
        public function holiday(Request $request){
               try {
            $year = $request->query('year', date('Y'));
            
            // Ambil data holiday berdasarkan tahun
            $holidays = Holiday::whereYear('date', $year)
                ->orderBy('date', 'asc')
                ->get(['date', 'name']);
            
            return response()->json($holidays);
            
        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Error fetching holidays',
                'message' => $e->getMessage()
            ], 500);
        }
        }

    public function pegawai()
    {
        return Inertia::render('Hrd/Pegawai', [
            'flash' => session('flash')
        ]);
    }
   public function pegawaiHead($divisi)
{
    abort_unless(auth()->user()->canViewDivision($divisi), 403, 'Anda bukan head divisi ini.');

    $divisiName = str_replace('-', ' ', $divisi);
    $divisiName = ucwords($divisiName);
    
    return Inertia::render('Atasan/Pegawai', [
        'flash' => session('flash'),
        'filterDivisi' => $divisiName, 
    ]);
}


    /** Daftar pegawai untuk head: hanya divisi yang ia pimpin, hanya baca. */
    public function getPegawaiHead(Request $request)
{
    abort_unless($request->user()->canViewDivision($request->input('filterDivisi')), 403, 'Anda bukan head divisi ini.');

    return $this->getPegawai($request);
}

    public function getPegawai(Request $request)
{
    $query = User::with(['roles', 'positions']);

    // ✅ TAMBAHAN: Filter berdasarkan status (active/resign)
    if ($request->has('status')) {
        if ($request->status === 'resign') {
            $query->whereNotNull('tanggal_keluar');
        } else {
            $query->whereNull('tanggal_keluar');
        }
    }

    // Filter divisi & jabatan: cocok bila jabatan utama ATAU salah satu jabatan tambahan (multi role)
    // memenuhinya. Jika keduanya dipilih, keduanya harus cocok pada baris jabatan yang sama.
    $filterDivisi = $request->filled('filterDivisi') ? $request->filterDivisi : $request->input('divisi');
    $filterJabatan = $request->input('jabatan');
    if (filled($filterDivisi) || filled($filterJabatan)) {
        $cocok = function ($q) use ($filterDivisi, $filterJabatan) {
            if (filled($filterDivisi)) {
                $q->where('divisi', $filterDivisi);
            }
            if (filled($filterJabatan)) {
                $q->where('jabatan', $filterJabatan);
            }
        };
        $query->where(fn ($q) => $q->where($cocok)->orWhereHas('positions', $cocok));
    }

    // Search
    if ($request->has('search') && $request->search != '') {
        $search = $request->search;
        $query->where(function($q) use ($search) {
            $q->where('name', 'like', "%{$search}%")
              ->orWhere('username', 'like', "%{$search}%")
              ->orWhere('email', 'like', "%{$search}%")
              ->orWhere('id', 'like', "%{$search}%");
        });
    }

    // Filter Tower
    if ($request->has('tower') && $request->tower != '') {
        $query->where('tower', $request->tower);
    }

    $sortableColumns = ['id', 'name', 'username', 'email', 'role', 'active', 'tmk', 'tanggal_keluar', 'divisi', 'jabatan', 'tower'];
    
    // Default sorting: jika tab resign, urutkan tanggal_keluar desc (paling baru), selain itu id asc
    $defaultSortBy = $request->status === 'resign' ? 'tanggal_keluar' : 'id';
    $defaultSortDirection = $request->status === 'resign' ? 'desc' : 'asc';

    $sortBy = $request->input('sortBy', $defaultSortBy);
    $sortDirection = $request->input('sortDirection') === 'desc' ? 'desc' : ($request->input('sortDirection') === 'asc' ? 'asc' : $defaultSortDirection);

    if (!in_array($sortBy, $sortableColumns, true)) {
        $sortBy = $defaultSortBy;
        $sortDirection = $defaultSortDirection;
    }

    // Paginate setelah seluruh hasil diurutkan agar urutan konsisten antar halaman.
    $users = $query->orderBy($sortBy, $sortDirection)->orderBy('id', 'desc')->paginate(15);

    // Pilihan filter: jabatan/divisi utama + tambahan, tiap nama hanya tampil satu kali
    $posisiAktif = \App\Models\UserPosition::join('users', 'users.id', '=', 'user_positions.user_id')
        ->where('users.active', 1);
    $unikSorted = fn ($daftar) => collect($daftar)
        ->map(fn ($n) => trim((string) $n))
        ->filter()
        ->unique(fn ($n) => mb_strtolower($n))
        ->sort(SORT_NATURAL | SORT_FLAG_CASE)
        ->values();

    $divisiList = $request->filled('filterDivisi')
        ? collect([$request->filterDivisi])
        : $unikSorted(
            User::where('active', 1)->pluck('divisi')
                ->merge((clone $posisiAktif)->pluck('user_positions.divisi'))
        );

    $jabatanList = $unikSorted(
        User::pluck('jabatan')->merge((clone $posisiAktif)->pluck('user_positions.jabatan'))
    );

    $actor = $request->user();

    // Role tambahan = semua role selain role utama (users.role)
    $users->getCollection()->each(function (User $u) use ($actor) {
        $u->setAttribute('bisa_diubah', $actor->canManage($u));
        $primary = strtolower(trim((string) $u->role));
        $u->setAttribute('extra_roles', $u->roles->pluck('name')->reject(fn ($n) => $n === $primary)->values());
    });

    return response()->json([
        'roleOptions' => \Spatie\Permission\Models\Role::orderBy('name')
            ->when(!$actor->isAdmin(), fn ($q) => $q->where('name', '!=', 'admin'))
            ->pluck('name'),
        'divisiOptions' => OrgOption::names('divisi'),
        'jabatanOptions' => OrgOption::names('jabatan'),
        'users' => [
            'data' => $users->items(),
            'current_page' => $users->currentPage(),
            'last_page' => $users->lastPage(),
            'per_page' => $users->perPage(),
            'total' => $users->total(),
            'from' => $users->firstItem(),
            'to' => $users->lastItem(),
        ],
        'divisiList' => $divisiList,
        'jabatanList' => $jabatanList,
    ], 200);
}

    public function getUsers()
    {
        $users = User::where('active', 1)
            ->whereNull('tanggal_keluar')
            ->select('id', 'name', 'email', 'divisi', 'jabatan')
            ->orderBy('name', 'asc')
            ->get();

        return response()->json($users);
    }
    public function inputHarian()
    {
        return Inertia::render('Hrd/Absen/Input_Absen', []);
    }

    public function inputTidak()
    {
        $users = User::where('active', 1)
            ->select('id', 'name', 'divisi', 'jabatan')
            ->orderBy('name')
            ->get();
        
        return Inertia::render('Hrd/Absen/Input_tidak', [
            'users' => $users
        ]);
    }

    /**
     * Role tambahan & jabatan tambahan dikirim sebagai JSON karena form memakai FormData.
     */
    private function validateAssignments(Request $request, ?User $user = null): array
    {
        foreach (['positions'] as $key) {
            if (is_string($request->input($key))) {
                $request->merge([$key => json_decode($request->input($key), true)]);
            }
        }

        // Hanya boleh memilih dari daftar; nilai lama milik pegawai ini tetap diterima
        $allowed = fn (string $type) => Rule::in(array_values(array_unique(array_filter([
            ...OrgOption::names($type),
            $user?->{$type},
            ...($user ? $user->positions->pluck($type)->all() : []),
        ]))));

        $request->validate([
            'divisi' => ['required', $allowed('divisi')],
            'jabatan' => ['required', $allowed('jabatan')],
        ], [
            'divisi.in' => 'Pilih divisi dari daftar.',
            'jabatan.in' => 'Pilih jabatan dari daftar.',
        ]);

        return $request->validate([
            'primary_is_head' => 'sometimes|boolean',
            'primary_is_manager' => 'sometimes|boolean',
            'primary_is_spv' => 'sometimes|boolean',
            'positions' => 'sometimes|array|max:20',
            'positions.*.jabatan' => ['required', 'string', $allowed('jabatan')],
            'positions.*.divisi' => ['required', 'string', $allowed('divisi')],
            'positions.*.is_head' => 'boolean',
            'positions.*.is_manager' => 'boolean',
            'positions.*.is_spv' => 'boolean',
        ], [
            'positions.*.jabatan.required' => 'Jabatan tambahan wajib diisi.',
            'positions.*.divisi.required' => 'Divisi tambahan wajib diisi.',
            'positions.*.jabatan.in' => 'Pilih jabatan dari daftar.',
            'positions.*.divisi.in' => 'Pilih divisi dari daftar.',
        ]);
    }

    /** Hanya admin yang boleh mengubah dirinya sendiri, mengubah admin lain, atau memberi role admin. */
    private function assertAllowed(Request $request, array $assignments, ?User $target = null): void
    {
        $actor = $request->user();
        if ($actor->isAdmin()) {
            return;
        }

        if ($target && !$actor->canManage($target)) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'role' => (int) $target->id === (int) $actor->id
                    ? 'Anda tidak bisa mengubah data sendiri. Minta admin untuk mengubahnya.'
                    : 'Data admin hanya bisa diubah oleh admin.',
            ]);
        }

        if (strtolower(trim((string) $request->input('role'))) === 'admin') {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'role' => 'Role admin hanya bisa diberikan oleh admin.',
            ]);
        }
    }

    /** Eksekutif tidak perlu mengisi data kerja. */
    private function towerRules(Request $request): array
    {
        $eksekutif = strtolower(trim((string) $request->input('role'))) === 'eksekutif';

        return [$eksekutif ? 'nullable' : 'required', 'string'];
    }

    /** Satu divisi hanya boleh dipimpin satu head. Dipanggil di dalam transaksi agar bisa dibatalkan. */
    private function assertSingleHead(User $user): void
    {
        $user = User::with(['roles', 'positions'])->find($user->id);

        if (!$user->active || $user->tanggal_keluar) {
            return;
        }

        $others = User::with(['roles', 'positions'])
            ->where('id', '!=', $user->id)->where('active', 1)->whereNull('tanggal_keluar')->get();

        foreach ($user->headDivisions() as $divisi) {
            $current = $others->first(fn ($other) => $other->isHeadOf($divisi));

            if ($current) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'positions' => "Divisi {$divisi} sudah memiliki head: {$current->name}. Lepas dulu centang Head pada pegawai tersebut.",
                ]);
            }
        }
    }

    private function savePositions(User $user, array $positions): void
    {
        $user->positions()->delete();

        collect($positions)
            ->map(fn ($p) => [
                'jabatan' => trim($p['jabatan']),
                'divisi' => trim($p['divisi']),
                'is_head' => (bool) ($p['is_head'] ?? false),
                'is_manager' => (bool) ($p['is_manager'] ?? false),
                'is_spv' => (bool) ($p['is_spv'] ?? false),
            ])
            ->unique(fn ($p) => strtolower($p['jabatan'] . '|' . $p['divisi']))
            ->each(fn ($p) => $user->positions()->create($p));
    }

    /** Username boleh kosong (diisi dari nama), tetapi tidak boleh sama dengan milik orang lain. */
    private function usernameRules(?User $user = null): array
    {
        return ['nullable', 'string', 'max:100', function ($attribute, $value, $fail) use ($user) {
            if (User::cariUsername($value)->when($user, fn ($q) => $q->where('id', '!=', $user->id))->exists()) {
                $fail('Username sudah dipakai pegawai lain.');
            }
        }];
    }

    public function store(Request $request)
    {
        $assignments = $this->validateAssignments($request);
        $this->assertAllowed($request, $assignments);

        $validated = $request->validate([
            'id' => 'required|integer|unique:users,id', 
            'name' => 'required|string|max:255',
            'username' => $this->usernameRules(),
            'email' => 'required|email|unique:users,email',
            'password' => 'required|string|min:8|confirmed',
            'role' => 'required|string',
            'active' => 'boolean',
            'tmk' => 'nullable|date',
            'tanggal_keluar' => 'nullable|date|after_or_equal:tmk',

            'divisi' => 'required|string|max:255',
            'jabatan' => 'required|string|max:255',
            'tower' => $this->towerRules($request),
            'keterangan' => 'nullable|string',
            'default_tidak_makan' => 'boolean',
            'perlu_absensi' => 'boolean',
            'terima_email' => 'boolean',
            'ttd' => 'nullable|image|mimes:jpeg,png,jpg,gif|max:2048'
        ], [
            'id.unique' => 'ID Pegawai sudah digunakan.',
        ]);
        $validated['password'] = Hash::make($validated['password']);
        // Kosong: model mengisinya dengan nama
        $validated['username'] = User::rapikanUsername($validated['username'] ?? '') ?: null;

        if ($request->hasFile('ttd')) {
            $file = $request->file('ttd');
            $filename = time() . '_' . uniqid() . '.' . $file->getClientOriginalExtension();
            
            Storage::disk('public')->putFileAs('ttd', $file, $filename);
            $validated['ttd'] = $filename;
        }

        DB::transaction(function () use ($validated, $assignments) {
            $validated['primary_is_head'] = $assignments['primary_is_head'] ?? null;
            $validated['primary_is_manager'] = (bool) ($assignments['primary_is_manager'] ?? false);
            $validated['primary_is_spv'] = (bool) ($assignments['primary_is_spv'] ?? false);
            $createdUser = User::create($validated);
            if (!empty($validated['role'])) {
                $roleName = strtolower(trim($validated['role']));
                \Spatie\Permission\Models\Role::firstOrCreate(['name' => $roleName, 'guard_name' => 'web']);
                $createdUser->syncRoles([$roleName]);
            }
            $this->savePositions($createdUser, $assignments['positions'] ?? []);

            $this->assertSingleHead($createdUser);
        });

        return redirect()->back()->with('success', 'Pegawai berhasil ditambahkan');
    }

    public function update(Request $request, $id)
    {
        $user = User::findOrFail($id);
        $assignments = $this->validateAssignments($request, $user);
        $this->assertAllowed($request, $assignments, $user);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'username' => $this->usernameRules($user),
            'email' => 'required|email|unique:users,email,' . $id,
            'password' => 'nullable|string|min:8|confirmed',
            'role' => 'required|string',
            'active' => 'boolean',
            'tmk' => 'nullable|date',
            'tanggal_keluar' => 'nullable|date|after_or_equal:tmk',

            'divisi' => 'required|string|max:255',
            'jabatan' => 'required|string|max:255',
            'keterangan' => 'nullable|string',
            'tower' => $this->towerRules($request),
            'default_tidak_makan' => 'boolean',
            'perlu_absensi' => 'boolean',
            'terima_email' => 'boolean',
            'ttd' => 'nullable|image|mimes:jpeg,png,jpg,gif|max:2048'
        ]);
        if (!empty($validated['password'])) {
            $validated['password'] = Hash::make($validated['password']);
        } else {
            unset($validated['password']);
        }
        if (array_key_exists('username', $validated)) {
            // Dikosongkan: kembali memakai nama
            $validated['username'] = User::rapikanUsername($validated['username'])
                ?: User::usernameUnik($validated['name'], $user->id, $validated['email']);
        }

        if ($request->hasFile('ttd')) {
            if ($user->ttd) {
                Storage::disk('public')->delete('ttd/' . $user->ttd);
            }
            
            $file = $request->file('ttd');
            $filename = time() . '_' . uniqid() . '.' . $file->getClientOriginalExtension();            
            Storage::disk('public')->putFileAs('ttd', $file, $filename);
            $validated['ttd'] = $filename;
        }

        DB::transaction(function () use ($user, $validated, $assignments) {
            foreach (['primary_is_head', 'primary_is_manager', 'primary_is_spv'] as $flag) {
                if (array_key_exists($flag, $assignments)) {
                    $validated[$flag] = (bool) $assignments[$flag];
                }
            }
            $user->update($validated);
            if (!empty($validated['role'])) {
                $roleName = strtolower(trim($validated['role']));
                \Spatie\Permission\Models\Role::firstOrCreate(['name' => $roleName, 'guard_name' => 'web']);

                // Satu pegawai satu role
                $user->syncRoles([$roleName]);
            }
            if (array_key_exists('positions', $assignments)) {
                $this->savePositions($user, $assignments['positions']);
            }

            $this->assertSingleHead($user);
        });

        return redirect()->back()->with('success', 'Pegawai berhasil diupdate');
    }

    public function destroy($id)
    {
        $user = User::findOrFail($id);

        if (!auth()->user()->canManage($user)) {
            return back()->withErrors(['error' => 'Anda tidak bisa menghapus data sendiri atau data admin.']);
        }
        
        if ($user->ttd) {
            Storage::disk('public')->delete('ttd/' . $user->ttd);
        }
        
        $user->delete();

        return redirect()->back()->with('success', 'Pegawai berhasil dihapus');
    }

        public function index()
{
    $userId = auth()->id();
    $currentYear = date('Y');
    $currentMonth = date('m');
    $currentDate = Carbon::now();

    // Ambil jatah cuti tahun ini
    $jatahCuti = JatahCuti::where('uid', $userId)
        ->where('tahun', $currentYear)
        ->first();

    // Hitung sisa cuti yang tersedia (dikurangi reserved)
    if ($jatahCuti) {
        $jatahCuti->sisa_cuti_tersedia = $jatahCuti->sisa_cuti - $jatahCuti->cuti_reserved;
    }

    // Ambil data kehadiran bulan ini
    $kehadiranBulanIni = Kehadiran::where('uid', $userId)
        ->whereYear('tanggal', $currentYear)
        ->whereMonth('tanggal', $currentMonth)
        ->get();

    // Hitung statistik kehadiran
    $statistik = [
        'hadir' => 0,
        'terlambat' => 0,
        'sakit' => 0,
        'cuti_full' => 0,
        'cuti_half' => 0,
        'izin_full' => 0,
        'izin_half' => 0,
        'izin_keluar' => 0,
        'dinas_luar' => 0,
        'wfh' => 0,
        'fp_tidak_terekam' => 0,
        'libur' => 0,
        'alpa' => 0,
        'na' => 0,
    ];

    foreach ($kehadiranBulanIni as $kehadiran) {
        switch ($kehadiran->status) {
            case 'On Time':
                $statistik['hadir']++;
                break;
            case 'Terlambat':
                $statistik['terlambat']++;
                break;
            case 'Sakit':
                $statistik['sakit']++;
                break;
            case 'C1':
                $statistik['cuti_full']++;
                break;
            case 'C2':
                $statistik['cuti_half']++;
                break;
            case 'P1':
                $statistik['izin_full']++;
                break;
            case 'P2':
                $statistik['izin_half']++;
                break;
            case 'P3':
                $statistik['izin_keluar']++;
                break;
            case 'DL':
                $statistik['dinas_luar']++;
                break;
            case 'WFH':
                $statistik['wfh']++;
                break;
            case 'FP-TR':
                $statistik['fp_tidak_terekam']++;
                break;
            case 'LK':
                $statistik['libur']++;
                break;
            case 'N/A':
                $statistik['na']++;
                break;
            default:
                // Alpa atau status lainnya
                if (empty($kehadiran->status) || $kehadiran->status == 'Alpa') {
                    $statistik['alpa']++;
                }
                break;
        }
    }

    // Total kehadiran efektif (hadir + terlambat)
    $statistik['total_hadir'] = $statistik['hadir'] + $statistik['terlambat'];

    // Hitung persentase hadir tepat waktu dari total kehadiran
    $statistik['persentase_hadir'] = $statistik['total_hadir'] > 0 
        ? round(($statistik['hadir'] / $statistik['total_hadir']) * 100, 1)
        : 0;

    // Total izin (semua jenis izin + sakit)
    $statistik['total_izin'] = $statistik['izin_full'] + 
                                $statistik['izin_half'] + 
                                $statistik['izin_keluar'] + 
                                $statistik['sakit'];

    // Pengajuan yang menunggu approval
    $pengajuanMenunggu = [
        'cuti' => 0, // akan diupdate setelah melihat struktur tabel
        'izin' => Perizinan::where('uid', $userId)
            ->where('status', 'Diproses')
            ->count(),
        'sakit' => Sakit::where('uid', $userId)
            ->where('status', 'Diproses')
            ->count(),
        'dinas_luar' => SuratDinas::where('uid', $userId)
            ->whereIn('status', ['Diajukan', 'Diproses'])
            ->count(),
        'claim_dinas' => KlaimDinas::where('uid', $userId)
            ->whereIn('status', ['Diajukan', 'Diproses'])
            ->count(),
    ];

    if ($jatahCuti) {
        // Hanya untuk tampilan, tidak disimpan
        $jatahCuti->pinjam_tahun_prev = app(\App\Services\PeriodeCuti::class)->dipinjamSebelumnya($jatahCuti, auth()->user()->tmk);
    }

    return Inertia::render('User/Dashboard', [
        'jatahCuti' => $jatahCuti,
        'statistik' => $statistik,
        'pengajuanMenunggu' => $pengajuanMenunggu,
        'bulanTahun' => $currentDate->locale('id')->isoFormat('MMMM YYYY'),
    ]);
}

public function getPimpinan()
{
    $user = auth()->user();
    
    // Ambil user dengan jabatan pimpinan
    $pimpinan = User::where('active', 1)
        ->whereNull('tanggal_keluar') 
        ->where('id', '!=', $user->id)
        ->where(function($query) {
            $query->whereIn('jabatan', ['head', 'direksi', 'ceo', 'cfo', 'coo', 'cto'])
                  ->orWhere(fn ($q) => $q->withAnyRoleName(['eksekutif', 'head', 'it']))
                  ->orWhere('primary_is_head', true)
                  ->orWhereHas('positions', fn ($q) => $q->where('is_head', true));
        })
        ->select('id', 'name', 'jabatan', 'divisi')
        ->orderBy('name')
        ->get();
    
    return response()->json($pimpinan);
}

    /**
     * Kirim email undangan bergabung & buat password baru
     */
    public function sendInvitation($id)
    {
        $user = User::findOrFail($id);

        if ($user->isAdmin() && !auth()->user()->isAdmin()) {
            return response()->json(['success' => false, 'message' => 'Undangan untuk admin hanya bisa dikirim oleh admin.'], 403);
        }

        if (empty($user->email)) {
            return response()->json([
                'success' => false,
                'message' => 'Pegawai ini belum memiliki alamat email.'
            ], 422);
        }

        try {
            // Generate password reset token menggunakan Password Broker Laravel
            $token = Password::broker()->createToken($user);

            // Antrekan email undangan
            Mail::to($user->email)->queue(
                (new UndanganBergabungPegawai($user, $token))->onConnection('database')
            );

            return response()->json([
                'success' => true,
                'message' => 'Link undangan aktivasi berhasil dikirim ke email ' . $user->email
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal mengirim email undangan: ' . $e->getMessage()
            ], 500);
        }
    }


    
}
