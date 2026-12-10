<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\JatahCuti;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Inertia;
use App\Models\PemakaianCuti;
use App\Services\CutiApproval;
use App\Services\PeriodeCuti;
use Barryvdh\DomPDF\Facade\Pdf;
use App\Mail\CutiDiajukan;
use App\Mail\StatusCutiDiupdate;
use App\Mail\CutiDisetujuiPenerimaTugas;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Log;

class CutiController extends Controller
{
    public function index()
{
    $user = auth()->user();
    
    ['jatahCuti' => $jatahCutiData, 'periodInfo' => $periodInfo] = app(PeriodeCuti::class)->ringkasan($user);

    $pemakaianCuti = PemakaianCuti::with([
        'user', 'jatahCuti', 'penerimaTugas',
        'diketahuiAtasanUser', 'diketahuiHrdUser', 'disetujuiUser'
    ])
    ->where('uid', $user->id)
    ->orderBy('tanggal_pengajuan', 'desc') 
    ->orderBy('created_at', 'desc')        
    ->paginate(10)                         
    ->through(function($item) {
        return [
            'id' => $item->id,
            'tanggal_pengajuan' => $item->tanggal_pengajuan,
            'tanggal_mulai' => $item->tanggal_mulai,
            'tanggal_selesai' => $item->tanggal_selesai,
            'jumlah_hari' => $item->jumlah_hari,
            'alasan' => $item->alasan,
            'catatan' => $item->catatan,
            'cuti_setengah_hari' => $item->cuti_setengah_hari,
            'id_penerima_tugas' => $item->id_penerima_tugas,
            'tugas' => $item->tugas,
            'jatah_cuti' => [
                'tahun' => $item->jatahCuti->tahun ?? null,
                'tahun_ke' => $item->jatahCuti->tahun_ke ?? null,
                'sisa_cuti' => $item->jatahCuti->sisa_cuti ?? 0,
            ],
            'penerima_tugas' => $item->penerimaTugas ? [
                'id' => $item->penerimaTugas->id,
                'name' => $item->penerimaTugas->name,
            ] : null,
            'diketahui_atasan_user' => $item->diketahuiAtasanUser ? [
                'id' => $item->diketahuiAtasanUser->id,
                'name' => $item->diketahuiAtasanUser->name,
                'jabatan' => $item->diketahuiAtasanUser->jabatan,
            ] : null,
            'diketahui_hrd_user' => $item->diketahuiHrdUser ? [
                'id' => $item->diketahuiHrdUser->id,
                'name' => $item->diketahuiHrdUser->name,
                'jabatan' => $item->diketahuiHrdUser->jabatan,
            ] : null,
            'disetujui_user' => $item->disetujuiUser ? [
                'id' => $item->disetujuiUser->id,
                'name' => $item->disetujuiUser->name,
                'jabatan' => $item->disetujuiUser->jabatan,
            ] : null,
            'status_diketahui_atasan' => $item->status_diketahui_atasan,
            'status_diketahui_hrd' => $item->status_diketahui_hrd,
            'status_disetujui' => $item->status_disetujui,
            'status_final' => $item->status_final,
        ];
    });
    
    return Inertia::render('User/Cuti', [
        'jatahCuti' => $jatahCutiData,
        'pemakaianCuti' => $pemakaianCuti,
        'paginationLinks' => $pemakaianCuti->linkCollection()->toArray(),
        'periodInfo' => $periodInfo,
    ]);       
}

   public function storePengajuan(Request $request)
{
    $validated = $request->validate([
        'jatah_cuti_id' => 'required|exists:jatah_cuti,id',
        'tanggal_mulai' => 'required|date',
        'tanggal_selesai' => 'required|date|after_or_equal:tanggal_mulai',
        'cuti_setengah_hari' => 'boolean',
        'alasan' => 'required|string|max:500',
        'id_penerima_tugas' => 'nullable|exists:users,id',
        'tugas' => 'nullable|string|max:1000',
        'diketahui_atasan' => 'nullable|exists:users,id',
        'diketahui_hrd' => 'nullable|exists:users,id',
        'disetujui' => 'nullable|exists:users,id',
    ]);

    $user = auth()->user();
    $approverIds = array_filter([
        $validated['diketahui_atasan'] ?? null,
        $validated['diketahui_hrd'] ?? null,
        $validated['disetujui'] ?? null,
    ]);

    if (empty($approverIds)) {
        return back()->withErrors([
            'error' => 'Minimal pilih satu approver (Atasan, HRD, atau Pimpinan).'
        ]);
    }

    if (in_array((string) $user->id, array_map('strval', $approverIds), true)) {
        return back()->withErrors([
            'error' => 'Anda tidak dapat menjadi approver untuk pengajuan cuti sendiri.'
        ]);
    }

    if ($pesan = app(CutiApproval::class)->invalidChoice($user, $validated)) {
        return back()->withErrors(['error' => $pesan]);
    }

    $jatahCuti = JatahCuti::findOrFail($validated['jatah_cuti_id']);
    
    // Validasi ownership
    if ((string)trim($jatahCuti->uid) !== (string)trim($user->id)) {
        return back()->withErrors([
            'error' => 'Jatah cuti tidak valid. Silakan pilih periode cuti yang sesuai.'
        ]);
    }
    
    // Validasi periode
    $activePeriod = $this->calculateActivePeriod($user->tmk);
    
    if ($jatahCuti->tahun_ke < $activePeriod) {
        return back()->withErrors([
            'error' => 'Tidak dapat menggunakan cuti dari periode yang sudah lewat.'
        ]);
    }
    
    if (!$user->tmk && $jatahCuti->tahun_ke > 0) {
        return back()->withErrors(['error' => 'TMK belum diisi. Hubungi HRD.']);
    }

    // Hitung jumlah hari
    $tanggalMulai = \Carbon\Carbon::parse($validated['tanggal_mulai']);
    $tanggalSelesai = \Carbon\Carbon::parse($validated['tanggal_selesai']);
    
    $jumlahHari = 0;
    if ($request->cuti_setengah_hari) {
        $jumlahHari = 0.5;
    } else {
        $currentDate = $tanggalMulai->copy();
        while ($currentDate->lte($tanggalSelesai)) {
            if ($currentDate->dayOfWeek >= 1 && $currentDate->dayOfWeek <= 5) {
                $jumlahHari++;
            }
            $currentDate->addDay();
        }
    }
    // ✅ PERUBAHAN UTAMA: Validasi sisa cuti (sudah termasuk reserved)
    if ($pesan = app(PeriodeCuti::class)->tolakPinjaman($user, $jatahCuti, $jumlahHari)) {
        return back()->withErrors(['error' => $pesan]);
    }

    $sisaCutiEfektif = floatval($jatahCuti->sisa_cuti);
    if ($sisaCutiEfektif < $jumlahHari) {
        return back()->withErrors([
            'error' => 'Sisa cuti tidak mencukupi. Sisa tersedia: ' . $sisaCutiEfektif . ' hari, Dibutuhkan: ' . $jumlahHari . ' hari'
        ]);
    }

    // Pengecekan bentrok
    $bentrok = PemakaianCuti::where('uid', $user->id)
        ->where(function($query) {
            $query->where('status_final', '!=', 'ditolak');
        })
        ->where(function($query) use ($tanggalMulai, $tanggalSelesai) {
            $query->whereBetween('tanggal_mulai', [$tanggalMulai, $tanggalSelesai])
                  ->orWhereBetween('tanggal_selesai', [$tanggalMulai, $tanggalSelesai])
                  ->orWhere(function($q) use ($tanggalMulai, $tanggalSelesai) {
                      $q->where('tanggal_mulai', '<=', $tanggalMulai)
                        ->where('tanggal_selesai', '>=', $tanggalSelesai);
                  });
        })
        ->exists();

    if ($bentrok) {
        return back()->withErrors(['error' => 'Tanggal yang dipilih bentrok dengan pengajuan cuti lainnya']);
    }

    \DB::beginTransaction();
    try {
        // ✅ RESERVE CUTI: Potong sisa_cuti dan tambah cuti_reserved
        $jatahCuti->sisa_cuti = $sisaCutiEfektif - $jumlahHari;
        $jatahCuti->cuti_reserved = floatval($jatahCuti->cuti_reserved) + $jumlahHari;
        $jatahCuti->save();
        
        // Create pengajuan cuti
        $pengajuan = PemakaianCuti::create([
            'uid' => $user->id,
            'jatah_cuti_id' => $validated['jatah_cuti_id'],
            'tanggal_mulai' => $validated['tanggal_mulai'],
            'tanggal_selesai' => $validated['tanggal_selesai'],
            'cuti_setengah_hari' => $request->cuti_setengah_hari ?? false,
            'jumlah_hari' => $jumlahHari,
            'alasan' => $validated['alasan'],
            'tanggal_pengajuan' => now(),
            'id_penerima_tugas' => $validated['id_penerima_tugas'] ?? null,
            'tugas' => $validated['tugas'] ?? null,
            'diketahui_atasan' => $validated['diketahui_atasan'] ?? null,
            'diketahui_hrd' => $validated['diketahui_hrd'] ?? null,
            'disetujui' => $validated['disetujui'] ?? null,
            'status_diketahui_atasan' => $validated['diketahui_atasan'] ? 'diproses' : null,
            'status_diketahui_hrd' => $validated['diketahui_hrd'] ? 'diproses' : null,
            'status_disetujui' => $validated['disetujui'] ? 'diproses' : null,
        ]);
        
        \DB::commit();
        
        // ✅ Kirim email notifikasi pengajuan cuti baru ke atasan, HRD, dan pimpinan yang ditunjuk
        $this->queueCutiDiajukanToApprovers($pengajuan);

        \Log::info('✅ Cuti berhasil di-reserve', [
            'pengajuan_id' => $pengajuan->id,
            'user_id' => $user->id,
            'jumlah_hari' => $jumlahHari,
            'sisa_cuti_sebelum' => $sisaCutiEfektif,
            'sisa_cuti_sesudah' => floatval($jatahCuti->sisa_cuti),
            'cuti_reserved' => floatval($jatahCuti->cuti_reserved)
        ]);
        
        return redirect()->back()->with('success', 'Pengajuan cuti berhasil diajukan. Jatah cuti telah di-reserve dan menunggu persetujuan.');
        
    } catch (\Exception $e) {
        \DB::rollBack();
        \Log::error('❌ Error saat reserve cuti', [
            'error' => $e->getMessage(),
            'user_id' => $user->id
        ]);
        return back()->withErrors(['error' => 'Gagal mengajukan cuti. Silakan coba lagi.']);
    }
}


