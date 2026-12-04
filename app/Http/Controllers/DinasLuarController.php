<?php

namespace App\Http\Controllers;

use App\Models\SuratDinas;
use App\Models\User;
use App\Models\Setting;
use App\Models\Kehadiran;
use App\Models\Holiday;
use Carbon\Carbon;
use App\Services\DinasApproval;
use App\Services\NomorSuratDinas;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Log;
use Barryvdh\DomPDF\Facade\Pdf;
use App\Mail\SuratDinasDiajukan;
use App\Mail\SuratDinasPemohon;
use App\Mail\StatusSuratDinasDiupdate;
use App\Models\KlaimDinas;
use App\Models\KlaimDinasItem;
use App\Services\KlaimDinasExcelService;
use App\Services\KlaimDinasExcelParser;
use App\Mail\KlaimDinasDiajukan;
use App\Mail\StatusKlaimDinasDiupdate;
use Illuminate\Support\Str;

class DinasLuarController extends Controller
{
    /** Batasi surat dinas pada yang boleh dilihat user (daftar riwayat dan PDF). */
    private function batasiRiwayat($query, User $user, DinasApproval $flow): void
    {
        // Dibatasi hanya jika tidak punya role yang boleh melihat semua data
        $limited = !$user->hasAnyRoleName(['admin', 'hrd', 'eksekutif', 'it'])
            && !$flow->isFinalApprover($user);
        $headDivisions = $user->headDivisions();

        // Jika Pegawai: tampilkan pengajuan miliknya sendiri atau yang menugaskan dirinya
        if ($limited && !$user->isHead()) {
            $query->where(function ($q) use ($user) {
                $q->where('uid', $user->id)
                  ->orWhere('pemberi_tugas_id', $user->id);
            });
        }
        // Jika Head / Atasan: tampilkan pengajuan miliknya, yang menugaskan dirinya, atau divisinya
        elseif ($limited) {
            $query->where(function ($q) use ($user, $headDivisions) {
                $q->where('uid', $user->id)
                  ->orWhere('pemberi_tugas_id', $user->id)
                  ->orWhere('disetujui_atasan_id', $user->id)
                  ->orWhere('pemberi_tugas', $user->name);

                if (!empty($headDivisions)) {
                    $q->orWhereHas('user', function ($sub) use ($headDivisions) {
                        $sub->whereIn('divisi', $headDivisions);
                    });
                }
            });
        }
        // Jika HRD / Admin: tampilkan seluruh pengajuan tanpa batasan
    }

    /**
     * Halaman Pengajuan Dinas Luar (Daftar Riwayat)
     */
    public function pengajuan(Request $request)
    {
        $user = Auth::user();

        // Ambil riwayat pengajuan surat dinas dengan relasi user, pemberi tugas, approver atasan, dan approver HRD
        $flow = app(DinasApproval::class);
        $query = SuratDinas::with(['user.roles', 'user.positions', 'approver', 'pemberiTugasUser', 'atasanApprover', 'approvals']);

        $this->batasiRiwayat($query, $user, $flow);

        $pengajuanList = $query->orderBy('created_at', 'desc')->get()->each(function ($surat) use ($flow, $user) {
            $surat->setAttribute('approval_steps', array_values($flow->steps($surat)));
            $surat->setAttribute('my_slots', $flow->pendingSlotsFor($user, $surat));
        });

        return Inertia::render('DinasLuar/Pengajuan', [
            'pengajuanList' => $pengajuanList,
            'divisiOptions' => \App\Models\OrgOption::names('divisi'),
            'ttdSettings' => [
                'hrd_nama' => Setting::getValue('dinas_ttd_hrd_nama', 'Jupiter'),
                'hrd_jabatan' => Setting::getValue('dinas_ttd_hrd_jabatan', 'Head Of IAD & HRD'),
                'finance_jabatan' => Setting::getValue('dinas_ttd_finance_jabatan', 'Head Of Finance, Accounting & Tax'),
                'divisi_hrd' => $flow->divisionFor('hrd') ?? '',
                'divisi_finance' => $flow->divisionFor('finance') ?? '',
                'divisi_direksi' => $flow->divisionFor('direksi') ?? '',
            ],
        ]);
    }

    /**
     * Simpan pengaturan nama & jabatan penandatangan PDF / Sheets Dinas Luar
     */
    public function updateTtdSettings(Request $request)
    {
        $user = Auth::user();
        if (!$user || !$user->hasAnyRoleName(['admin', 'hrd'])) {
            abort(403, 'Hanya HRD atau Admin yang dapat mengubah pengaturan ini.');
        }

        $validated = $request->validate([
            'hrd_nama' => 'required|string|max:100',
            'hrd_jabatan' => 'required|string|max:150',
            'finance_jabatan' => 'required|string|max:150',
            'divisi_hrd' => 'nullable|string|exists:org_options,name',
            'divisi_finance' => 'nullable|string|exists:org_options,name',
            'divisi_direksi' => 'nullable|string|exists:org_options,name',
        ]);

        Setting::setValue('dinas_ttd_hrd_nama', trim($validated['hrd_nama']));
        Setting::setValue('dinas_ttd_hrd_jabatan', trim($validated['hrd_jabatan']));
        Setting::setValue('dinas_ttd_finance_jabatan', trim($validated['finance_jabatan']));
        foreach (['hrd', 'finance', 'direksi'] as $slot) {
            Setting::setValue("dinas_divisi_{$slot}", $validated["divisi_{$slot}"] ?? '');
        }

        return back()->with('success', 'Pengaturan penandatangan PDF & Sheets berhasil disimpan.');
    }

    /**
     * Halaman Tambah Pengajuan Surat Perjalanan Dinas Baru
     */
    public function create()
    {
        $user = Auth::user();
        $alur = app(DinasApproval::class);

        // Pemberi tugas hanya Head/Manager/SPV: dari divisi sendiri, atau semua bila tidak ada
        $sendiri = $user ? $alur->atasanOptions($user) : collect();

        return Inertia::render('DinasLuar/Create', [
            'atasanOptions' => $sendiri->isNotEmpty() ? $sendiri : $alur->pimpinanOptions($user),
            'defaultAtasanId' => $user ? $alur->defaultAtasanId($user) : null,
            'dariDivisiSendiri' => $sendiri->isNotEmpty(),
            'direkturOptions' => $alur->direkturOptions($user),
            'pemohonHead' => (bool) $user?->isHeadOf($user->divisi),
            'punyaDivisiHead' => (bool) $user?->headDivisions(),
        ]);
    }

    /**
     * Simpan Pengajuan Surat Perjalanan Dinas
     */
    public function store(Request $request)
    {
        $user = Auth::user();

        $validator = Validator::make($request->all(), [
            'email' => 'required|email|max:255',
            'nama_lengkap' => 'required|string|max:255',
            'nomor_surat' => 'nullable|string|max:255',
            'jabatan' => 'required|string|in:Staff,Manager,Head,staff,manager,head',
            'pemberi_tugas' => [$user ? 'nullable' : 'required', 'string', 'max:255'],
            'pemberi_tugas_id' => 'nullable|exists:users,id',
            'tanggal_berangkat' => 'required|date',
            'tanggal_kembali' => 'nullable|date',
            'keterangan_kembali' => 'nullable|string|max:255',
            'tujuan' => 'required|string|max:255',
            'keperluan' => 'required|string|max:1000',
            'transportasi' => 'required|string|max:255',
            'ajukan_advance' => 'boolean',
            'panjar_nominal' => 'nullable|string|max:255',
            'panjar_terbilang' => 'nullable|string|max:255',
            'nama_rekening' => 'nullable|string|max:255',
            'nomor_rekening' => 'nullable|string|max:255',
            'nama_bank' => 'nullable|string|max:255',
        ], [
            'email.required' => 'Email wajib diisi',
            'nama_lengkap.required' => 'Nama lengkap wajib diisi',
            'pemberi_tugas.required' => 'Pemberi Tugas (Atasan Langsung) wajib diisi',
            'jabatan.required' => 'Jabatan wajib dipilih (Staff, Manager, atau Head)',
            'jabatan.in' => 'Jabatan harus salah satu dari: Staff, Manager, atau Head',
            'tanggal_berangkat.required' => 'Tanggal berangkat wajib diisi',
            'tujuan.required' => 'Tujuan perjalanan dinas wajib diisi',
            'keperluan.required' => 'Keperluan perjalanan dinas wajib diisi',
            'transportasi.required' => 'Moda transportasi wajib diisi',
        ]);

        if ($validator->fails()) {
            return back()->withErrors($validator)->withInput();
        }

        $validated = $validator->validated();

        $ajukanAdvance = $request->boolean('ajukan_advance');

        // Resolusi pemberi_tugas & pemberi_tugas_id
        $pemberiTugasId = $validated['pemberi_tugas_id'] ?? null;
        $pemberiTugasName = trim($validated['pemberi_tugas'] ?? '');
        $pemberiTugasUser = null;

        if ($pemberiTugasId) {
            $pemberiTugasUser = User::find($pemberiTugasId);
            if ($pemberiTugasUser && empty($pemberiTugasName)) {
                $pemberiTugasName = $pemberiTugasUser->name;
            }
        } elseif (!empty($pemberiTugasName) && $pemberiTugasName !== '-') {
            $pemberiTugasUser = User::where('name', $pemberiTugasName)
                ->where('active', 1)
                ->first();
            $pemberiTugasId = $pemberiTugasUser?->id;
        }

        $alur = app(DinasApproval::class);
        $draft = new SuratDinas(['uid' => $user?->id, 'jabatan' => $validated['jabatan'], 'pemberi_tugas_id' => $pemberiTugasId]);

        // Pemohon login hanya boleh memilih head/manager/SPV divisinya; tanpa pilihan dipakai head
        $pilihan = $user ? $alur->atasanOptions($user) : collect();
        $suratHead = $alur->isHeadLetter($draft);

        // Pengajuan Head: pemberi tugasnya Direktur
        $direktur = $suratHead ? $alur->direkturOptions($user) : collect();
        if ($direktur->isNotEmpty()) {
            if (!$pemberiTugasId && in_array($pemberiTugasName, ['', '-'], true)) {
                $pemberiTugasId = $direktur->first()['id'];
            }

            $dipilih = $direktur->firstWhere('id', (int) $pemberiTugasId);
            if (!$dipilih) {
                return back()->withErrors(['pemberi_tugas' => 'Pengajuan Head harus dengan Direktur sebagai Pemberi Tugas.'])->withInput();
            }

            $pemberiTugasName = $dipilih['name'];
            $draft->pemberi_tugas_id = $pemberiTugasId = $dipilih['id'];
        } elseif ($pilihan->isNotEmpty() && !$suratHead) {
            if (!$pemberiTugasId && in_array($pemberiTugasName, ['', '-'], true)) {
                $pemberiTugasId = $alur->defaultAtasanId($user);
            }

            $dipilih = $pilihan->firstWhere('id', (int) $pemberiTugasId);
            if (!$dipilih) {
                return back()->withErrors(['pemberi_tugas' => 'Pilih Head, Manager, atau SPV divisi Anda sebagai Pemberi Tugas (Atasan Langsung).'])->withInput();
            }

            $pemberiTugasName = $dipilih['name'];
            $draft->pemberi_tugas_id = $pemberiTugasId = $dipilih['id'];
        }

        // Tanpa pilihan dari divisi sendiri, pemberi tugas tetap harus seorang Head/Manager/SPV
        $diisi = $pemberiTugasId || !in_array($pemberiTugasName, ['', '-'], true);
        if ($direktur->isEmpty() && $pilihan->isEmpty() && $diisi) {
            $pimpinan = $alur->pimpinanOptions($user);
            $dipilih = $pimpinan->firstWhere('id', (int) $pemberiTugasId);
            if ($pimpinan->isNotEmpty() && !$dipilih) {
                return back()->withErrors(['pemberi_tugas' => 'Pemberi Tugas harus dipilih dari daftar Head, Manager, atau SPV.'])->withInput();
            }
            if ($dipilih) {
                $pemberiTugasName = $dipilih['name'];
            }
        }

        // Surat yang butuh ACC atasan harus punya akun penandatangan, agar tidak macet
        if (in_array('atasan', $alur->requiredSlots($draft), true) && !$alur->signerFor('atasan', $draft)) {
            return back()->withErrors(['pemberi_tugas' => 'Pilih Pemberi Tugas (Atasan Langsung) dari daftar, karena beliau yang akan meng-ACC.'])->withInput();
        }

        // Nomor surat dibuat otomatis; hanya HRD/admin yang boleh menentukannya sendiri
        $nomorManual = $user?->hasAnyRoleName(['admin', 'hrd']) ? trim($validated['nomor_surat'] ?? '') : '';
        if ($nomorManual !== '' && SuratDinas::where('nomor_surat', $nomorManual)->exists()) {
            return back()->withErrors(['nomor_surat' => "Nomor surat {$nomorManual} sudah dipakai."])->withInput();
        }
        $jabatanNormalized = ucfirst(strtolower($validated['jabatan'] ?? ($user ? $user->jabatan : 'Staff')));

        $simpan = fn (string $nomorSurat) => SuratDinas::create([
            'uid' => $user ? $user->id : null,
            'email' => $validated['email'],
            'nama_lengkap' => $validated['nama_lengkap'],
            'nomor_surat' => $nomorSurat,
            'jabatan' => $jabatanNormalized,
            'pemberi_tugas' => $pemberiTugasName !== '' ? $pemberiTugasName : '-',
            'pemberi_tugas_id' => $pemberiTugasId,
            'tanggal_berangkat' => $validated['tanggal_berangkat'],
            'tanggal_kembali' => $validated['tanggal_kembali'] ?? null,
            'keterangan_kembali' => $validated['keterangan_kembali'] ?? null,
            'tujuan' => $validated['tujuan'],
            'keperluan' => $validated['keperluan'],
            'transportasi' => $validated['transportasi'],
            'ajukan_advance' => $ajukanAdvance,
            'panjar_nominal' => $ajukanAdvance ? ($validated['panjar_nominal'] ?: '-') : '-',
            'panjar_terbilang' => $ajukanAdvance ? ($validated['panjar_terbilang'] ?: '-') : '-',
            'nama_rekening' => $ajukanAdvance ? ($validated['nama_rekening'] ?: '-') : '-',
            'nomor_rekening' => $ajukanAdvance ? ($validated['nomor_rekening'] ?: '-') : '-',
            'nama_bank' => $ajukanAdvance ? ($validated['nama_bank'] ?: '-') : '-',
            'status' => 'Diajukan',
        ]);
        $suratDinas = $nomorManual !== '' ? $simpan($nomorManual) : app(NomorSuratDinas::class)->terbitkan($simpan);

        // Kirim notifikasi ke penandatangan tahap pertama
        $this->notifyWaitingSigners($suratDinas);

        // Kirim salinan PDF ke email pribadi pemohon
        if (!empty($suratDinas->email)) {
            try {
                $userTtd = $user ? $this->resolveTtdDataUri($user->ttd) : null;
                Mail::to($suratDinas->email)->queue(new SuratDinasPemohon($suratDinas, $userTtd));
            } catch (\Throwable $e) {
                Log::warning('Gagal mengirim email salinan SPD ke pemohon: ' . $e->getMessage());
            }
        }

        if (Auth::check()) {
            return redirect()->route('dinas-luar.pengajuan')->with('success', "Pengajuan Surat Perjalanan Dinas berhasil dikirim! Nomor surat: {$suratDinas->nomor_surat}");
        }

        return redirect()->back()->with('success', "Pengajuan Surat Perjalanan Dinas Anda telah berhasil dikirim dengan nomor {$suratDinas->nomor_surat}. Silakan konfirmasi ke HRD.");
    }