    public function pinjamCutiNext(Request $request)
    {
        $validated = $request->validate([
            'jatah_cuti_id_current' => 'required|exists:jatah_cuti,id',
            'jatah_cuti_id_next' => 'required|exists:jatah_cuti,id',
            'jumlah_pinjam' => 'required|numeric|min:0.5|max:12',
        ]);

        $user = auth()->user();
        
        $currentJatah = JatahCuti::findOrFail($validated['jatah_cuti_id_current']);
        $nextJatah = JatahCuti::findOrFail($validated['jatah_cuti_id_next']);
        
        if ($currentJatah->uid !== $user->id || $nextJatah->uid !== $user->id) {
            return back()->withErrors(['error' => 'Jatah cuti tidak valid']);
        }
        
        if ($nextJatah->tahun_ke !== $currentJatah->tahun_ke + 1) {
            return back()->withErrors(['error' => 'Periode tidak berurutan']);
        }
        
        if ($currentJatah->tahun_ke == 0) {
            return back()->withErrors(['error' => 'Tidak dapat meminjam cuti pada periode percobaan (belum 1 tahun)']);
        }
        
        if ($nextJatah->sisa_cuti < $validated['jumlah_pinjam']) {
            return back()->withErrors(['error' => 'Sisa cuti periode berikutnya tidak mencukupi']);
        }
        
        \DB::beginTransaction();
        try {
            $currentJatah->sisa_cuti += $validated['jumlah_pinjam'];
            $currentJatah->pinjam_tahun_next += $validated['jumlah_pinjam'];
            $currentJatah->save();
            
            $nextJatah->sisa_cuti -= $validated['jumlah_pinjam'];
            $nextJatah->pinjam_tahun_prev += $validated['jumlah_pinjam'];
            $nextJatah->save();
            
            \DB::commit();
            return redirect()->back()->with('success', 'Berhasil meminjam cuti dari periode berikutnya');
            
        } catch (\Exception $e) {
            \DB::rollBack();
            return back()->withErrors(['error' => 'Gagal meminjam cuti: ' . $e->getMessage()]);
        }
    }

    public function kembalikanCutiNext(Request $request)
    {
        $validated = $request->validate([
            'jatah_cuti_id_current' => 'required|exists:jatah_cuti,id',
            'jatah_cuti_id_next' => 'required|exists:jatah_cuti,id',
            'jumlah_kembalikan' => 'required|numeric|min:0.5',
        ]);

        $user = auth()->user();
        
        $currentJatah = JatahCuti::findOrFail($validated['jatah_cuti_id_current']);
        $nextJatah = JatahCuti::findOrFail($validated['jatah_cuti_id_next']);
        
        if ($currentJatah->uid !== $user->id || $nextJatah->uid !== $user->id) {
            return back()->withErrors(['error' => 'Jatah cuti tidak valid']);
        }
        
        if ($currentJatah->pinjam_tahun_next < $validated['jumlah_kembalikan']) {
            return back()->withErrors(['error' => 'Jumlah pengembalian melebihi jumlah pinjaman']);
        }
        
        \DB::beginTransaction();
        try {
            $currentJatah->sisa_cuti -= $validated['jumlah_kembalikan'];
            $currentJatah->pinjam_tahun_next -= $validated['jumlah_kembalikan'];
            $currentJatah->save();
            
            $nextJatah->sisa_cuti += $validated['jumlah_kembalikan'];
            $nextJatah->pinjam_tahun_prev -= $validated['jumlah_kembalikan'];
            $nextJatah->save();
            
            \DB::commit();
            return redirect()->back()->with('success', 'Berhasil mengembalikan cuti ke periode berikutnya');
            
        } catch (\Exception $e) {
            \DB::rollBack();
            return back()->withErrors(['error' => 'Gagal mengembalikan cuti: ' . $e->getMessage()]);
        }
    }

public function approval(Request $request)
{
    $validated = $request->validate([
        'pemakaian_cuti_id' => 'required|exists:pemakaian_cuti,id',
        'approval_type' => 'required|in:atasan,hrd,pimpinan',
        'status' => 'required|in:disetujui,ditolak',
        'catatan' => 'nullable|string|max:500',
    ]);
    
    if ($validated['status'] === 'ditolak' && empty($validated['catatan'])) {
        return back()->withErrors(['error' => 'Catatan wajib diisi saat menolak pengajuan cuti']);
    }

    $user = auth()->user();
    $pemakaianCuti = PemakaianCuti::with('jatahCuti.user')->findOrFail($validated['pemakaian_cuti_id']);

    if ($pemakaianCuti->status_final === 'ditolak' || $pemakaianCuti->status_final === 'disetujui') {
        return back()->withErrors(['error' => 'Status pengajuan ini sudah final']);
    }

    // Cuti C1/C2 dari absensi: hanya HRD yang ACC (tanpa atasan/pimpinan); HRD mana pun boleh memutuskan
    if ($pemakaianCuti->sumber === \App\Services\CutiAbsensi::SUMBER) {
        if ($validated['approval_type'] !== 'hrd' || !$user->hasAnyRoleName(['admin', 'hrd'])) {
            return back()->withErrors(['error' => 'Cuti dari absensi hanya bisa disetujui atau ditolak oleh HRD.']);
        }
        if ($ditolak = $this->tolakJikaTerkunci($pemakaianCuti->uid)) {
            return $ditolak;
        }
        $pemakaianCuti->diketahui_hrd = $user->id;
    }

    // Validasi hak approval
    $canApprove = false;
    $statusField = '';

    if ($validated['approval_type'] == 'atasan') {
        $canApprove = $pemakaianCuti->diketahui_atasan == $user->id;
        $statusField = 'status_diketahui_atasan';
    } elseif ($validated['approval_type'] === 'hrd') {
        $canApprove = $pemakaianCuti->diketahui_hrd == $user->id;
        $statusField = 'status_diketahui_hrd';
    } elseif ($validated['approval_type'] === 'pimpinan') {
        $canApprove = $pemakaianCuti->disetujui == $user->id;
        $statusField = 'status_disetujui';
    }

    if (!$canApprove) {
        return back()->withErrors(['error' => 'Anda tidak memiliki hak untuk menyetujui pengajuan ini']);
    }

    \DB::beginTransaction();
    try {
        $statusFinalSebelumnya = $pemakaianCuti->status_final;
        $pemakaianCuti->$statusField = $validated['status'];

        // Simpan catatan
        if (!empty($validated['catatan'])) {
            $timestamp = now()->format('d/m/Y H:i');
            $catatanBaru = "[{$user->name} - {$timestamp}]\n{$validated['catatan']}\n\n";
            $pemakaianCuti->catatan = $catatanBaru . ($pemakaianCuti->catatan ?? '');
        }

        $statusFinalBaru = $pemakaianCuti->updateStatusFinal();
        $pemakaianCuti->save();

        $jatahCuti = $pemakaianCuti->jatahCuti;
        $jumlahHari = floatval($pemakaianCuti->jumlah_hari);

        // ✅ JIKA STATUS FINAL BERUBAH MENJADI DISETUJUI
        if ($statusFinalSebelumnya !== 'disetujui' && $statusFinalBaru === 'disetujui') {
            // Pindahkan dari reserved ke cuti_dipakai
            $jatahCuti->cuti_reserved = max(0, floatval($jatahCuti->cuti_reserved) - $jumlahHari);
            $jatahCuti->cuti_dipakai = floatval($jatahCuti->cuti_dipakai) + $jumlahHari;
            $jatahCuti->save();
            
            // Update kehadiran
            $this->updateKehadiranForCuti($pemakaianCuti);
            
            \Log::info('✅ Cuti disetujui - dipindahkan dari reserved ke dipakai', [
                'user' => $jatahCuti->user->name,
                'jumlah_hari' => $jumlahHari,
                'cuti_reserved' => floatval($jatahCuti->cuti_reserved),
                'cuti_dipakai' => floatval($jatahCuti->cuti_dipakai),
                'sisa_cuti' => floatval($jatahCuti->sisa_cuti)
            ]);
        }
        
        // ✅ JIKA STATUS FINAL BERUBAH MENJADI DITOLAK
        if ($statusFinalSebelumnya !== 'ditolak' && $statusFinalBaru === 'ditolak') {
            // Kembalikan dari reserved ke sisa_cuti
            $jatahCuti->cuti_reserved = max(0, floatval($jatahCuti->cuti_reserved) - $jumlahHari);
            $jatahCuti->sisa_cuti = floatval($jatahCuti->sisa_cuti) + $jumlahHari;
            $jatahCuti->save();
            
            \Log::info('✅ Cuti ditolak - dikembalikan dari reserved ke sisa', [
                'user' => $jatahCuti->user->name,
                'jumlah_hari' => $jumlahHari,
                'cuti_reserved' => floatval($jatahCuti->cuti_reserved),
                'sisa_cuti' => floatval($jatahCuti->sisa_cuti)
            ]);
        }

        // Cuti dari input absensi (C1/C2): catat hasil ACC ke absensi
        app(\App\Services\CutiAbsensi::class)->sinkron($pemakaianCuti->fresh());

        \DB::commit();

        // ✅ Kirim email notifikasi ke pegawai yang bersangkutan & penerima tugas jika status final berubah
        if ($statusFinalBaru === 'disetujui' && $statusFinalSebelumnya !== 'disetujui') {
            $this->queueStatusCutiNotification($pemakaianCuti);
            $this->queuePenerimaTugasNotification($pemakaianCuti);
        } elseif ($statusFinalBaru === 'ditolak' && $statusFinalSebelumnya !== 'ditolak') {
            $this->queueStatusCutiNotification($pemakaianCuti);
        }

        $message = match($statusFinalBaru) {
            'disetujui' => 'Pengajuan cuti telah disetujui. Cuti dipindahkan ke terpakai dan kehadiran telah diupdate.',
            'ditolak' => 'Pengajuan cuti telah ditolak. Jatah cuti telah dikembalikan.',
            default => $validated['status'] === 'disetujui' 
                ? 'Persetujuan berhasil. Menunggu persetujuan dari pihak lainnya.' 
                : 'Pengajuan berhasil ditolak.'
        };

        return redirect()->back()->with('success', $message);

    } catch (\Exception $e) {
        \DB::rollBack();
        \Log::error('ERROR approval cuti', [
            'error' => $e->getMessage(),
            'trace' => $e->getTraceAsString()
        ]);
        return back()->withErrors(['error' => 'Gagal mengupdate status: ' . $e->getMessage()]);
    }
}

private function updateKehadiranForCuti($pemakaianCuti)
{
    $tanggalMulai = \Carbon\Carbon::parse($pemakaianCuti->tanggal_mulai);
    $tanggalSelesai = \Carbon\Carbon::parse($pemakaianCuti->tanggal_selesai);
    $uid = $pemakaianCuti->uid;

    // Hari yang absensinya SUDAH punya status (mis. sudah diubah manual) dibiarkan apa adanya;
    // hanya tanggal yang belum punya status yang diisi cuti.
    $sudahAdaStatus = function ($tanggal) use ($uid) {
        return \App\Models\Kehadiran::where('uid', $uid)
            ->whereDate('tanggal', $tanggal)
            ->whereNotNull('status')
            ->where('status', '!=', '')
            ->exists();
    };
    
    // Tentukan status kehadiran berdasarkan jenis cuti
    if ($pemakaianCuti->cuti_setengah_hari || $pemakaianCuti->jumlah_hari == 0.5) {
        // Cuti setengah hari (0.5 hari) = C2
        $statusKehadiran = 'C2';

        if ($sudahAdaStatus($tanggalMulai->format('Y-m-d'))) {
            return;
        }
        
        // Hanya update 1 hari (tanggal mulai)
        \App\Models\Kehadiran::updateOrCreate(
            [
                'tanggal' => $tanggalMulai->format('Y-m-d'),
                'uid' => $uid
            ],
            [
                'status' => $statusKehadiran,
                'keterangan' => 'Cuti Setengah Hari',
                'jam_kedatangan' => null,
                'jam_pulang' => null
            ]
        );
    } else {
        // Cuti penuh (1 hari atau lebih) = C1
        $statusKehadiran = 'C1';
        
        // Loop dari tanggal mulai sampai tanggal selesai
        $currentDate = $tanggalMulai->copy();
        
        while ($currentDate->lte($tanggalSelesai)) {
            // Hanya update hari kerja (Senin-Jumat)
            if ($currentDate->dayOfWeek >= 1 && $currentDate->dayOfWeek <= 5
                && !$sudahAdaStatus($currentDate->format('Y-m-d'))) {
                \App\Models\Kehadiran::updateOrCreate(
                    [
                        'tanggal' => $currentDate->format('Y-m-d'),
                        'uid' => $uid
                    ],
                    [
                        'status' => $statusKehadiran,
                        'keterangan' => 'Cuti',
                        'jam_kedatangan' => null,
                        'jam_pulang' => null
                    ]
                );
            }
            
            $currentDate->addDay();
        }
    }
}
public function updateStatusFinal()
{
    // Ambil semua status yang ada
    $statuses = [
        'diketahui_atasan' => $this->diketahui_atasan ? $this->status_diketahui_atasan : null,
        'diketahui_hrd' => $this->diketahui_hrd ? $this->status_diketahui_hrd : null,
        'disetujui' => $this->disetujui ? $this->status_disetujui : null,
    ];
    
    // Filter hanya yang dipilih (tidak null)
    $activeStatuses = array_filter($statuses, function($status) {
        return $status !== null;
    });
    
    // Jika tidak ada jalur approval yang dipilih
    if (empty($activeStatuses)) {
        $this->status_final = 'diproses';
        return 'diproses';
    }
    
    // Jika ada yang ditolak
    if (in_array('ditolak', $activeStatuses)) {
        $this->status_final = 'ditolak';
        return 'ditolak';
    }
    
    // Jika semua yang dipilih sudah disetujui
    if (count(array_filter($activeStatuses, fn($s) => $s === 'disetujui')) === count($activeStatuses)) {
        $this->status_final = 'disetujui';
        return 'disetujui';
    }
    
    // Masih ada yang diproses
    $this->status_final = 'diproses';
    return 'diproses';
}

private function calculateActivePeriod($tmk)
{
    $tmkDate = \Carbon\Carbon::parse($tmk);
    $today = \Carbon\Carbon::now();
    
    $years = 0;
    $tempDate = $tmkDate->copy();
    
    while ($tempDate->copy()->addYear()->lte($today)) {
        $years++;
        $tempDate->addYear();
    }
    
    return $years; // ✅ Tanpa +1
}
    private function calculateCutiByPeriod($period, $yearDecimal = null)
    {
        if ($period == 0 || ($yearDecimal !== null && $yearDecimal < 1)) {
            return 0;
        }
        
        if ($period == 1) {
            return 12;
        } elseif ($period >= 2 && $period <= 5) {
            return 12;
        } else {
            $jumlahCuti = 12 + floor(($period - 5) / 2);
            return min($jumlahCuti, 24);
        }
    }