    /**
     * ACC / tolak oleh head yang berwenang pada tahap yang sedang terbuka
     */
    public function approveAtasan(Request $request, $id)
    {
        $user = Auth::user();
        $flow = app(DinasApproval::class);
        $suratDinas = SuratDinas::with(['user', 'pemberiTugasUser', 'approvals'])->findOrFail($id);
        $slots = $flow->pendingSlotsFor($user, $suratDinas);

        if (!$slots) {
            return back()->withErrors(['error' => 'Anda tidak berhak menyetujui pengajuan ini, atau belum giliran Anda.']);
        }

        $validated = $request->validate([
            'action' => 'required|in:Disetujui,Ditolak',
            'catatan_atasan' => 'nullable|string|max:500',
        ]);
        $catatan = trim($validated['catatan_atasan'] ?? '');

        if ($validated['action'] === 'Ditolak' && $catatan === '') {
            return back()->withErrors(['catatan_atasan' => 'Catatan alasan penolakan wajib diisi jika ditolak.']);
        }

        $sebutanAtasan = in_array('atasan', $slots, true) ? $flow->atasanTitle($suratDinas) : null;

        DB::transaction(function () use ($suratDinas, $slots, $user, $validated, $catatan, $flow, $sebutanAtasan) {
            foreach ($slots as $slot) {
                $jabatan = $slot === 'atasan' ? $sebutanAtasan : DinasApproval::LABELS[$slot];
                $suratDinas->approvals()->create([
                    'slot' => $slot, 'user_id' => $user->id, 'nama' => $user->name, 'jabatan' => trim($jabatan),
                    'status' => $validated['action'], 'catatan' => $catatan ?: null, 'decided_at' => now(),
                ]);

                // Kolom lama tetap diisi agar laporan yang sudah ada tidak berubah
                $prefix = ['atasan' => 'disetujui_atasan', 'hrd' => 'disetujui_oleh'][$slot] ?? null;
                if ($prefix) {
                    $suratDinas->{$prefix . '_id'} = $user->id;
                    $suratDinas->{$prefix . '_nama'} = $user->name;
                    $suratDinas->{$prefix . '_jabatan'} = trim($jabatan);
                    $suratDinas->{$slot === 'hrd' ? 'disetujui_pada' : 'disetujui_atasan_pada'} = now();
                }
                if ($slot === 'atasan') {
                    $suratDinas->status_atasan = $validated['action'];
                    $suratDinas->catatan_atasan = $catatan ?: null;
                }
            }

            $suratDinas->load('approvals');

            if ($validated['action'] === 'Ditolak') {
                $suratDinas->status = 'Ditolak';
                $suratDinas->catatan = $catatan;
            } else {
                $suratDinas->status = $flow->isFullyApproved($suratDinas) ? 'Disetujui' : 'Diproses';
            }
            $suratDinas->save();
        });

        if ($suratDinas->status === 'Disetujui' && $suratDinas->uid) {
            $this->syncKehadiranDinasLuar($suratDinas);
        }

        if (in_array($suratDinas->status, ['Disetujui', 'Ditolak'], true)) {
            $this->queueNotificationSuratDinasToApplicant($suratDinas);
        } else {
            // Giliran berikutnya
            $this->notifyWaitingSigners($suratDinas);
        }

        return redirect()->back()->with('success', "Keputusan Anda berhasil dicatat ({$validated['action']}).");
    }

    /**
     * HRD / Admin hanya mengatur nomor surat & catatan; status mengikuti ACC para head
     */
    public function updateStatus(Request $request, $id)
    {
        if (!Auth::user()->hasAnyRoleName(['admin', 'hrd'])) {
            return back()->withErrors(['error' => 'Anda tidak memiliki hak untuk mengubah pengajuan ini']);
        }

        $validated = $request->validate([
            'catatan' => 'nullable|string|max:500',
            'nomor_surat' => 'nullable|string|max:255',
        ]);

        $suratDinas = SuratDinas::findOrFail($id);

        $nomor = trim($validated['nomor_surat'] ?? '');
        if ($nomor !== '' && $nomor !== $suratDinas->nomor_surat) {
            if ($nomor !== NomorSuratDinas::BELUM_ADA
                && SuratDinas::where('nomor_surat', $nomor)->where('id', '!=', $suratDinas->id)->exists()) {
                return back()->withErrors(['nomor_surat' => "Nomor surat {$nomor} sudah dipakai."]);
            }
            $suratDinas->nomor_surat = $nomor;
        }

        if ($request->has('catatan')) {
            $suratDinas->catatan = $validated['catatan'];
        }

        // Dikosongkan pada surat yang belum bernomor: beri nomor otomatis
        if ($nomor === '' && $request->exists('nomor_surat')
            && in_array((string) $suratDinas->nomor_surat, ['', NomorSuratDinas::BELUM_ADA], true)) {
            app(NomorSuratDinas::class)->terbitkan(function (string $baru) use ($suratDinas) {
                $suratDinas->nomor_surat = $baru;
                $suratDinas->save();
            });
        } else {
            $suratDinas->save();
        }

        return redirect()->back()->with('success', 'Data surat dinas berhasil diperbarui.');
    }

    private function notifyWaitingSigners(SuratDinas $suratDinas): void
    {
        $suratDinas->loadMissing(['user', 'pemberiTugasUser', 'approvals']);

        foreach (app(DinasApproval::class)->waitingSigners($suratDinas) as $signer) {
            if (!empty($signer->email)) {
                $this->queueNotificationToAtasan($suratDinas, $signer->email);
            }
        }
    }

    /**
     * Hapus pengajuan surat dinas
     */
    public function destroy($id)
    {
        $user = Auth::user();
        $suratDinas = SuratDinas::findOrFail($id);

        if ($suratDinas->uid !== $user->id && !$user->hasAnyRoleName(['admin', 'hrd'])) {
            return back()->withErrors(['error' => 'Anda tidak memiliki akses untuk menghapus pengajuan ini']);
        }

        $suratDinas->delete();
        return redirect()->back()->with('success', 'Pengajuan Surat Perjalanan Dinas berhasil dihapus!');
    }

    /**
     * Download Formulir PDF Surat Perjalanan Dinas (dilengkapi TTD Pemohon, Atasan & HRD)
     */
    public function downloadPdf($id)
    {
        $user = Auth::user();
        $flow = app(DinasApproval::class);
        $suratDinas = SuratDinas::with(['user', 'approver', 'pemberiTugasUser', 'atasanApprover', 'approvals'])->findOrFail($id);

        $isHrdOrAdmin = $user && $user->hasAnyRoleName(['admin', 'hrd']);

        // Bisa dicetak kapan saja (tanpa menunggu ACC), tetapi hanya oleh yang berhak melihat suratnya
        if (!$isHrdOrAdmin && !$flow->pendingSlotsFor($user, $suratDinas)) {
            $terlihat = SuratDinas::whereKey($suratDinas->id);
            $this->batasiRiwayat($terlihat, $user, $flow);
            abort_unless($terlihat->exists(), 403, 'Anda tidak memiliki akses ke surat dinas ini.');
        }

        // 1. TTD Pemohon (hanya terisi jika diajukan dalam kondisi login)
        $pemohonUser = $suratDinas->uid ? $suratDinas->user : null;
        $userTtd = $this->resolveTtdDataUri($pemohonUser?->ttd);

        // 2. TTD para penandatangan sesuai ACC masing-masing
        $ttd = [];
        foreach ($flow->steps($suratDinas) as $slot => $step) {
            if ($step['status'] === 'Disetujui') {
                $ttd[$slot] = $this->resolveTtdDataUri(User::find($step['user_id'])?->ttd, 'asset/acc.png');
            } elseif ($step['status'] === 'Ditolak') {
                $ttd[$slot] = $this->resolveAssetDataUri('asset/rejected.png');
            }
        }

        $pdf = Pdf::loadView('pdf.surat-dinas', [
            'surat' => $suratDinas,
            'userTtd' => $userTtd,
            'atasanTtd' => $ttd['atasan'] ?? null,
            'hrdTtd' => $ttd['hrd'] ?? null,
            'financeTtd' => $ttd['finance'] ?? null,
            'direksiTtd' => $ttd['direksi'] ?? null,
        ])->setPaper('a4', 'portrait');

        $filename = 'SPD_' . str_replace(['/', '\\'], '_', $suratDinas->nomor_surat) . '.pdf';
        return $pdf->stream($filename);
    }