   public function Admin(Request $request)
{
    // Pegawai di bawah 1 tahun: siapkan jatah tahun ke-1 agar bisa dipinjam
    User::where('active', 1)->whereNull('tanggal_keluar')
        ->whereDate('tmk', '>', now()->subYear()->toDateString())->get()
        ->each(fn (User $u) => app(PeriodeCuti::class)->siapkanTahunPertama($u));

    // Query dasar dengan relasi - Hanya user aktif dan tanggal_keluar kosong
    $query = JatahCuti::whereHas('user', function ($q) {
        $q->where('active', 1)
          ->whereNull('tanggal_keluar');
    })->with(['user', 'pemakaian' => function($q) {
        $q->where('status_final', 'disetujui')->orderBy('tanggal_mulai', 'asc');
    }]);
    
    // Filter berdasarkan pencarian nama user
    if ($request->has('search') && $request->search) {
        $query->whereHas('user', function ($q) use ($request) {
            $q->where('name', 'like', '%' . $request->search . '%')
              ->where('active', 1)
              ->whereNull('tanggal_keluar');
        });
    }

    // Filter berdasarkan tahun
    if ($request->has('tahun') && $request->tahun) {
        $query->where('tahun', $request->tahun);
    }

    // Ambil semua data jatah cuti
    $jatahCutiRaw = $query->orderBy('created_at', 'desc')->get();
    
    // ✅ FILTER: Hanya tampilkan periode aktif dan masa depan
    $jatahCutiFiltered = $jatahCutiRaw->filter(function ($item) {
        if ($item->user && $item->user->tmk) {
            $activePeriod = $this->calculateActivePeriod($item->user->tmk);
            
            // Hanya tampilkan jika tahun_ke >= periode aktif
            return $item->tahun_ke >= $activePeriod;
        }
        return false;
    })->values();

    $jatahCutiFiltered->each(fn ($item) => $item->setAttribute(
        'dipinjam_sebelumnya',
        app(PeriodeCuti::class)->dipinjamSebelumnya($item, $item->user->tmk)
    ));

        

    // ✅ KIRIM SEMUA DATA TANPA PAGINATION
    // Format data agar kompatibel dengan frontend yang expect jatahCuti.data
    $jatahCuti = [
        'data' => $jatahCutiFiltered,
        'total' => $jatahCutiFiltered->count(),
        'current_page' => 1,
        'per_page' => $jatahCutiFiltered->count(),
        'last_page' => 1
    ];

    // Ambil semua user aktif untuk dropdown
    $users = User::where('active', 1)
        ->orderBy('name')
        ->get(['id', 'name', 'email', 'tmk', 'jabatan']);

    // Ambil daftar tahun unik untuk filter
    $tahunList = JatahCuti::distinct()
        ->orderBy('tahun', 'desc')
        ->pluck('tahun');

    // ✅ Ambil semua pengajuan cuti dengan relasi lengkap
    $pemakaianCuti = PemakaianCuti::with([
        'user', 
        'jatahCuti', 
        'penerimaTugas',
        'diketahuiAtasanUser', 
        'diketahuiHrdUser', 
        'disetujuiUser'
    ])
    ->orderBy('created_at', 'desc') 
    ->get()
    ->map(function($item) {
        return [
            'id' => $item->id,
            'uid' => $item->uid,
            'jatah_cuti_id' => $item->jatah_cuti_id,
            'tanggal_pengajuan' => $item->tanggal_pengajuan,
            'tanggal_mulai' => $item->tanggal_mulai,
            'tanggal_selesai' => $item->tanggal_selesai,
            'jumlah_hari' => floatval($item->jumlah_hari),
            'cuti_reserved' => $item->cuti_reserved ?? 0,
            'cuti_bersama'=>$item->cuti_bersama ?? 0,
            'sisa_cuti' => $item->sisa_cuti,
            'alasan' => $item->alasan,
            'catatan' => $item->catatan,
            'is_manual' => $item->is_manual ?? false,
            'sumber' => $item->sumber,
            'file_path' => $item->file_path ?? null,
            'cuti_setengah_hari' => $item->cuti_setengah_hari ?? false,
            'id_penerima_tugas' => $item->id_penerima_tugas,
            'tugas' => $item->tugas,
            
            // User yang mengajukan cuti
            'user' => $item->user ? [
                'id' => $item->user->id,
                'name' => $item->user->name,
                'email' => $item->user->email,
                'tmk' => $item->user->tmk,
            ] : null,
            
            // Penerima tugas delegasi
            'penerima_tugas' => $item->penerimaTugas ? [
                'id' => $item->penerimaTugas->id,
                'name' => $item->penerimaTugas->name,
            ] : null,
            
            // ID approver
            'diketahui_atasan' => $item->diketahui_atasan,
            'diketahui_hrd' => $item->diketahui_hrd,
            'disetujui' => $item->disetujui,
            
            // Data approver lengkap
            'diketahui_atasan_user' => $item->diketahuiAtasanUser ? [
                'id' => $item->diketahuiAtasanUser->id,
                'name' => $item->diketahuiAtasanUser->name,
                'jabatan' => $item->diketahuiAtasanUser->jabatan ?? null,
            ] : null,
            
            'diketahui_hrd_user' => $item->diketahuiHrdUser ? [
                'id' => $item->diketahuiHrdUser->id,
                'name' => $item->diketahuiHrdUser->name,
                'jabatan' => $item->diketahuiHrdUser->jabatan ?? null,
            ] : null,
            
            'disetujui_user' => $item->disetujuiUser ? [
                'id' => $item->disetujuiUser->id,
                'name' => $item->disetujuiUser->name,
                'jabatan' => $item->disetujuiUser->jabatan ?? null,
            ] : null,
            
            // Status approval
            'status_diketahui_atasan' => $item->status_diketahui_atasan,
            'status_diketahui_hrd' => $item->status_diketahui_hrd,
            'status_disetujui' => $item->status_disetujui,
            'status_final' => $item->status_final,
            
            // Timestamps
            'created_at' => $item->created_at,
            'updated_at' => $item->updated_at,
        ];
    });

    // Return data ke Inertia view
    return Inertia::render('Hrd/Cuti', [
        'jatahCuti' => $jatahCuti,
        'pemakaianCuti' => $pemakaianCuti,
        'users' => $users,
        'tahunList' => $tahunList,
        'filters' => [
            'search' => $request->input('search', ''),
            'tahun' => $request->input('tahun', ''),
        ],
    ]);
}

public function storePengajuanAdmin(Request $request)
{
    $validated = $request->validate([
        'uid' => 'required|exists:users,id',
        'jatah_cuti_id' => 'required|exists:jatah_cuti,id',
        'tanggal_mulai' => 'required|date',
        'tanggal_selesai' => 'required|date|after_or_equal:tanggal_mulai',
        'cuti_setengah_hari' => 'boolean',
        'alasan' => 'required|string|max:500',
        'id_penerima_tugas' => 'nullable|exists:users,id',
        'tugas' => 'nullable|string|max:1000',
        'diketahui_atasan' => 'nullable|exists:users,id',
        'diketahui_hrd' => 'nullable|exists:users,id',
        'disetujui' => 'nullable|exists:users,id',
    ]);
    
    $validated += ['diketahui_atasan' => null, 'diketahui_hrd' => null, 'disetujui' => null, 'id_penerima_tugas' => null, 'tugas' => null];

    if (!$validated['diketahui_atasan'] && !$validated['diketahui_hrd'] && !$validated['disetujui']) {
        return back()->withErrors(['error' => 'Pilih minimal satu approver (Atasan, HRD, atau Pimpinan)']);
    }
    
    $user = User::findOrFail($validated['uid']);
    $jatahCuti = JatahCuti::findOrFail($validated['jatah_cuti_id']);
    
    // ✅ Validasi ownership jatah cuti
    $jatahCutiUid = (string) trim($jatahCuti->uid);
    $selectedUserId = (string) trim($validated['uid']);
    
    if ($jatahCutiUid != $selectedUserId) {
        return back()->withErrors([
            'error' => 'Jatah cuti tidak valid untuk karyawan ini. Silakan pilih periode cuti yang sesuai.'
        ]);
    }
    
    // Validasi periode
    $activePeriod = $this->calculateActivePeriod($user->tmk);
    
    if ($jatahCuti->tahun_ke < $activePeriod) {
        return back()->withErrors([
            'error' => 'Tidak dapat menggunakan cuti dari periode yang sudah lewat. Gunakan periode aktif atau periode masa depan.'
        ]);
    }
    
    if (!$user->tmk && $jatahCuti->tahun_ke > 0) {
        return back()->withErrors(['error' => 'TMK karyawan belum diisi.']);
    }

    // Validasi approver tidak boleh sama dengan user
    $userId = $validated['uid'];
    if (
        ($validated['diketahui_atasan'] && $validated['diketahui_atasan'] == $userId) ||
        ($validated['diketahui_hrd'] && $validated['diketahui_hrd'] == $userId) ||
        ($validated['disetujui'] && $validated['disetujui'] == $userId)
    ) {
        return back()->withErrors([
            'error' => 'User tidak dapat menjadi approver untuk pengajuan cutinya sendiri.'
        ]);
    }

    if ($pesan = app(CutiApproval::class)->invalidChoice($user, $validated)) {
        return back()->withErrors(['error' => $pesan]);
    }

    $tanggalMulai = \Carbon\Carbon::parse($validated['tanggal_mulai']);
    $tanggalSelesai = \Carbon\Carbon::parse($validated['tanggal_selesai']);
    
    // Hitung jumlah hari
    $jumlahHari = 0;
    
    if ($request->cuti_setengah_hari) {
        $jumlahHari = 0.5;
    } else {
        $currentDate = $tanggalMulai->copy();
        
        while ($currentDate->lte($tanggalSelesai)) {
            if ($currentDate->dayOfWeek >= 1 && $currentDate->dayOfWeek <= 5) {
                $jumlahHari++;
            }
            $currentDate->addDay();
        }
    }

    // ✅ PERUBAHAN UTAMA: Validasi sisa cuti (sudah termasuk reserved)
    if ($pesan = app(PeriodeCuti::class)->tolakPinjaman($user, $jatahCuti, $jumlahHari)) {
        return back()->withErrors(['error' => $pesan]);
    }

    $sisaCutiEfektif = floatval($jatahCuti->sisa_cuti);
    if ($sisaCutiEfektif < $jumlahHari) {
        return back()->withErrors([
            'error' => 'Sisa cuti tidak mencukupi. Sisa tersedia: ' . $sisaCutiEfektif . ' hari, Dibutuhkan: ' . $jumlahHari . ' hari'
        ]);
    }

    // Pengecekan bentrok
    $bentrok = PemakaianCuti::where('uid', $user->id)
        ->where(function($query) {
            $query->where('status_final', '!=', 'ditolak');
        })
        ->where(function($query) use ($tanggalMulai, $tanggalSelesai) {
            $query->whereBetween('tanggal_mulai', [$tanggalMulai, $tanggalSelesai])
                  ->orWhereBetween('tanggal_selesai', [$tanggalMulai, $tanggalSelesai])
                  ->orWhere(function($q) use ($tanggalMulai, $tanggalSelesai) {
                      $q->where('tanggal_mulai', '<=', $tanggalMulai)
                        ->where('tanggal_selesai', '>=', $tanggalSelesai);
                  });
        })
        ->exists();

    if ($bentrok) {
        return back()->withErrors(['error' => 'Tanggal yang dipilih bentrok dengan pengajuan cuti lainnya']);
    }

    // ✅ TAMBAHKAN: Database Transaction + Reserve System
    \DB::beginTransaction();
    try {
        // ✅ RESERVE CUTI: Potong sisa_cuti dan tambah cuti_reserved
        $jatahCuti->sisa_cuti = $sisaCutiEfektif - $jumlahHari;
        $jatahCuti->cuti_reserved = floatval($jatahCuti->cuti_reserved) + $jumlahHari;
        $jatahCuti->save();
        
        // Create pengajuan cuti
        $pengajuan = PemakaianCuti::create([
            'uid' => $validated['uid'],
            'jatah_cuti_id' => $validated['jatah_cuti_id'],
            'tanggal_mulai' => $validated['tanggal_mulai'],
            'tanggal_selesai' => $validated['tanggal_selesai'],
            'cuti_setengah_hari' => $request->cuti_setengah_hari ?? false,
            'jumlah_hari' => $jumlahHari,
            'alasan' => $validated['alasan'],
            'tanggal_pengajuan' => now(),
            'id_penerima_tugas' => $validated['id_penerima_tugas'] ?? null,
            'tugas' => $validated['tugas'] ?? null,
            'diketahui_atasan' => $validated['diketahui_atasan'] ?? null,
            'diketahui_hrd' => $validated['diketahui_hrd'] ?? null,
            'disetujui' => $validated['disetujui'] ?? null,
            'status_diketahui_atasan' => $validated['diketahui_atasan'] ? 'diproses' : null,
            'status_diketahui_hrd' => $validated['diketahui_hrd'] ? 'diproses' : null,
            'status_disetujui' => $validated['disetujui'] ? 'diproses' : null,
        ]);
        
        \DB::commit();
        
        // ✅ Kirim email notifikasi pengajuan cuti baru ke approver yang ditunjuk
        $this->queueCutiDiajukanToApprovers($pengajuan);

        \Log::info('✅ Cuti berhasil di-reserve (Admin)', [
            'pengajuan_id' => $pengajuan->id,
            'user_id' => $user->id,
            'user_name' => $user->name,
            'jumlah_hari' => $jumlahHari,
            'sisa_cuti_sebelum' => $sisaCutiEfektif,
            'sisa_cuti_sesudah' => floatval($jatahCuti->sisa_cuti),
            'cuti_reserved' => floatval($jatahCuti->cuti_reserved)
        ]);
        
        return redirect()->back()->with('success', 'Pengajuan cuti untuk ' . $user->name . ' berhasil diajukan. Jatah cuti telah di-reserve dan menunggu persetujuan.');
        
    } catch (\Exception $e) {
        \DB::rollBack();
        \Log::error('❌ Error saat reserve cuti (Admin)', [
            'error' => $e->getMessage(),
            'user_id' => $user->id,
            'trace' => $e->getTraceAsString()
        ]);
        return back()->withErrors(['error' => 'Gagal mengajukan cuti. Silakan coba lagi.']);
    }
}
    public function store(Request $request)
{
    $validated = $request->validate([
        'uid' => 'required|exists:users,id',
        'tahun_ke' => 'required|integer|min:0',
        'tahun' => 'required|integer|min:2020',
        'jumlah_cuti' => 'required|numeric|min:0', 
        'keterangan' => 'nullable|string',
        'sisa_cuti' => 'nullable|numeric|min:0',   
        'cuti_dipakai' => 'nullable|numeric|min:0',
    ]);

    // Set default values jika tidak ada
    $validated['sisa_cuti'] = $validated['sisa_cuti'] ?? $validated['jumlah_cuti'];
    $validated['cuti_dipakai'] = $validated['cuti_dipakai'] ?? 0;

    if ($ditolak = $this->tolakJikaTerkunci($validated['uid'])) {
        return $ditolak;
    }

    JatahCuti::create($validated);

    return redirect()->back()->with('success', 'Jatah cuti berhasil ditambahkan');
}
public function destroyPengajuan($id)
{
    try {
        $pemakaianCuti = PemakaianCuti::with('jatahCuti')->findOrFail($id);
        $user = auth()->user();
        
        // Validasi hak hapus
        if ($pemakaianCuti->uid !== $user->id && !$user->hasAnyRoleName(['admin', 'hrd'])) {
            return back()->withErrors(['error' => 'Anda tidak memiliki hak untuk menghapus pengajuan ini']);
        }
        
        // Tidak bisa delete jika sudah disetujui
        if ($pemakaianCuti->status_final === 'disetujui') {
            return back()->withErrors(['error' => 'Tidak dapat menghapus pengajuan cuti yang sudah disetujui']);
        }
        
        \DB::beginTransaction();
        try {
            $jatahCuti = $pemakaianCuti->jatahCuti;
            $jumlahHari = floatval($pemakaianCuti->jumlah_hari);
            
            // ✅ KEMBALIKAN JATAH DARI RESERVED
            if ($pemakaianCuti->status_final === 'diproses') {
                // Cuti sedang diproses (reserved) - kembalikan ke sisa_cuti
                $jatahCuti->cuti_reserved = max(0, floatval($jatahCuti->cuti_reserved) - $jumlahHari);
                $jatahCuti->sisa_cuti = floatval($jatahCuti->sisa_cuti) + $jumlahHari;
                $jatahCuti->save();
                
                \Log::info('✅ Pengajuan dihapus - reserved dikembalikan', [
                    'pengajuan_id' => $id,
                    'user' => $jatahCuti->user->name,
                    'jumlah_dikembalikan' => $jumlahHari,
                    'cuti_reserved' => floatval($jatahCuti->cuti_reserved),
                    'sisa_cuti' => floatval($jatahCuti->sisa_cuti)
                ]);
            }
            // Jika status 'ditolak', tidak perlu kembalikan karena sudah dikembalikan saat ditolak
            
            // Hapus pengajuan
            $pemakaianCuti->delete();
            
            \DB::commit();
            
            return redirect()->back()->with('success', 'Pengajuan cuti berhasil dihapus dan jatah cuti telah dikembalikan');
            
        } catch (\Exception $e) {
            \DB::rollBack();
            throw $e;
        }
        
    } catch (\Exception $e) {
        \Log::error('❌ Error menghapus pengajuan cuti', [
            'error' => $e->getMessage(),
            'trace' => $e->getTraceAsString()
        ]);
        
        return back()->withErrors(['error' => 'Gagal menghapus pengajuan cuti: ' . $e->getMessage()]);
    }
}

public function update(Request $request, $id)
{
    $jatahCuti = JatahCuti::findOrFail($id);

    $validated = $request->validate([
        'uid' => 'required|exists:users,id',
        'tahun_ke' => 'required|integer|min:0',
        'tahun' => 'required|integer|min:2020',
        'jumlah_cuti' => 'required|numeric|min:0', 
        'keterangan' => 'nullable|string',
        'sisa_cuti' => 'required|numeric|min:0',    
        'cuti_dipakai' => 'required|numeric|min:0',
    ]);

    if ($ditolak = $this->tolakJikaTerkunci($jatahCuti->uid, $validated['uid'])) {
        return $ditolak;
    }

    $jatahCuti->update($validated);

    return redirect()->back()->with('success', 'Jatah cuti berhasil diperbarui');
}