    /**
     * Sinkronisasi status kehadiran DL (Dinas Luar) pada hari kerja saat SPD disetujui
     */
    private function syncKehadiranDinasLuar(SuratDinas $suratDinas): void
    {
        if (!$suratDinas->uid || !$suratDinas->tanggal_berangkat) {
            return;
        }

        $startDate = Carbon::parse($suratDinas->tanggal_berangkat)->startOfDay();
        $endDate = ($suratDinas->tanggal_kembali && $suratDinas->keterangan_kembali !== 'Selesai')
            ? Carbon::parse($suratDinas->tanggal_kembali)->startOfDay()
            : $startDate->copy();

        if ($endDate->lt($startDate)) {
            $endDate = $startDate->copy();
        }

        $holidayDates = Holiday::whereBetween('date', [$startDate->format('Y-m-d'), $endDate->format('Y-m-d')])
            ->pluck('date')
            ->map(fn ($d) => Carbon::parse($d)->format('Y-m-d'))
            ->toArray();

        $keterangan = 'Dinas Luar: ' . $suratDinas->tujuan
            . ($suratDinas->nomor_surat && $suratDinas->nomor_surat !== 'Menunggu Penetapan HRD'
                ? ' (' . $suratDinas->nomor_surat . ')'
                : '');

        $cursor = $startDate->copy();
        while ($cursor->lte($endDate)) {
            $dateStr = $cursor->format('Y-m-d');
            if ($cursor->dayOfWeek >= 1 && $cursor->dayOfWeek <= 5 && !in_array($dateStr, $holidayDates, true)) {
                Kehadiran::updateOrCreate(
                    [
                        'uid' => $suratDinas->uid,
                        'tanggal' => $dateStr,
                    ],
                    [
                        'status' => 'DL',
                        'keterangan' => $keterangan,
                        'jam_kedatangan' => null,
                        'jam_pulang' => null,
                    ]
                );
            }
            $cursor->addDay();
        }
    }

    /**
     * Hapus entri kehadiran DL jika persetujuan SPD dibatalkan / ditolak HRD
     */
    private function rollbackKehadiranDinasLuar(SuratDinas $suratDinas): void
    {
        if (!$suratDinas->uid || !$suratDinas->tanggal_berangkat) {
            return;
        }

        $startDate = Carbon::parse($suratDinas->tanggal_berangkat)->format('Y-m-d');
        $endDate = ($suratDinas->tanggal_kembali && $suratDinas->keterangan_kembali !== 'Selesai')
            ? Carbon::parse($suratDinas->tanggal_kembali)->format('Y-m-d')
            : $startDate;

        Kehadiran::where('uid', $suratDinas->uid)
            ->whereBetween('tanggal', [$startDate, $endDate])
            ->where('status', 'DL')
            ->delete();
    }

    /**
     * Konversi file TTD user ke base64 data URI agar aman dirender DomPDF
     */
    private function resolveTtdDataUri(?string $ttdFilename, ?string $fallbackPublicAsset = null): ?string
    {
        if (!empty($ttdFilename)) {
            $cleanName = basename($ttdFilename);
            $candidates = [
                storage_path('app' . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . 'ttd' . DIRECTORY_SEPARATOR . $cleanName),
                public_path('storage' . DIRECTORY_SEPARATOR . 'ttd' . DIRECTORY_SEPARATOR . $cleanName),
            ];
            foreach ($candidates as $path) {
                if (file_exists($path)) {
                    $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION)) ?: 'png';
                    $mime = $ext === 'jpg' ? 'jpeg' : $ext;
                    return 'data:image/' . $mime . ';base64,' . base64_encode(file_get_contents($path));
                }
            }
        }

        return $fallbackPublicAsset ? $this->resolveAssetDataUri($fallbackPublicAsset) : null;
    }

    private function resolveAssetDataUri(string $relativePublicPath): ?string
    {
        $fullPath = public_path($relativePublicPath);
        if (!file_exists($fullPath)) {
            return null;
        }
        $ext = strtolower(pathinfo($fullPath, PATHINFO_EXTENSION)) ?: 'png';
        $mime = $ext === 'jpg' ? 'jpeg' : $ext;
        return 'data:image/' . $mime . ';base64,' . base64_encode(file_get_contents($fullPath));
    }

    /**
     * Kirim email notifikasi pengajuan SPD ke Atasan / Pemberi Tugas
     */
    private function queueNotificationToAtasan(SuratDinas $suratDinas, string $atasanEmail): void
    {
        try {
            if (filter_var($atasanEmail, FILTER_VALIDATE_EMAIL)) {
                Mail::to($atasanEmail)->queue(
                    (new SuratDinasDiajukan($suratDinas))->onConnection('database')
                );
            }
        } catch (\Throwable $e) {
            Log::error('Gagal mengantrekan email notifikasi surat dinas ke atasan.', [
                'surat_dinas_id' => $suratDinas->id,
                'email' => $atasanEmail,
                'exception' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Halaman Claim Dinas (Daftar Riwayat Realisasi Biaya)
     */
    public function pencatatan(Request $request)
    {
        $user = Auth::user();

        $query = KlaimDinas::with(['items', 'user', 'pemeriksa']);

        $limited = !$user->hasAnyRoleName(['admin', 'hrd', 'eksekutif', 'it']);
        $headDivisions = $user->headDivisions();

        // Jika Pegawai: hanya tampilkan klaim dinas miliknya sendiri
        if ($limited && !$user->isHead()) {
            $query->where('uid', $user->id);
        }
        // Jika Head / Atasan: tampilkan klaim dari divisinya atau miliknya sendiri
        elseif ($limited) {
            $query->where(function ($q) use ($user, $headDivisions) {
                $q->where('uid', $user->id);
                if (!empty($headDivisions)) {
                    $q->orWhereIn('divisi', $headDivisions)
                      ->orWhereHas('user', function ($sub) use ($headDivisions) {
                          $sub->whereIn('divisi', $headDivisions);
                      });
                }
            });
        }
        // Jika HRD / Admin: tampilkan seluruh klaim

        $klaimList = $query->orderBy('created_at', 'desc')->get();

        return Inertia::render('DinasLuar/ClaimDinas', [
            'klaimList' => $klaimList,
        ]);
    }

    /**
     * Halaman Buat Pengajuan Claim Dinas Baru (Bisa Publik / Tanpa Login atau Login)
     */
    public function createKlaim()
    {
        $user = Auth::user();

        // Ambil daftar nomor SPD yang pernah diajukan (jika login)
        $spdList = [];
        if ($user) {
            // Hanya SPD yang sudah bernomor dan tidak ditolak
            $spdList = SuratDinas::where('uid', $user->id)
                ->whereNotIn('nomor_surat', ['', NomorSuratDinas::BELUM_ADA])
                ->where('status', '!=', 'Ditolak')
                ->orderBy('created_at', 'desc')
                ->orderBy('id', 'desc')
                ->pluck('nomor_surat');
        }

        return Inertia::render('DinasLuar/CreateKlaim', [
            'spdList' => $spdList,
        ]);
    }

    /**
     * Parse File Excel Realisasi Klaim Dinas dan kembalikan data JSON untuk auto-fill form
     */
    public function parseKlaimExcel(Request $request, KlaimDinasExcelParser $parser)
    {
        $request->validate([
            'excel_file' => 'required|file|mimes:xlsx,xls|max:10240',
        ], [
            'excel_file.required' => 'Pilih file Excel template klaim terlebih dahulu',
            'excel_file.mimes' => 'File harus berformat Excel (.xlsx atau .xls)',
            'excel_file.max' => 'Ukuran file Excel maksimal 10 MB',
        ]);

        try {
            $file = $request->file('excel_file');
            $data = $parser->parse($file->getRealPath());

            return response()->json([
                'status' => 'success',
                'message' => 'File Excel berhasil dibaca dan dimasukkan ke form!',
                'data' => $data,
            ]);
        } catch (\Throwable $e) {
            Log::error('Gagal membaca file Excel Klaim Dinas: ' . $e->getMessage(), [
                'trace' => $e->getTraceAsString(),
            ]);

            return response()->json([
                'status' => 'error',
                'message' => 'Gagal membaca file Excel. Pastikan format template sesuai dengan Template_Klaim_SDinas.xlsx (' . $e->getMessage() . ')',
            ], 422);
        }
    }

    /**
     * Simpan Pengajuan Claim Dinas Baru (Support PDF upload / Offline)
     */
    public function storeKlaim(Request $request)
    {
        $user = Auth::user();

        $validated = $request->validate([
            'nama_lengkap' => 'required|string|max:255',
            'email' => 'required|email|max:255',
            'jabatan' => 'nullable|string|max:255',
            'divisi' => 'nullable|string|max:255',
            'nomor_surat_dinas' => 'nullable|string|max:255',
            'kegiatan' => 'required|string|max:255',
            'periode_awal' => 'nullable|date',
            'periode_akhir' => $request->filled('periode_awal') ? 'nullable|date|after_or_equal:periode_awal' : 'nullable|date',
            'kota_penandatangan' => 'nullable|string|max:255',
            'tanggal_pengajuan' => 'required|date',
            'cash_advance' => 'nullable|numeric|min:0',
            'no_rekening' => 'nullable|string|max:255',
            'nama_bank' => 'nullable|string|max:255',
            'nama_rekening' => 'nullable|string|max:255',
            'metode_nota' => 'required|in:pdf,offline',
            'file_nota' => 'nullable|file|mimes:pdf|max:10240', // max 10MB
            'catatan_pemohon' => 'nullable|string|max:1000',
            'items' => 'required|array|min:1',
            'items.*.tanggal' => 'nullable|date',
            'items.*.rincian_biaya' => 'required|string|max:255',
            'items.*.nominal' => 'required|numeric|min:0',
        ], [
            'nama_lengkap.required' => 'Nama lengkap wajib diisi',
            'email.required' => 'Email wajib diisi',
            'kegiatan.required' => 'Nama kegiatan perjalanan dinas wajib diisi',
            'periode_akhir.after_or_equal' => 'Periode dinas selesai tidak boleh sebelum periode mulai',
            'tanggal_pengajuan.required' => 'Tanggal pengajuan wajib diisi',
            'items.required' => 'Minimal harus mengisi 1 rincian biaya',
            'items.min' => 'Minimal harus mengisi 1 rincian biaya',
            'file_nota.mimes' => 'File bukti nota harus berupa berkas PDF',
            'file_nota.max' => 'Ukuran file bukti nota maksimal 10 MB',
        ]);

        // Cek jika metode nota PDF tapi belum unggah file
        if ($validated['metode_nota'] === 'pdf' && !$request->hasFile('file_nota')) {
            return back()->withErrors(['file_nota' => 'Anda memilih pengiriman via PDF, harap unggah berkas bukti nota dalam format PDF.'])->withInput();
        }

        // Upload file nota jika ada
        $fileNotaPath = null;
        if ($request->hasFile('file_nota')) {
            $file = $request->file('file_nota');
            $fileName = 'NOTA_' . time() . '_' . Str::slug($validated['nama_lengkap']) . '.pdf';
            $fileNotaPath = $file->storeAs('nota_klaim_dinas', $fileName, 'public');
        }

        // Hitung total realisasi dan sisa kurang
        $totalRealisasi = 0;
        foreach ($validated['items'] as $item) {
            $totalRealisasi += (float)$item['nominal'];
        }
        $cashAdvance = (float)($validated['cash_advance'] ?? 0);
        $sisaKurang = $totalRealisasi - $cashAdvance;

        // Generate Nomor Klaim Otomatis: urutan per tahun (WIB), mulai lagi dari 001 setiap tahun baru
        $sekarang = now('Asia/Jakarta');
        $year = $sekarang->year;
        $monthRomawi = [1 => 'I', 2 => 'II', 3 => 'III', 4 => 'IV', 5 => 'V', 6 => 'VI', 7 => 'VII', 8 => 'VIII', 9 => 'IX', 10 => 'X', 11 => 'XI', 12 => 'XII'][$sekarang->month];
        $urutanTerakhir = (int) KlaimDinas::where('nomor_klaim', 'like', "CLM/SLG/{$year}/%")
            ->pluck('nomor_klaim')
            ->map(fn ($nomor) => (int) Str::afterLast($nomor, '/'))
            ->max();
        $nextNum = $urutanTerakhir + 1;
        $nomorKlaim = sprintf('CLM/SLG/%s/%s/%03d', $year, $monthRomawi, $nextNum);

        $klaim = KlaimDinas::create([
            'uid' => $user ? $user->id : null,
            'nomor_klaim' => $nomorKlaim,
            'nomor_surat_dinas' => ($validated['nomor_surat_dinas'] ?? null) === NomorSuratDinas::BELUM_ADA
                ? null
                : ($validated['nomor_surat_dinas'] ?? null),
            'nama_lengkap' => $validated['nama_lengkap'],
            'email' => $validated['email'],
            'jabatan' => $validated['jabatan'] ?? ($user ? $user->jabatan : '-'),
            'divisi' => $validated['divisi'] ?? ($user ? $user->divisi : '-'),
            'kegiatan' => $validated['kegiatan'],
            'periode_awal' => $validated['periode_awal'] ?? null,
            'periode_akhir' => $validated['periode_akhir'] ?? null,
            'kota_penandatangan' => ($validated['kota_penandatangan'] ?? null) ?: 'Jakarta',
            'tanggal_pengajuan' => $validated['tanggal_pengajuan'],
            'cash_advance' => $cashAdvance,
            'total_realisasi' => $totalRealisasi,
            'sisa_kurang' => $sisaKurang,
            'no_rekening' => $validated['no_rekening'] ?? '-',
            'nama_bank' => $validated['nama_bank'] ?? '-',
            'nama_rekening' => $validated['nama_rekening'] ?? '-',
            'metode_nota' => $validated['metode_nota'],
            'file_nota_pdf' => $fileNotaPath,
            'catatan_pemohon' => $validated['catatan_pemohon'] ?? null,
            'status' => 'Diajukan',
        ]);

        // Simpan baris-baris item rincian biaya
        foreach ($validated['items'] as $item) {
            KlaimDinasItem::create([
                'klaim_dinas_id' => $klaim->id,
                'tanggal' => $item['tanggal'] ?? null,
                'rincian_biaya' => $item['rincian_biaya'],
                'nominal' => (float)$item['nominal'],
                'keterangan' => $item['keterangan'] ?? null,
            ]);
        }

        // Kirim email notifikasi ke semua user HRD
        $this->queueNotificationKlaimToAllHrd($klaim);

        // Kirim salinan ringkasan klaim ke email pemohon
        try {
            Mail::to($klaim->email)->queue(
                (new KlaimDinasDiajukan($klaim, true))->onConnection('database')
            );
        } catch (\Throwable $e) {
            Log::warning('Gagal mengantrekan email salinan klaim dinas ke pemohon: ' . $e->getMessage());
        }

        if (Auth::check()) {
            return redirect()->route('dinas-luar.pencatatan')->with('success', "Pengajuan Claim Dinas ({$nomorKlaim}) berhasil dikirim!");
        }

        return redirect()->back()->with('success', "Pengajuan Claim Dinas ({$nomorKlaim}) telah berhasil dikirim! Silakan konfirmasi ke bagian HRD.");
    }

    /**
     * Verifikasi Claim Dinas oleh HRD (Mencatat nama pemeriksa pada 'diperiksa oleh')
     */
    public function updateStatusKlaim(Request $request, $id)
    {
        $user = Auth::user();
        if (!$user->hasAnyRoleName(['admin', 'hrd'])) {
            return back()->withErrors(['error' => 'Hanya HRD atau Admin yang berhak memverifikasi claim dinas.']);
        }

        $validated = $request->validate([
            'status' => 'required|in:Diajukan,Diproses,Disetujui,Ditolak',
            'catatan_hrd' => 'nullable|string|max:500',
        ]);

        $klaim = KlaimDinas::findOrFail($id);

        // Klaim milik sendiri harus diverifikasi HRD lain atau admin
        $milikSendiri = (int) $klaim->uid === (int) $user->id
            || (!$klaim->uid && strcasecmp((string) $klaim->email, (string) $user->email) === 0);
        if ($milikSendiri && !$user->hasAnyRoleName('admin')) {
            return back()->withErrors(['error' => 'Anda tidak bisa memverifikasi klaim milik sendiri. Minta HRD lain atau Admin.']);
        }

        $klaim->status = $validated['status'];
        
        // Ketika status diterima / diproses / disetujui, catat user HRD pemeriksa
        if (in_array($validated['status'], ['Disetujui', 'Diproses'])) {
            $klaim->diperiksa_oleh_id = $user->id;
            $klaim->diperiksa_oleh_nama = $user->name;
            $klaim->diperiksa_oleh_jabatan = $user->jabatan ?: 'Head Of HRD';
            $klaim->diperiksa_pada = now();
        } else {
            // Ditolak atau dikembalikan ke Diajukan: nama pemeriksa sebelumnya dihapus
            $klaim->diperiksa_oleh_id = null;
            $klaim->diperiksa_oleh_nama = null;
            $klaim->diperiksa_oleh_jabatan = null;
            $klaim->diperiksa_pada = null;
        }

        if ($request->has('catatan_hrd')) {
            $klaim->catatan_hrd = $validated['catatan_hrd'];
        }

        $klaim->save();

        // Kirim email notifikasi ke pemohon jika status disetujui atau ditolak
        if (in_array($validated['status'], ['Disetujui', 'Ditolak'])) {
            $this->queueNotificationKlaimToApplicant($klaim);
        }

        return redirect()->back()->with('success', "Status Claim Dinas berhasil diperbarui menjadi {$validated['status']}!");
    }

    /**
     * Download Template Excel / Hasil File Excel Claim Dinas sesuai template Template_Klaim_SDinas.xlsx
     */
    public function downloadKlaimExcel($id, KlaimDinasExcelService $excelService)
    {
        $klaim = KlaimDinas::with(['items', 'pemeriksa'])->findOrFail($id);
        $filePath = $excelService->generate($klaim);

        $downloadName = 'Klaim_Dinas_' . str_replace(['/', '\\'], '_', $klaim->nomor_klaim) . '.xlsx';
        return response()->download($filePath, $downloadName)->deleteFileAfterSend(true);
    }

    /**
     * Download / Lihat Berkas Bukti Nota PDF Klaim Dinas
     */
    public function downloadNotaPdf($id)
    {
        $user = Auth::user();
        $klaim = KlaimDinas::findOrFail($id);

        // Otorisasi: pemilik klaim atau HRD / Admin
        if ($klaim->uid !== $user->id && !$user->hasAnyRoleName(['admin', 'hrd']) && !$user->isHeadOf($klaim->divisi ?: $klaim->user?->divisi)) {
            abort(403, 'Anda tidak memiliki hak akses untuk melihat berkas nota ini.');
        }

        if (empty($klaim->file_nota_pdf) || !Storage::disk('public')->exists($klaim->file_nota_pdf)) {
            abort(404, 'Berkas bukti nota tidak ditemukan.');
        }

        $path = Storage::disk('public')->path($klaim->file_nota_pdf);
        return response()->file($path, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="' . basename($klaim->file_nota_pdf) . '"',
        ]);
    }

    /**
     * Download Blank Excel Template Klaim Dinas
     */
    public function downloadBlankTemplate()
    {
        $templatePath = storage_path('app/templates/Template_Klaim_SDinas.xlsx');
        if (file_exists($templatePath)) {
            return response()->download($templatePath, 'Template_Klaim_SDinas.xlsx');
        }
        return back()->withErrors(['error' => 'Template Excel belum tersedia']);
    }

    /**
     * Hapus pengajuan claim dinas
     */
    public function destroyKlaim($id)
    {
        $user = Auth::user();
        $klaim = KlaimDinas::findOrFail($id);

        if ($klaim->uid !== $user->id && !$user->hasAnyRoleName(['admin', 'hrd'])) {
            return back()->withErrors(['error' => 'Anda tidak memiliki hak untuk menghapus klaim ini']);
        }

        $klaim->delete();
        return redirect()->back()->with('success', 'Pengajuan Claim Dinas berhasil dihapus!');
    }

    /**
     * Kirim email notifikasi Claim Dinas ke seluruh HRD
     */
    private function queueNotificationKlaimToAllHrd(KlaimDinas $klaim): void
    {
        try {
            $hrdEmails = User::withAnyRoleName('hrd')
                ->where('active', 1)
                ->whereNull('tanggal_keluar')
                ->whereNotNull('email')
                ->where('email', '!=', '')
                ->pluck('email')
                ->filter()
                ->unique()
                ->values();

            if ($hrdEmails->isEmpty()) {
                Log::warning('Tidak ada user HRD aktif untuk notifikasi klaim dinas.', ['klaim_id' => $klaim->id]);
                return;
            }

            foreach ($hrdEmails as $email) {
                Mail::to($email)->queue(
                    (new KlaimDinasDiajukan($klaim))->onConnection('database')
                );
            }
        } catch (\Throwable $e) {
            Log::error('Gagal mengantrekan email notifikasi klaim dinas ke HRD.', [
                'klaim_id' => $klaim->id,
                'exception' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Kirim email notifikasi ke semua user ber-role HRD yang aktif
     */
    private function queueNotificationToAllHrd(SuratDinas $suratDinas): void
    {
        try {
            $hrdEmails = User::withAnyRoleName('hrd')
                ->where('active', 1)
                ->whereNull('tanggal_keluar')
                ->whereNotNull('email')
                ->where('email', '!=', '')
                ->pluck('email')
                ->filter()
                ->unique()
                ->values();

            if ($hrdEmails->isEmpty()) {
                Log::warning('Tidak ada user HRD aktif dengan email valid untuk pengiriman notifikasi pengajuan surat perjalanan dinas.', [
                    'surat_dinas_id' => $suratDinas->id,
                ]);
                return;
            }

            foreach ($hrdEmails as $email) {
                Mail::to($email)->queue(
                    (new SuratDinasDiajukan($suratDinas))->onConnection('database')
                );
            }
        } catch (\Throwable $e) {
            Log::error('Gagal mengantrekan email notifikasi pengajuan surat dinas ke HRD.', [
                'surat_dinas_id' => $suratDinas->id,
                'exception' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Kirim email balasan status (Disetujui / Ditolak) ke pemohon Surat Perjalanan Dinas
     */
    private function queueNotificationSuratDinasToApplicant(SuratDinas $suratDinas): void
    {
        try {
            $applicantEmail = $suratDinas->email;
            if (empty($applicantEmail) && $suratDinas->uid) {
                $user = User::find($suratDinas->uid);
                $applicantEmail = $user?->email;
            }

            if (!empty($applicantEmail) && filter_var($applicantEmail, FILTER_VALIDATE_EMAIL)) {
                Mail::to($applicantEmail)->queue(
                    (new StatusSuratDinasDiupdate($suratDinas))->onConnection('database')
                );
            }
        } catch (\Throwable $e) {
            Log::error('Gagal mengantrekan email update status surat dinas ke pemohon.', [
                'surat_dinas_id' => $suratDinas->id,
                'exception' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Kirim email balasan status (Disetujui / Ditolak) ke pemohon Claim Dinas
     */
    private function queueNotificationKlaimToApplicant(KlaimDinas $klaim): void
    {
        try {
            $applicantEmail = $klaim->email;
            if (empty($applicantEmail) && $klaim->uid) {
                $user = User::find($klaim->uid);
                $applicantEmail = $user?->email;
            }

            if (!empty($applicantEmail) && filter_var($applicantEmail, FILTER_VALIDATE_EMAIL)) {
                Mail::to($applicantEmail)->queue(
                    (new StatusKlaimDinasDiupdate($klaim))->onConnection('database')
                );
            }
        } catch (\Throwable $e) {
            Log::error('Gagal mengantrekan email update status klaim dinas ke pemohon.', [
                'klaim_id' => $klaim->id,
                'exception' => $e->getMessage(),
            ]);
        }
    }
}