    public function destroy($id)
    {
        $jatahCuti = JatahCuti::findOrFail($id);
        if ($ditolak = $this->tolakJikaTerkunci($jatahCuti->uid)) {
            return $ditolak;
        }
        $jatahCuti->delete();

        return redirect()->back()->with('success', 'Jatah cuti berhasil dihapus');
    }
    public function create()
    {
        $user = auth()->user();
        
        $jatahCutiTersedia = JatahCuti::where('uid', $user->id)
            ->where('sisa_cuti', '>', 0)
            ->orderBy('tahun', 'desc')
            ->get();
        
        return response()->json([
            'jatahCutiTersedia' => $jatahCutiTersedia
        ]);
    }

    public function getRekanKerja()
    {
        return response()->json(app(CutiApproval::class)->options(auth()->user())['rekan']);
    }

    /** Pilihan penyetuju & penerima tugas. HRD boleh meminta untuk karyawan lain (?uid=). */
    public function getApprovers(Request $request)
    {
        $user = auth()->user();
        $uid = (int) $request->query('uid', $user->id);

        if ($uid !== (int) $user->id) {
            abort_unless($user->hasAnyRoleName(['admin', 'hrd']), 403);
            $user = User::findOrFail($uid);
        }

        return response()->json(app(CutiApproval::class)->options($user));
    }

   public function calculateCuti(Request $request)
{
    try {
        $validated = $request->validate([
            'uid' => 'required|exists:users,id',
            'tahun' => 'required|integer|min:2020',
        ]);

        $userId = $validated['uid'];
        $tahun = $validated['tahun'];

        $user = User::findOrFail($userId);
        
        if (!$user->tmk) {
            return response()->json([
                'success' => false,
                'error' => 'TMK user belum diset. Silakan set TMK terlebih dahulu di data karyawan.'
            ], 400);
        }
        
        $tmk = \Carbon\Carbon::parse($user->tmk);
        $tahunTarget = \Carbon\Carbon::create($tahun, 12, 31);
        
        $diffInDays = $tmk->diffInDays($tahunTarget);
        $diffInYears = $diffInDays / 365.25;
        
        // Jatah yang diberikan pada tahun tersebut (jatah pertama = tahun ke-1)
        $tahunKe = max(1, (int) $tahun - $tmk->year);

        // Hitung jumlah cuti berdasarkan periode
        if ($tahunKe == 1) {
            $jumlahCuti = 12;
        } elseif ($tahunKe >= 2 && $tahunKe <= 5) {
            $jumlahCuti = 12;
        } else {
            $jumlahCuti = 12 + floor(($tahunKe - 5) / 2);
            $jumlahCuti = min($jumlahCuti, 24);
        }

        // ✅ CEK DUPLIKASI
        $existingRecord = JatahCuti::where('uid', $userId)
            ->where('tahun_ke', $tahunKe)
            ->first();

        // ✅ RETURN JSON RESPONSE
        return response()->json([
            'success' => true,
            'tahun_ke' => $tahunKe,
            'jumlah_cuti' => $jumlahCuti,
            'is_duplicate' => $existingRecord ? true : false,
            'debug' => [
                'tmk' => $tmk->format('Y-m-d'),
                'tahun_target' => $tahunTarget->format('Y-m-d'),
                'diff_in_days' => $diffInDays,
                'diff_in_years' => round($diffInYears, 2),
            ]
        ], 200);

    } catch (\Illuminate\Validation\ValidationException $e) {
        return response()->json([
            'success' => false,
            'error' => 'Validasi gagal: ' . implode(', ', $e->errors())
        ], 422);
    } catch (\Exception $e) {
        \Log::error('Error calculating cuti', [
            'error' => $e->getMessage(),
            'trace' => $e->getTraceAsString(),
            'request' => $request->all()
        ]);

        return response()->json([
            'success' => false,
            'error' => 'Terjadi kesalahan saat menghitung cuti: ' . $e->getMessage()
        ], 500);
    }
}

public function downloadPdf($id)
{
    $this->pastikanBolehLihatCuti($id);

    $pemakaianCuti = PemakaianCuti::with([
        'user', 'jatahCuti', 'penerimaTugas',
        'diketahuiAtasanUser', 'diketahuiHrdUser', 'disetujuiUser'
    ])->findOrFail($id);
    
    $user = auth()->user();
    
    // Hitung riwayat cuti yang sudah diambil + permohonan ini
    $riwayatCuti = PemakaianCuti::where('uid', $pemakaianCuti->uid)
        ->where('jatah_cuti_id', $pemakaianCuti->jatah_cuti_id)
        ->where(function($query) use ($id) {
            $query->where('status_final', 'disetujui')
                  ->orWhere(function($subQuery) use ($id) {
                      $subQuery->where('id', $id)
                               ->where('status_final', '!=', 'ditolak');
                  })
                  ->orWhere(function($subQuery) {
                      $subQuery->whereIn('status_final', ['diproses', 'menunggu', 'pending'])
                               ->orWhereNull('status_final');
                  });
        })
        ->where(function($query) use ($id) {
            $query->where('status_final', '!=', 'ditolak')
                  ->orWhere('id', $id);
        })
        ->where('tanggal_mulai', '<=', $pemakaianCuti->tanggal_mulai)
        ->orderBy('tanggal_mulai')
        ->get();

    // Format TMK dengan masa kerja
    $tmkFormatted = '-';
    if ($pemakaianCuti->user->tmk) {
        $tmkDate = \Carbon\Carbon::parse($pemakaianCuti->user->tmk);
        $now = \Carbon\Carbon::now();
        
        $years = $now->diffInYears($tmkDate);
        $months = $now->copy()->subYears($years)->diffInMonths($tmkDate);
        $days = $now->copy()->subYears($years)->subMonths($months)->diffInDays($tmkDate);
        
        $tmkFormatted = $tmkDate->format('d F Y') . ' (' . $years . ' tahun ' . $months . ' bulan ' . $days . ' hari)';
    }

    // === TAMBAHAN BARU: Hitung total dan available ===
    $jatahCuti = $pemakaianCuti->jatahCuti;
    
    // Total jatah cuti (termasuk pinjaman dan gabungan)
    $totalJatahCuti = $jatahCuti->jumlah_cuti 
                    + ($jatahCuti->pinjam_tahun_next ?? 0) 
                    + ($jatahCuti->gabung_tahun_lalu ?? 0);
    
    // Cuti yang direserve (sedang diproses/pending)
    $cutiReserved = $jatahCuti->cuti_reserved ?? 0;
    
    // Cuti yang sudah dipakai (approved)
    $cutiDipakai = $jatahCuti->cuti_dipakai ?? 0;
    
    // Sisa cuti = Total - Dipakai - Reserved
    $sisaCuti = $totalJatahCuti - $cutiDipakai - $cutiReserved;
    
    // Cuti yang tersedia untuk diajukan = Total - Dipakai - Reserved
    $cutiTersedia = $sisaCuti;
    
    $data = [
        'pemakaianCuti' => $pemakaianCuti,
        'riwayatCuti' => $riwayatCuti,
        'jatahCuti' => $jatahCuti,
        'user' => $pemakaianCuti->user,
        'tmkFormatted' => $tmkFormatted,
        // Data tambahan untuk perhitungan
        'totalJatahCuti' => $totalJatahCuti,
        'cutiReserved' => $cutiReserved,
        'cutiDipakai' => $cutiDipakai,
        'sisaCuti' => $sisaCuti,
        'cutiTersedia' => $cutiTersedia,
    ];

    $pdf = Pdf::loadView('pdf.formulir-cuti', $data);
    $pdf->setPaper('A4', 'portrait');
    
    $filename = 'Formulir_Cuti_' . $pemakaianCuti->user->name . '_' . date('YmdHis') . '.pdf';
    
    return $pdf->stream($filename);
}


public function indexHead(Request $request)
{
    $user = auth()->user();

    // Admin tidak memakai halaman persetujuan cuti: ACC dilakukan di Kelola Cuti
    if ($user->isAdmin()) {
        return redirect()->route('perizinan.cuti');
    }

    if (!$user->bisaMenyetujuiCuti()) {
        return redirect('/');
    }

    $filters = $request->validate([
        'bulan' => 'nullable|integer|between:1,12',
        'tahun' => 'nullable|integer|min:1900|max:2100',
    ]);
    
    ['jatahCuti' => $jatahCutiData, 'periodInfo' => $periodInfo] = app(PeriodeCuti::class)->ringkasan($user);

    // ✅ QUERY 1: Pengajuan Cuti User Sendiri (Tab "Cuti Saya")
    $cutiSayaQuery = PemakaianCuti::with([
        'user', 'jatahCuti', 'penerimaTugas',
        'diketahuiAtasanUser', 'diketahuiHrdUser', 'disetujuiUser'
    ])
    ->where('uid', $user->id);

    if (!empty($filters['bulan'])) {
        $cutiSayaQuery->whereMonth('tanggal_pengajuan', $filters['bulan']);
    }

    if (!empty($filters['tahun'])) {
        $cutiSayaQuery->whereYear('tanggal_pengajuan', $filters['tahun']);
    }

    $cutiSaya = $cutiSayaQuery
    ->orderBy('tanggal_pengajuan', 'desc')
    ->orderBy('created_at', 'desc')
    ->paginate(10, ['*'], 'cuti_saya_page')
    ->withQueryString()
    ->through(function($item) {
        return [
            'id' => $item->id,
            'uid' => $item->uid,
            'tanggal_pengajuan' => $item->tanggal_pengajuan,
            'tanggal_mulai' => $item->tanggal_mulai,
            'tanggal_selesai' => $item->tanggal_selesai,
            'jumlah_hari' => floatval($item->jumlah_hari),
            'alasan' => $item->alasan,
            'catatan' => $item->catatan,
            'cuti_setengah_hari' => $item->cuti_setengah_hari,
            'id_penerima_tugas' => $item->id_penerima_tugas,
            'tugas' => $item->tugas,
            'user' => $item->user ? [
                'id' => $item->user->id,
                'name' => $item->user->name,
                'email' => $item->user->email,
            ] : null,
            'penerima_tugas' => $item->penerimaTugas ? [
                'id' => $item->penerimaTugas->id,
                'name' => $item->penerimaTugas->name,
            ] : null,
            'jatah_cuti' => [
                'tahun' => $item->jatahCuti->tahun ?? null,
                'tahun_ke' => $item->jatahCuti->tahun_ke ?? null,
                'sisa_cuti' => $item->jatahCuti->sisa_cuti ?? 0,
            ],
            'diketahui_atasan' => $item->diketahui_atasan,
            'diketahui_hrd' => $item->diketahui_hrd,
            'disetujui' => $item->disetujui,
            'diketahui_atasan_user' => $item->diketahuiAtasanUser ? [
                'id' => $item->diketahuiAtasanUser->id,
                'name' => $item->diketahuiAtasanUser->name,
                'jabatan' => $item->diketahuiAtasanUser->jabatan,
            ] : null,
            'diketahui_hrd_user' => $item->diketahuiHrdUser ? [
                'id' => $item->diketahuiHrdUser->id,
                'name' => $item->diketahuiHrdUser->name,
                'jabatan' => $item->diketahuiHrdUser->jabatan,
            ] : null,
            'disetujui_user' => $item->disetujuiUser ? [
                'id' => $item->disetujuiUser->id,
                'name' => $item->disetujuiUser->name,
                'jabatan' => $item->disetujuiUser->jabatan,
            ] : null,
            'status_diketahui_atasan' => $item->status_diketahui_atasan,
            'status_diketahui_hrd' => $item->status_diketahui_hrd,
            'status_disetujui' => $item->status_disetujui,
            'status_final' => $item->status_final,
        ];
    });
    
    // ✅ QUERY 2: Cuti yang Butuh Validasi User (Tab "Validasi Cuti")
    $validasiCuti = PemakaianCuti::with([
        'user', 'jatahCuti', 'penerimaTugas',
        'diketahuiAtasanUser', 'diketahuiHrdUser', 'disetujuiUser'
    ])
    ->where(function($query) use ($user) {
        $query->where('diketahui_atasan', $user->id)
              ->orWhere('diketahui_hrd', $user->id)
              ->orWhere('disetujui', $user->id);
    })
    ->where('uid', '!=', $user->id)
    ->orderBy('tanggal_pengajuan', 'desc')
    ->orderBy('created_at', 'desc')
    ->paginate(10, ['*'], 'validasi_page')
    ->through(function($item) {
        return [
            'id' => $item->id,
            'uid' => $item->uid,
            'tanggal_pengajuan' => $item->tanggal_pengajuan,
            'tanggal_mulai' => $item->tanggal_mulai,
            'tanggal_selesai' => $item->tanggal_selesai,
            'jumlah_hari' => floatval($item->jumlah_hari),
            'alasan' => $item->alasan,
            'catatan' => $item->catatan,
            'cuti_reserved' => $item->cuti_reserved ?? 0,
            'cuti_bersama' => $item->cuti_bersama ?? 0,
            'cuti_setengah_hari' => $item->cuti_setengah_hari,
            'id_penerima_tugas' => $item->id_penerima_tugas,
            'tugas' => $item->tugas,
            'user' => $item->user ? [
                'id' => $item->user->id,
                'name' => $item->user->name,
                'email' => $item->user->email,
            ] : null,
            'penerima_tugas' => $item->penerimaTugas ? [
                'id' => $item->penerimaTugas->id,
                'name' => $item->penerimaTugas->name,
            ] : null,
            'jatah_cuti' => [
                'tahun' => $item->jatahCuti->tahun ?? null,
                'tahun_ke' => $item->jatahCuti->tahun_ke ?? null,
                'sisa_cuti' => $item->jatahCuti->sisa_cuti ?? 0,
            ],
            'diketahui_atasan' => $item->diketahui_atasan,
            'diketahui_hrd' => $item->diketahui_hrd,
            'disetujui' => $item->disetujui,
            'diketahui_atasan_user' => $item->diketahuiAtasanUser ? [
                'id' => $item->diketahuiAtasanUser->id,
                'name' => $item->diketahuiAtasanUser->name,
                'jabatan' => $item->diketahuiAtasanUser->jabatan,
            ] : null,
            'diketahui_hrd_user' => $item->diketahuiHrdUser ? [
                'id' => $item->diketahuiHrdUser->id,
                'name' => $item->diketahuiHrdUser->name,
                'jabatan' => $item->diketahuiHrdUser->jabatan,
            ] : null,
            'disetujui_user' => $item->disetujuiUser ? [
                'id' => $item->disetujuiUser->id,
                'name' => $item->disetujuiUser->name,
                'jabatan' => $item->disetujuiUser->jabatan,
            ] : null,
            'status_diketahui_atasan' => $item->status_diketahui_atasan,
            'status_diketahui_hrd' => $item->status_diketahui_hrd,
            'status_disetujui' => $item->status_disetujui,
            'status_final' => $item->status_final,
        ];
    });
    

    $tahunPengajuanList = PemakaianCuti::where('uid', $user->id)
        ->whereNotNull('tanggal_pengajuan')
        ->pluck('tanggal_pengajuan')
        ->map(function ($tanggal) {
            return \Carbon\Carbon::parse($tanggal)->year;
        })
        ->unique()
        ->sortDesc()
        ->values();
    
    return Inertia::render('Atasan/CutiHead', [
        'jatahCuti' => $jatahCutiData,
        'cutiSaya' => $cutiSaya,
        'validasiCuti' => $validasiCuti,
        'cutiSayaPaginationLinks' => $cutiSaya->linkCollection()->toArray(),
        'validasiPaginationLinks' => $validasiCuti->linkCollection()->toArray(),
        'tahunPengajuanList' => $tahunPengajuanList,
        'filters' => [
            'bulan' => $filters['bulan'] ?? '',
            'tahun' => $filters['tahun'] ?? '',
        ],
        'periodInfo' => $periodInfo,
    ]);
}

// ✅ UPDATE: storeManualCuti method di Controller
public function storeManualCuti(Request $request)
{
    try {
        // ✅ Log untuk debug
        \Log::info('Manual Cuti Request Data:', $request->all());
        
        $validated = $request->validate([
            'uid' => 'required|exists:users,id',
            'jatah_cuti_id' => 'required|exists:jatah_cuti,id',
            'tanggal_mulai' => 'required|date',
            'tanggal_selesai' => 'required|date|after_or_equal:tanggal_mulai',
            'cuti_setengah_hari' => 'nullable|in:0,1,true,false', // ✅ Accept multiple formats
            'alasan' => 'required|string|max:500',
            'status_final' => 'required|in:diproses,disetujui,ditolak',
            'catatan' => 'nullable|string|max:500',
            'file_cuti' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:2048',
        ]);

        if ($ditolak = $this->tolakJikaTerkunci($validated['uid'])) {
            return $ditolak;
        }

        // ✅ Convert cuti_setengah_hari to boolean
        $cutiSetengahHari = in_array($request->cuti_setengah_hari, [1, '1', 'true', true], true);
        
        \Log::info('Cuti Setengah Hari Converted:', [
            'original' => $request->cuti_setengah_hari,
            'converted' => $cutiSetengahHari,
            'type' => gettype($cutiSetengahHari)
        ]);

        // ✅ HITUNG JUMLAH HARI (exclude weekend)
        $tanggalMulai = \Carbon\Carbon::parse($validated['tanggal_mulai']);
        // Cuti setengah hari selalu satu tanggal
        if ($cutiSetengahHari) {
            $validated['tanggal_selesai'] = $validated['tanggal_mulai'];
        }
        $tanggalSelesai = \Carbon\Carbon::parse($validated['tanggal_selesai']);
        
        if ($cutiSetengahHari) {
            $jumlahHari = 0.5;
        } else {
            $jumlahHari = 0;
            $currentDate = $tanggalMulai->copy();
            
            while ($currentDate->lte($tanggalSelesai)) {
                // ✅ HANYA HITUNG SENIN-JUMAT (1-5)
                if ($currentDate->dayOfWeek >= 1 && $currentDate->dayOfWeek <= 5) {
                    $jumlahHari++;
                }
                $currentDate->addDay();
            }
        }
        
        \Log::info('DEBUG: Manual Cuti - Perhitungan hari', [
            'tanggal_mulai' => $tanggalMulai->format('Y-m-d'),
            'tanggal_selesai' => $tanggalSelesai->format('Y-m-d'),
            'cuti_setengah_hari' => $cutiSetengahHari,
            'jumlah_hari' => $jumlahHari
        ]);

        if ($jumlahHari <= 0) {
            return back()->withErrors(['error' => 'Tidak ada hari kerja pada tanggal yang dipilih']);
        }

        $jatahCuti = JatahCuti::findOrFail($validated['jatah_cuti_id']);
        if ((int) $jatahCuti->uid !== (int) $validated['uid']) {
            return back()->withErrors(['error' => 'Jatah cuti tidak valid untuk karyawan ini']);
        }

        // Status ditolak hanya dicatat; status lain memakai kuota sehingga harus lolos pemeriksaan
        if ($validated['status_final'] !== 'ditolak') {
            if ((float) $jatahCuti->sisa_cuti < $jumlahHari) {
                return back()->withErrors(['error' => 'Sisa cuti tidak mencukupi. Sisa tersedia: ' . (float) $jatahCuti->sisa_cuti . ' hari']);
            }

            if ($pesan = app(PeriodeCuti::class)->tolakPinjaman(User::findOrFail($validated['uid']), $jatahCuti, $jumlahHari, true)) {
                return back()->withErrors(['error' => $pesan]);
            }

            $bentrok = PemakaianCuti::where('uid', $validated['uid'])
                ->where('status_final', '!=', 'ditolak')
                ->whereDate('tanggal_mulai', '<=', $tanggalSelesai->toDateString())
                ->whereDate('tanggal_selesai', '>=', $tanggalMulai->toDateString())
                ->exists();

            if ($bentrok) {
                return back()->withErrors(['error' => 'Tanggal yang dipilih bentrok dengan pengajuan cuti lainnya']);
            }
        }

        // Handle file upload
        $filePath = null;
        if ($request->hasFile('file_cuti')) {
            $file = $request->file('file_cuti');
            $fileName = time() . '_' . $file->getClientOriginalName();
            $filePath = $file->storeAs('cuti_files', $fileName, 'public');
        }

        // Create pemakaian cuti
        $pemakaianCuti = PemakaianCuti::create([
            'uid' => $validated['uid'],
            'jatah_cuti_id' => $validated['jatah_cuti_id'],
            'tanggal_mulai' => $validated['tanggal_mulai'],
            'tanggal_selesai' => $validated['tanggal_selesai'],
            'jumlah_hari' => $jumlahHari,
            'cuti_setengah_hari' => $cutiSetengahHari, // ✅ Simpan sebagai boolean
            'alasan' => $validated['alasan'],
            'tanggal_pengajuan' => now(),
            'status_final' => $validated['status_final'],
            'catatan' => $validated['catatan'] ?? null,
            'file_path' => $filePath,
            'is_manual' => true,
        ]);

        \Log::info('✅ Manual Cuti Created:', [
            'id' => $pemakaianCuti->id,
            'jumlah_hari' => $pemakaianCuti->jumlah_hari,
            'cuti_setengah_hari' => $pemakaianCuti->cuti_setengah_hari
        ]);

        // Diproses: kuota dipesan dulu, sama seperti pengajuan biasa
        if ($validated['status_final'] === 'diproses') {
            $jatahCuti->cuti_reserved = floatval($jatahCuti->cuti_reserved) + $jumlahHari;
            $jatahCuti->sisa_cuti = floatval($jatahCuti->sisa_cuti) - $jumlahHari;
            $jatahCuti->save();
        }

        // Jika disetujui, update jatah cuti dan kehadiran
        if ($validated['status_final'] === 'disetujui') {
            $jatahCuti->cuti_dipakai = floatval($jatahCuti->cuti_dipakai) + $jumlahHari;
            $jatahCuti->sisa_cuti = floatval($jatahCuti->sisa_cuti) - $jumlahHari;
            $jatahCuti->save();

            // Update kehadiran
            $this->updateKehadiranForCuti($pemakaianCuti);
        }

        return redirect()->route('perizinan.cuti')
            ->with('success', 'Cuti manual berhasil ditambahkan');

    } catch (\Illuminate\Validation\ValidationException $e) {
        \Log::error('Validation Error in storeManualCuti:', [
            'errors' => $e->errors(),
            'request' => $request->all()
        ]);
        return back()->withErrors($e->errors());
    } catch (\Exception $e) {
        \Log::error('Error storing manual cuti:', [
            'message' => $e->getMessage(),
            'trace' => $e->getTraceAsString()
        ]);
        return back()->withErrors(['error' => 'Terjadi kesalahan: ' . $e->getMessage()]);
    }
}

public function downloadFileCuti($id)
{
    $this->pastikanBolehLihatCuti($id);

    try {
        $cuti = PemakaianCuti::findOrFail($id);
        
        // ✅ CEK: Jika is_manual dan ada file_path, download file
        if ($cuti->is_manual && $cuti->file_path) {
            $filePath = storage_path('app/public/' . $cuti->file_path);
            
            if (!file_exists($filePath)) {
                return back()->withErrors(['error' => 'File tidak ditemukan di server']);
            }

            return response()->download($filePath);
        }
        
        // ✅ Jika tidak manual atau tidak ada file, redirect ke generate PDF
        return $this->downloadPdf($id);
        
    } catch (\Exception $e) {
        \Log::error('Error download file cuti:', [
            'error' => $e->getMessage(),
            'cuti_id' => $id
        ]);
        return back()->withErrors(['error' => 'Gagal mengunduh file']);
    }
}


/** Selain admin: tidak boleh mengubah cuti/jatah cuti milik sendiri atau milik admin. */
private function tolakJikaTerkunci(mixed ...$uids)
{
    $actor = auth()->user();

    foreach (array_filter($uids) as $uid) {
        $target = User::find($uid);
        if ($target && !$actor->canManage($target)) {
            return back()->withErrors(['error' => 'Anda tidak bisa mengubah data cuti sendiri atau milik admin. Minta admin untuk mengubahnya.']);
        }
    }

    return null;
}

public function updateStatusDirect(Request $request, $id)
{
    $validated = $request->validate([
        'status_final' => 'required|in:disetujui,ditolak',
        'catatan' => 'nullable|string|max:500',
        'hapus_absensi' => 'nullable|boolean',
    ]);
    
    if ($validated['status_final'] === 'ditolak' && empty($validated['catatan'])) {
        return back()->withErrors(['error' => 'Catatan wajib diisi saat menolak pengajuan cuti']);
    }

    $pemakaianCuti = PemakaianCuti::with('jatahCuti.user')->findOrFail($id);
    if ($ditolak = $this->tolakJikaTerkunci($pemakaianCuti->uid)) {
        return $ditolak;
    }
    
    // Validasi: Hanya admin/hrd yang bisa edit langsung
    $user = auth()->user();
    if (!$user->hasAnyRoleName(['admin', 'hrd'])) {
        return back()->withErrors(['error' => 'Anda tidak memiliki hak untuk mengubah status ini']);
    }

    if ($pemakaianCuti->status_final === 'ditolak' && $validated['status_final'] === 'disetujui'
        && ($pesan = app(PeriodeCuti::class)->tolakPinjaman($pemakaianCuti->user, $pemakaianCuti->jatahCuti, (float) $pemakaianCuti->jumlah_hari))) {
        return back()->withErrors(['error' => $pesan]);
    }

    \DB::beginTransaction();
    try {
        $statusSebelumnya = $pemakaianCuti->status_final;
        
        // Cuti dari absensi: HRD yang memutuskan tercatat sebagai pemberi ACC
        if ($pemakaianCuti->sumber === \App\Services\CutiAbsensi::SUMBER) {
            $pemakaianCuti->diketahui_hrd = $user->id;
        }

        // Update semua status approval menjadi sesuai dengan status final yang dipilih
        if ($pemakaianCuti->diketahui_atasan) {
            $pemakaianCuti->status_diketahui_atasan = $validated['status_final'];
        }
        if ($pemakaianCuti->diketahui_hrd) {
            $pemakaianCuti->status_diketahui_hrd = $validated['status_final'];
        }
        if ($pemakaianCuti->disetujui) {
            $pemakaianCuti->status_disetujui = $validated['status_final'];
        }
        
        $pemakaianCuti->status_final = $validated['status_final'];
        
        // Tambahkan catatan
        if (!empty($validated['catatan'])) {
            $timestamp = now()->format('d/m/Y H:i');
            $catatanBaru = "[Edit Langsung oleh {$user->name} - {$timestamp}]\n";
            $catatanBaru .= $validated['catatan'] . "\n\n";
            $pemakaianCuti->catatan = $catatanBaru . ($pemakaianCuti->catatan ?? '');
        }
        
        $pemakaianCuti->save();
        
        // Pengajuan yang masih diproses sudah memesan kuota: pindahkan, jangan dipotong lagi
        if ($statusSebelumnya === 'diproses') {
            $jatah = $pemakaianCuti->jatahCuti;
            $hari = floatval($pemakaianCuti->jumlah_hari);
            $jatah->cuti_reserved = max(0, floatval($jatah->cuti_reserved) - $hari);

            if ($validated['status_final'] === 'disetujui') {
                $jatah->cuti_dipakai = floatval($jatah->cuti_dipakai) + $hari;
                $jatah->save();
                $this->updateKehadiranForCuti($pemakaianCuti);
            } else {
                $jatah->sisa_cuti = floatval($jatah->sisa_cuti) + $hari;
                $jatah->save();
            }
        }

        // Dari ditolak menjadi DISETUJUI: kurangi jatah cuti
        if ($statusSebelumnya === 'ditolak' && $validated['status_final'] === 'disetujui') {
            $jatahCutiDipakai = $pemakaianCuti->jatahCuti;
            $pemakaiCuti = $jatahCutiDipakai->user;
            
            $activePeriod = $this->calculateActivePeriod($pemakaiCuti->tmk);
            $isPeriodeAktif = ($jatahCutiDipakai->tahun_ke == $activePeriod);
            
            $jumlahHariDikurangi = floatval($pemakaianCuti->jumlah_hari);
            
            if ($isPeriodeAktif) {
                // Periode aktif
                $sisaCutiSebelum = floatval($jatahCutiDipakai->sisa_cuti);
                
                if ($sisaCutiSebelum >= $jumlahHariDikurangi) {
                    $jatahCutiDipakai->cuti_dipakai = floatval($jatahCutiDipakai->cuti_dipakai) + $jumlahHariDikurangi;
                    $jatahCutiDipakai->sisa_cuti = $sisaCutiSebelum - $jumlahHariDikurangi;
                    $jatahCutiDipakai->save();
                    
                    \Log::info('✅ Edit Status: Cuti disetujui - jatah dikurangi', [
                        'user' => $pemakaiCuti->name,
                        'periode' => $activePeriod,
                        'jumlah' => $jumlahHariDikurangi,
                        'sisa_sebelum' => $sisaCutiSebelum,
                        'sisa_sesudah' => floatval($jatahCutiDipakai->sisa_cuti)
                    ]);
                } else {
                    \DB::rollBack();
                    return back()->withErrors([
                        'error' => 'Sisa cuti tidak mencukupi. Sisa: ' . $sisaCutiSebelum . ' hari'
                    ]);
                }
            } else {
                // Peminjaman dari periode lain
                if ($jatahCutiDipakai->tahun_ke < $activePeriod) {
                    \DB::rollBack();
                    return back()->withErrors(['error' => 'Tidak dapat menggunakan cuti dari periode lalu']);
                } elseif ($jatahCutiDipakai->tahun_ke > $activePeriod) {
                    // Pinjam dari periode depan
                    $sisaCutiPeriodeDepan = floatval($jatahCutiDipakai->sisa_cuti);
                    
                    if ($sisaCutiPeriodeDepan < $jumlahHariDikurangi) {
                        \DB::rollBack();
                        return back()->withErrors([
                            'error' => 'Sisa cuti periode masa depan tidak mencukupi'
                        ]);
                    }
                    
                    $jatahCutiDipakai->cuti_dipakai = floatval($jatahCutiDipakai->cuti_dipakai) + $jumlahHariDikurangi;
                    $jatahCutiDipakai->sisa_cuti = $sisaCutiPeriodeDepan - $jumlahHariDikurangi;
                    $jatahCutiDipakai->pinjam_tahun_prev = floatval($jatahCutiDipakai->pinjam_tahun_prev) + $jumlahHariDikurangi;
                    $jatahCutiDipakai->save();
                    
                    $jatahCutiAktif = JatahCuti::where('uid', $pemakaiCuti->id)
                        ->where('tahun_ke', $activePeriod)
                        ->first();
                    
                    if ($jatahCutiAktif) {
                        $jatahCutiAktif->pinjam_tahun_next = floatval($jatahCutiAktif->pinjam_tahun_next) + $jumlahHariDikurangi;
                        $jatahCutiAktif->save();
                    }
                }
            }
            
            // Update kehadiran
            $this->updateKehadiranForCuti($pemakaianCuti);
        }
        
        // Jika status berubah dari DISETUJUI ke DITOLAK, kembalikan jatah cuti
        if ($statusSebelumnya === 'disetujui' && $validated['status_final'] === 'ditolak') {
            $jatahCutiDipakai = $pemakaianCuti->jatahCuti;
            $jumlahHariDikembalikan = floatval($pemakaianCuti->jumlah_hari);
            
            $jatahCutiDipakai->cuti_dipakai = max(0, floatval($jatahCutiDipakai->cuti_dipakai) - $jumlahHariDikembalikan);
            $jatahCutiDipakai->sisa_cuti = floatval($jatahCutiDipakai->sisa_cuti) + $jumlahHariDikembalikan;
            $jatahCutiDipakai->save();
            
            // Hapus massal absensi C1/C2 pada rentang cuti: hanya jika dipilih (default: absensi dibiarkan)
            if ($request->boolean('hapus_absensi')) {
                \App\Models\Kehadiran::where('uid', $pemakaianCuti->uid)
                    ->whereBetween('tanggal', [$pemakaianCuti->tanggal_mulai->toDateString(), $pemakaianCuti->tanggal_selesai->toDateString()])
                    ->whereIn('status', ['C1', 'C2'])
                    ->delete();
            }
            
            \Log::info('✅ Edit Status: Jatah cuti dikembalikan karena diubah ke ditolak');
        }
        
        // Cuti dari input absensi (C1/C2): catat hasil ACC ke absensi
        app(\App\Services\CutiAbsensi::class)->sinkron($pemakaianCuti->fresh());

        \DB::commit();
        
        // ✅ Kirim email notifikasi ke pegawai yang bersangkutan & penerima tugas jika status berubah
        if ($validated['status_final'] === 'disetujui' && $statusSebelumnya !== 'disetujui') {
            $this->queueStatusCutiNotification($pemakaianCuti);
            $this->queuePenerimaTugasNotification($pemakaianCuti);
        } elseif ($validated['status_final'] === 'ditolak' && $statusSebelumnya !== 'ditolak') {
            $this->queueStatusCutiNotification($pemakaianCuti);
        }
        
        $message = $validated['status_final'] === 'disetujui' 
            ? 'Status berhasil diubah menjadi DISETUJUI. Jatah cuti telah dikurangi.' 
            : 'Status berhasil diubah menjadi DITOLAK.';
        
        return redirect()->back()->with('success', $message);
        
    } catch (\Exception $e) {
        \DB::rollBack();
        \Log::error('ERROR edit status cuti', [
            'error' => $e->getMessage(),
            'trace' => $e->getTraceAsString()
        ]);
        return back()->withErrors(['error' => 'Gagal mengubah status: ' . $e->getMessage()]);
    }
}

/**
 * Kirim email pemberitahuan pengajuan cuti baru ke atasan, HRD, dan pimpinan yang ditunjuk
 */
private function queueCutiDiajukanToApprovers(PemakaianCuti $pemakaianCuti): void
{
    try {
        $pemakaianCuti->loadMissing(['user', 'penerimaTugas', 'diketahuiAtasanUser', 'diketahuiHrdUser', 'disetujuiUser']);

        $approverTargets = [
            [
                'user' => $pemakaianCuti->diketahuiAtasanUser,
                'role' => 'Atasan Langsung',
            ],
            [
                'user' => $pemakaianCuti->diketahuiHrdUser,
                'role' => 'HRD',
            ],
            [
                'user' => $pemakaianCuti->disetujuiUser,
                'role' => 'Pimpinan / Direksi',
            ],
        ];

        $sentEmails = [];

        foreach ($approverTargets as $target) {
            $approver = $target['user'];
            $roleText = $target['role'];

            if ($approver && !empty($approver->email) && !in_array($approver->email, $sentEmails, true)) {
                if (!empty($approver->tanggal_keluar) || $approver->active == 0) {
                    continue;
                }

                Mail::to($approver->email)->queue(
                    (new CutiDiajukan($pemakaianCuti, $approver->name, $roleText))->onConnection('database')
                );

                $sentEmails[] = $approver->email;
            }
        }
    } catch (\Throwable $e) {
        Log::error('Gagal mengantrekan email pengajuan cuti ke approver: ' . $e->getMessage(), [
            'pemakaian_cuti_id' => $pemakaianCuti->id,
        ]);
    }
}

/**
 * Kirim email pemberitahuan status cuti (Disetujui / Ditolak) ke pegawai pemohon secara async via Queue
 */
private function queueStatusCutiNotification(PemakaianCuti $pemakaianCuti): void
{
    // Cuti otomatis dari absensi (C1/C2) tidak mengirim email
    if ($pemakaianCuti->sumber === \App\Services\CutiAbsensi::SUMBER) {
        return;
    }

    try {
        $pemakaianCuti->loadMissing('user');
        $user = $pemakaianCuti->user;

        if (!empty($user?->email)) {
            Mail::to($user->email)->queue(
                (new StatusCutiDiupdate($pemakaianCuti))->onConnection('database')
            );
        }
    } catch (\Throwable $e) {
        Log::error('Gagal mengantrekan email status cuti ke pemohon: ' . $e->getMessage(), [
            'pemakaian_cuti_id' => $pemakaianCuti->id,
        ]);
    }
}

/**
 * Kirim email pemberitahuan pelimpahan tugas ke penerima tugas secara async via Queue saat cuti disetujui
 */
private function queuePenerimaTugasNotification(PemakaianCuti $pemakaianCuti): void
{
    // Cuti otomatis dari absensi (C1/C2) tidak mengirim email
    if ($pemakaianCuti->sumber === \App\Services\CutiAbsensi::SUMBER) {
        return;
    }

    try {
        $pemakaianCuti->loadMissing(['user', 'penerimaTugas']);
        $penerima = $pemakaianCuti->penerimaTugas;

        if (!empty($penerima?->email)) {
            Mail::to($penerima->email)->queue(
                (new CutiDisetujuiPenerimaTugas($pemakaianCuti))->onConnection('database')
            );
        }
    } catch (\Throwable $e) {
        Log::error('Gagal mengantrekan email pelimpahan tugas cuti: ' . $e->getMessage(), [
            'pemakaian_cuti_id' => $pemakaianCuti->id,
        ]);
    }
}


/** Dokumen cuti hanya untuk pemohon, penyetuju, penerima tugas, head divisinya, dan HRD. */
private function pastikanBolehLihatCuti($id): void
{
    $cuti = PemakaianCuti::findOrFail($id);
    $user = auth()->user();

    $terlibat = collect([$cuti->uid, $cuti->diketahui_atasan, $cuti->diketahui_hrd, $cuti->disetujui, $cuti->id_penerima_tugas])
        ->filter()
        ->contains(fn ($uid) => (int) $uid === (int) $user->id);

    abort_unless($terlibat || $user->canViewRecordsOf(User::find($cuti->uid)), 403, 'Anda tidak berhak membuka dokumen cuti ini.');
}
}