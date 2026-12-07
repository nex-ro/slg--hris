<?php

namespace App\Http\Controllers;

use App\Models\Kehadiran;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Carbon\Carbon;
use App\Exports\AbsensiExport;
use Maatwebsite\Excel\Facades\Excel;
use App\Exports\KateringExport;
use App\Exports\AbsensiMonthlyExport;
use App\Models\Holiday;
use App\Exports\AbsensiCustomExport;
use App\Exports\KehadiranExport;
use App\Exports\RekapKehadiranSheet;
use App\Exports\SummaryKetepatanSheet;
use Barryvdh\DomPDF\Facade\Pdf;
use App\Services\CutiAbsensi;

class AbsensiController extends Controller
{
    /**
     * C1 (cuti 1 hari) / C2 (setengah hari) dari absensi masuk ke riwayat cuti, menunggu ACC HRD.
     * Hanya bereaksi pada perubahan status baru; data lama yang tidak diubah tidak disentuh.
     */
    private function selarasCuti(?string $statusLama, Kehadiran $kehadiran): ?string
    {
        $cuti = app(CutiAbsensi::class);
        $statusBaru = $kehadiran->status;

        if ($statusBaru === $statusLama) {
            return null;
        }
        if ($cuti->berlaku($statusLama)) {
            $cuti->lepas($kehadiran, auth()->user());
        }

        return $cuti->berlaku($statusBaru) ? $cuti->ajukan($kehadiran, auth()->user()) : null;
    }

    public function absensiHead($divisi)
    {
        abort_unless(auth()->user()->canViewDivision($divisi), 403, 'Anda bukan head divisi ini.');

        // Pakai penulisan divisi yang tersimpan (mis. "HRD", bukan "Hrd")
        $key = \App\Models\User::divisionKey($divisi);
        $nama = collect(auth()->user()->dashboardDivisions())
            ->merge(\App\Models\OrgOption::names('divisi'))
            ->first(fn ($d) => \App\Models\User::divisionKey($d) === $key)
            ?? ucwords(str_replace('-', ' ', $divisi));

        // Tampilan sama dengan absensi HRD, khusus satu divisi, hanya lihat dan cetak
        return Inertia::render('Hrd/Absensi', ['divisi' => $nama]);
    }
    

    public function absensiUser()
    {
        return Inertia::render('User/Absensi', []);
    }

    public function absensiPegawaiDetail($id)
    {
        $targetUser = \App\Models\User::findOrFail($id);

        return Inertia::render('Hrd/DetailAbsensiPegawai', [
            'targetUser' => [
                'id' => $targetUser->id,
                'name' => $targetUser->name,
                'email' => $targetUser->email,
                'role' => $targetUser->role,
                'divisi' => $targetUser->divisi,
                'jabatan' => $targetUser->jabatan,
                'tower' => $targetUser->tower,
                'tmk' => $targetUser->tmk,
                'tanggal_keluar' => $targetUser->tanggal_keluar,
                'active' => $targetUser->active,
            ]
        ]);
    }

    public function absensi()
    {
        return Inertia::render('Hrd/Absensi', []);
    }

public function saveAbsensi(Request $request)
{
    try {
        $data = $request->input('data', []);
        $savedCount = 0;
        $updatedCount = 0;
        $errorMessages = []; 
        foreach ($data as $index => $absensi) {
            // Cek apakah UID ada di tabel users
            $userExists = \App\Models\User::where('id', $absensi['uid'])->exists();
            
            if (!$userExists) {
                $errorMessages[] = "UID {$absensi['uid']} tidak ditemukan"; // Simpan pesan string langsung
                continue;
            }
            
            // Cari data kehadiran yang sudah ada
            $kehadiran = Kehadiran::where('tanggal', $absensi['tanggal'])
                                  ->where('uid', $absensi['uid'])
                                  ->first();
            
            // Jika data sudah ada
            if ($kehadiran) {
                $isUpdated = false;
                
                // Jika hanya ada jam pulang dari data baru, update jam pulang saja
                if (!$absensi['jam_kedatangan'] && $absensi['jam_pulang']) {
                    $kehadiran->jam_pulang = $absensi['jam_pulang'];
                    $isUpdated = true;
                }
                // Jika ada jam kedatangan baru dan belum ada di database
                else if ($absensi['jam_kedatangan'] && !$kehadiran->jam_kedatangan) {
                    $jamKedatangan = $absensi['jam_kedatangan'];
                    $waktuKedatangan = \Carbon\Carbon::parse($jamKedatangan);
                    $batasWaktu = \Carbon\Carbon::parse('08:01:00');
                    
                    $kehadiran->jam_kedatangan = $jamKedatangan;
                    $kehadiran->status = $waktuKedatangan->lte($batasWaktu) ? 'On Time' : 'Terlambat';
                    $isUpdated = true;
                }
                // Jika ada jam pulang baru dan belum ada di database
                else if ($absensi['jam_pulang'] && !$kehadiran->jam_pulang) {
                    $kehadiran->jam_pulang = $absensi['jam_pulang'];
                    $isUpdated = true;
                }
                
                if ($isUpdated) {
                    $kehadiran->save();
                    $updatedCount++;
                }
            } 
            // Jika data belum ada, buat baru
            else {
                $status = null; // PERBAIKAN: Default null, bukan 'hadir'
                if ($absensi['jam_kedatangan']) {
                    $jamKedatangan = $absensi['jam_kedatangan'];
                    $waktuKedatangan = \Carbon\Carbon::parse($jamKedatangan);
                    $batasWaktu = \Carbon\Carbon::parse('08:01:00');
                    $status = $waktuKedatangan->lte($batasWaktu) ? 'On Time' : 'Terlambat';
                }
                Kehadiran::create([
                    'tanggal' => $absensi['tanggal'],
                    'uid' => $absensi['uid'],
                    'jam_kedatangan' => $absensi['jam_kedatangan'],
                    'jam_pulang' => $absensi['jam_pulang'],
                    'status' => $status, 
                    'tower' => $absensi['tower'] ?? null
                ]);
                
                $savedCount++;
            }
        }
        if (count($errorMessages) > 0 && $savedCount === 0 && $updatedCount === 0) {
            return back()->withErrors([
                'error' => 'Semua data gagal disimpan: ' . implode(', ', $errorMessages)
            ]);
        } elseif (count($errorMessages) > 0) {
            return back()->with([
                'warning' => "Berhasil menyimpan {$savedCount} data baru dan update {$updatedCount} data. Gagal: " . implode(', ', $errorMessages)
            ]);
        } else {
            $message = [];
            if ($savedCount > 0) $message[] = "{$savedCount} data baru";
            if ($updatedCount > 0) $message[] = "{$updatedCount} data diupdate";
            
            return back()->with([
                'success' => "Berhasil! " . implode(', ', $message)
            ]);
        }
    } catch (\Exception $e) {
        \Log::error('Error saving absensi: ' . $e->getMessage());
        
        // PERBAIKAN: Return error dengan format yang benar
        return back()->withErrors([
            'error' => 'Gagal menyimpan data: ' . $e->getMessage()
        ]);
    }
}
    public function updateKeterangan(Request $request)
    {
        try {
            $request->validate([
                'id' => 'required|exists:kehadiran,id',
                'keterangan' => 'required|string|max:500'
            ]);

            $kehadiran = Kehadiran::findOrFail($request->id);
            
            // Pastikan status adalah Terlambat
            if ($kehadiran->status !== 'Terlambat') {
                return response()->json([
                    'success' => false,
                    'message' => 'Keterangan hanya bisa ditambahkan untuk status Terlambat'
                ], 400);
            }

            $kehadiran->keterangan = $request->keterangan;
            $kehadiran->save();

            return response()->json([
                'success' => true,
                'message' => 'Keterangan berhasil disimpan',
                'data' => $kehadiran
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Terjadi kesalahan: ' . $e->getMessage()
            ], 500);
        }
    }


public function storeInputTidak(Request $request)
{
    $validated = $request->validate([
        'tanggal' => 'required|date',
        'tanggalSelesai' => 'nullable|date|after_or_equal:tanggal',
        'status' => 'required|string|in:P1,P2,P3,C1,C2,DL,WFH,FP-TR,LK,Marein,Sakit',
        'users' => 'required|array|min:1',
        'users.*' => 'exists:users,id'
    ]);

    try {
        // Tentukan tanggal mulai dan akhir
        $startDate = \Carbon\Carbon::parse($validated['tanggal']);
        $endDate = $validated['tanggalSelesai'] 
            ? \Carbon\Carbon::parse($validated['tanggalSelesai']) 
            : $startDate;

        $created = 0;
        $skipped = 0;
        $skippedDetails = [];

        for ($date = $startDate->copy(); $date->lte($endDate); $date->addDay()) {
            foreach ($validated['users'] as $userId) {
                // Cek apakah data sudah ada
                $exists = Kehadiran::where('tanggal', $date->format('Y-m-d'))
                    ->where('uid', $userId)
                    ->exists();

                if ($exists) {
                    // Skip jika data sudah ada
                    $skipped++;
                    
                    // Ambil nama user untuk detail
                    $user = \App\Models\User::find($userId);
                    $skippedDetails[] = [
                        'nama' => $user->name ?? 'Unknown',
                        'tanggal' => $date->format('d-m-Y')
                    ];
                } else {
                    // C1/C2 harus lolos cek jatah dahulu; bila tidak, baris ini dilewati
                    if ($pesanCuti = app(CutiAbsensi::class)->cek((int) $userId, $date->format('Y-m-d'), $validated['status'])) {
                        $skipped++;
                        $skippedDetails[] = [
                            'nama' => \App\Models\User::find($userId)->name ?? 'Unknown',
                            'tanggal' => $date->format('d-m-Y') . ' (' . $pesanCuti . ')'
                        ];
                        continue;
                    }

                    // Buat data baru jika belum ada
                    $baru = Kehadiran::create([
                        'tanggal' => $date->format('Y-m-d'),
                        'uid' => $userId,
                        'status' => $validated['status'],
                        'jam_kedatangan' => '00:00:00',
                        'jam_pulang' => '00:00:00',
                    ]);
                    // C1/C2 otomatis masuk riwayat cuti, menunggu ACC HRD
                    app(CutiAbsensi::class)->ajukan($baru, auth()->user());
                    $created++;
                }
            }
        }

        // Buat pesan response
        $message = '';
        
        if ($created > 0 && $skipped === 0) {
            // Semua data berhasil dibuat
            $message = "Berhasil menyimpan {$created} data kehadiran dari " 
                . $startDate->format('d-m-Y') . ' hingga ' 
                . $endDate->format('d-m-Y');
        } elseif ($created === 0 && $skipped > 0) {
            // Semua data di-skip
            $message = "Tidak ada data baru yang disimpan. {$skipped} data sudah ada sebelumnya.";
        } else {
            // Ada data yang dibuat dan ada yang di-skip
            $message = "Berhasil menyimpan {$created} data baru. {$skipped} data di-skip karena sudah ada.";
        }

        // Jika ada data yang di-skip dan jumlahnya tidak terlalu banyak, tampilkan detail
        if ($skipped > 0 && $skipped <= 10) {
            $detailMessage = "\n\nData yang di-skip:\n";
            foreach ($skippedDetails as $detail) {
                $detailMessage .= "- {$detail['nama']} pada {$detail['tanggal']}\n";
            }
            $message .= $detailMessage;
        }

        return redirect()->back()->with('success', $message);

    } catch (\Exception $e) {
        \Log::error('Error in storeInputTidak: ' . $e->getMessage());
        return redirect()->back()->with('error', 'Gagal menyimpan data: ' . $e->getMessage());
    }
}


    public function printAbsensi(Request $request)
{
    try {
        $data = $request->all();
        $tanggal = $data['tanggal'] ?? null;
        $tower = $data['tower'] ?? null;
        $kehadiran = $data['kehadiran'] ?? [];        
        $dataAbsensi = [];
        foreach ($kehadiran as $item) {
            // Ambil data user dari nested object
            $user = $item['user'] ?? null;
            
            if ($user) {
                $dataAbsensi[] = [
                    'tanggal' => $item['tanggal'] ?? $tanggal,
                    'tower' => $item['tower'] ?? $tower,
                    'tmk' => $user['tmk'] ?? '-',
                    'nama' => $user['name'] ?? '-',
                    'divisi' => $user['divisi'] ?? '-',
                    'jabatan' => $user['jabatan'] ?? '-',
                    'status' => $item['status'] ?? 'N/A',
                    'jam_kedatangan' => $item['jam_kedatangan'] ?? '-',
                    'jam_pulang' => $item['jam_pulang'] ?? '-',
                    'keterangan' => $item['keterangan'] ?? '-',
                ];
            }
        }
        
        // Pastikan ada data sebelum export
        if (empty($dataAbsensi)) {
            return response()->json([
                'success' => false,
                'message' => 'Tidak ada data untuk diekspor'
            ], 400);
        }
        
        // Generate file Excel
        $fileName = 'Absensi_' . $tower . '_' . $tanggal . '.xlsx';

        return Excel::download(
            new AbsensiExport($dataAbsensi, $tanggal, $tower), 
            $fileName
        );
    } catch (\Exception $e) {
        return response()->json([
            'success' => false,
            'message' => $e->getMessage()
        ], 500);
    }
}
public function printAbsensiPDF(Request $request)
{
    try {
        $data = $request->all();
        $tanggal = $data['tanggal'] ?? null;
        $tower = $data['tower'] ?? null;
        $kehadiran = $data['kehadiran'] ?? [];
        
        // Validasi data
        if (empty($kehadiran) || empty($tanggal) || empty($tower)) {
            return response()->json([
                'error' => 'Data tidak lengkap'
            ], 400);
        }
        
        $dataAbsensi = [];
        foreach ($kehadiran as $item) {
            // Ambil data user dari nested object
            $user = $item['user'] ?? null;
            
            if ($user) {
                $dataAbsensi[] = [
                    'tanggal' => $item['tanggal'] ?? $tanggal,
                    'hari' => $this->getNamaHari($item['tanggal'] ?? $tanggal),
                    'tower' => $item['tower'] ?? $tower,
                    'tmk' => $user['tmk'] ?? '-',
                    'nama' => $user['name'] ?? '-',
                    'divisi' => $user['divisi'] ?? '-',
                    'jabatan' => $user['jabatan'] ?? '-',
                    'status' => $item['status'] ?? 'N/A',
                    'jam_kedatangan' => $item['jam_kedatangan'] ?? '-',
                    'jam_pulang' => $item['jam_pulang'] ?? '-',
                    'keterangan' => $item['keterangan'] ?? '-',
                ];
            }
        }
        
        // Pastikan ada data sebelum export
        if (empty($dataAbsensi)) {
            return response()->json([
                'success' => false,
                'message' => 'Tidak ada data untuk diekspor'
            ], 400);
        }
        
        // Format tanggal untuk display
        $tanggalFormatted = $this->formatTanggalIndonesia($tanggal);
        
        // Data untuk view
        $pdfData = [
            'tanggal' => $tanggalFormatted,
            'tower' => $tower,
            'dataAbsensi' => $dataAbsensi,
            'totalData' => count($dataAbsensi)
        ];
        
        // Load view untuk PDF
        $pdf = \PDF::loadView('pdf.absensi-report', $pdfData);
        
        // Set paper size dan orientation
        $pdf->setPaper('A4', 'portrait'); // Landscape karena banyak kolom
        
        // Set options PDF
        $pdf->setOptions([
            'isHtml5ParserEnabled' => true,
            'isRemoteEnabled' => true,
            'defaultFont' => 'sans-serif'
        ]);
        
        // Generate nama file
        $fileName = "Absensi_" . $tower . "_" . date('Y-m-d', strtotime($tanggal)) . ".pdf";
        
        // Download PDF
        return $pdf->download($fileName);
        
    } catch (\Exception $e) {
        \Log::error('Error generating absensi PDF report: ' . $e->getMessage());
        \Log::error('Stack trace: ' . $e->getTraceAsString());
        
        return response()->json([
            'error' => 'Gagal membuat laporan absensi PDF',
            'message' => $e->getMessage()
        ], 500);
    }
}

// Helper function untuk format tanggal Indonesia
private function formatTanggalIndonesia($tanggal)
{
    $bulanIndo = [
        1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
        5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
        9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember'
    ];
    
    $tanggalObj = \DateTime::createFromFormat('Y-m-d', $tanggal);
    if (!$tanggalObj) {
        $tanggalObj = new \DateTime($tanggal);
    }

    $hari = $tanggalObj->format('d');
    $bulan = $bulanIndo[(int)$tanggalObj->format('m')];
    $tahun = $tanggalObj->format('Y');
    
    return $hari . ' ' . $bulan . ' ' . $tahun;
}

// Helper function untuk mendapatkan nama hari dalam Bahasa Indonesia
private function getNamaHari($tanggal)
{
    $hariIndo = [
        'Sunday' => 'Minggu',
        'Monday' => 'Senin',
        'Tuesday' => 'Selasa',
        'Wednesday' => 'Rabu',
        'Thursday' => 'Kamis',
        'Friday' => 'Jumat',
        'Saturday' => 'Sabtu'
    ];
    
    $tanggalObj = \DateTime::createFromFormat('Y-m-d', $tanggal);
    if (!$tanggalObj) {
        $tanggalObj = new \DateTime($tanggal);
    }
    
    $hariEnglish = $tanggalObj->format('l');
    
    return $hariIndo[$hariEnglish] ?? $hariEnglish;
}
public function printKatering(Request $request)
{
    $tanggal = $request->tanggal;
    $tower = $request->tower;
    $kehadiran = $request->kehadiran;
    $tidakMakan = $request->yang_makan ?? []; 
    if (empty($kehadiran) || empty($tower) || empty($tanggal)) {
        return response()->json([
            'error' => 'Data tidak lengkap'
        ], 400);
    }

    try {
        // Generate nama file
        $fileName = "Katering_" . date('Y-m-d', strtotime($tanggal)) . ".xlsx";
        
        // Export Excel dengan filter tidak makan
        return Excel::download(
            new KateringExport($kehadiran, $tower, $tanggal, $tidakMakan), // KIRIM tidak_makan
            $fileName
        );
        
    } catch (\Exception $e) {
        \Log::error('Error generating katering report: ' . $e->getMessage());
        
        return response()->json([
            'error' => 'Gagal membuat laporan katering',
            'message' => $e->getMessage()
        ], 500);
    }
}

public function printKateringPDF(Request $request)
{
    $tanggal = $request->tanggal;
    $tower = $request->tower;
    $kehadiran = $request->kehadiran;
    $tidakMakan = $request->yang_makan ?? []; 
    
    // Validasi data
    if (empty($kehadiran) || empty($tanggal)) {
        return response()->json([
            'error' => 'Data tidak lengkap'
        ], 400);
    }

    try {
        // Filter data hadir DAN bukan yang tidak makan
        $hadirCollection = collect($kehadiran)->filter(function($user) use ($tidakMakan) {
            $status = strtolower(trim($user['status'] ?? ''));
            $userId = $user['user']['id'] ?? $user['uid'] ?? null;
            
            // Cek apakah statusnya hadir dan BUKAN termasuk yang tidak makan
            $isHadir = in_array($status, [
                'ontime', 'on time', 'hadir', 'terlambat',
                'late', 'telat', 'fp-tr', 'FP-TR','c2','p2'
            ]);
            
            $isTidakMakan = in_array($userId, $tidakMakan);
            
            return $isHadir && !$isTidakMakan; // HANYA yang hadir DAN tidak masuk list tidak makan
        });

        // Group semua data by tower
        $allGrouped = collect($kehadiran)->groupBy('tower')->map(function($group) {
            return $group->sortBy('nama');
        })->sortKeys();
        
        $hadirGrouped = $hadirCollection->groupBy('tower')->map(function($group) {
            return $group->sortBy('nama');
        })->sortKeys();

        // Ambil data untuk Eiffel dan Liberty
        $eifelHadir = $hadirGrouped->get('Eiffel', collect());
        $libertyHadir = $hadirGrouped->get('Liberty', collect());
        
        $eifelAll = $allGrouped->get('Eiffel', collect());
        $libertyAll = $allGrouped->get('Liberty', collect());

        // Fungsi helper untuk filter status
        $getByStatus = function($collection, $statuses) {
            return $collection->filter(function($user) use ($statuses) {
                $status = strtolower(trim($user['status'] ?? ''));
                $statusesLower = array_map('strtolower', $statuses);
                return in_array($status, $statusesLower);
            });
        };

        // Data Eiffel
        $eifelSakit = $getByStatus($eifelAll, ['sakit']);
        $eifelCuti = $getByStatus($eifelAll, ['c1', 'c3', 'cuti']);
        $eifelWFH = $getByStatus($eifelAll, ['wfh']);
        $eifelDinasLuar = $getByStatus($eifelAll, ['dinas_luar', 'dinas luar','dl']);
        $eifelKeluar = $getByStatus($eifelAll, ['p1','p3', 'keluar_kantor', 'keluar kantor']);

        // TAMBAHAN: Data Tidak Makan Eiffel
        $eifelTidakMakan = $eifelAll->filter(function($user) use ($tidakMakan) {
            $userId = $user['user']['id'] ?? null;
            return $userId && in_array($userId, $tidakMakan);
        });
        $eifelSite = $eifelAll->filter(function($user) {
            $role = strtolower(trim($user['user']['role'] ?? ''));
            return $role === 'site';
        });
        // Data Liberty
        $libertySakit = $getByStatus($libertyAll, ['sakit']);
        $libertyCuti = $getByStatus($libertyAll, ['c1','cuti']);
        $libertyWFH = $getByStatus($libertyAll, ['wfh']);
        $libertyDinasLuar = $getByStatus($libertyAll, ['dinas_luar', 'dinas luar','dl']);
        $libertyKeluar = $getByStatus($libertyAll, ['p1', 'keluar_kantor', 'keluar kantor']);

        // TAMBAHAN: Data Tidak Makan Liberty
        $libertyTidakMakan = $libertyAll->filter(function($user) use ($tidakMakan) {
            $userId = $user['user']['id'] ?? null;
            return $userId && in_array($userId, $tidakMakan);
        });
        
        $libertySite = $libertyAll->filter(function($user) {
            $role = strtolower(trim($user['user']['role'] ?? ''));
            return $role === 'site';
        });

        // Hitung total
        $eifelTotal = $eifelAll->count() - $eifelSite->count();
        $libertyTotal = $libertyAll->count() - $libertySite->count();
        
        $wfhCount = $eifelWFH->count();
        $wfhCountL = $libertyWFH->count();

        $sakitCount = $eifelSakit->count();
        $cutiCount = $eifelCuti->count();
        $dinasCount = $eifelDinasLuar->count();
        $keluarCount = $eifelKeluar->count();
        
        // TAMBAHAN: Hitung yang tidak makan per tower
        $tidakMakanEifel = collect($tidakMakan)->filter(function($userId) use ($eifelAll) {
            return $eifelAll->contains(function($user) use ($userId) {
                return ($user['user']['id'] ?? $user['uid'] ?? null) == $userId;
            });
        })->count();
        
        $tidakMakanCountEiffel = $eifelTidakMakan->count();
        $eifelHadirTotal = $eifelTotal - ($sakitCount + $cutiCount + $dinasCount + $keluarCount + $wfhCount + $tidakMakanCountEiffel);

        $sakitCountL = $libertySakit->count();
        $cutiCountL = $libertyCuti->count();
        $dinasCountL = $libertyDinasLuar->count();
        $keluarCountL = $libertyKeluar->count();
        
        // TAMBAHAN: Hitung yang tidak makan per tower
        $tidakMakanLiberty = collect($tidakMakan)->filter(function($userId) use ($libertyAll) {
            return $libertyAll->contains(function($user) use ($userId) {
                return ($user['user']['id'] ?? $user['uid'] ?? null) == $userId;
            });
        })->count();
        
        $tidakMakanCountLiberty = $libertyTidakMakan->count();
        $libertyHadirTotal = $libertyTotal - ($sakitCountL + $cutiCountL + $dinasCountL + $keluarCountL + $wfhCountL + $tidakMakanCountLiberty);

        // Hitung akumulasi
        $totalLantai19 = $eifelHadirTotal;
        $totalLantai1 = $libertyHadirTotal;
        $totalMarein = 0;
        $totalAkumulasi = $totalLantai19 + $totalLantai1 + $totalMarein;

        // Format tanggal
        $bulanIndo = [
            1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
            5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
            9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember'
        ];
        
        $tanggalObj = \DateTime::createFromFormat('Y-m-d', $tanggal);
        if (!$tanggalObj) {
            $tanggalObj = new \DateTime($tanggal);
        }
        
        $hari = $tanggalObj->format('d');
        $bulan = $bulanIndo[(int)$tanggalObj->format('m')];
        $tahun = $tanggalObj->format('Y');
        $tanggalFormatted = $hari . ' ' . $bulan . ' ' . $tahun;

        $data = [
            'tanggal' => $tanggalFormatted,
            'eifelHadir' => $eifelHadir,
            'libertyHadir' => $libertyHadir,
            'eifelTotal' => $eifelTotal,
            'libertyTotal' => $libertyTotal,
            'eifelSakit' => $eifelSakit,
            'eifelCuti' => $eifelCuti,
            'eifelDinasLuar' => $eifelDinasLuar,
            'eifelKeluar' => $eifelKeluar,
            'eifelTidakMakan' => $eifelTidakMakan, 
            'eifelSite' => $eifelSite,
            'libertySakit' => $libertySakit,
            'libertyCuti' => $libertyCuti,
            'libertyDinasLuar' => $libertyDinasLuar,
            'libertyKeluar' => $libertyKeluar,
            'libertyTidakMakan' => $libertyTidakMakan,
            'libertySite' => $libertySite, 
            'eifelHadirTotal' => $eifelHadirTotal,
            'libertyHadirTotal' => $libertyHadirTotal,
            'totalLantai19' => $totalLantai19,
            'totalLantai1' => $totalLantai1,
            'totalMarein' => $totalMarein,
            'totalAkumulasi' => $totalAkumulasi,
            'sakitCount' => $sakitCount,
            'cutiCount' => $cutiCount,
            'dinasCount' => $dinasCount,
            'keluarCount' => $keluarCount,
            'sakitCountL' => $sakitCountL,
            'cutiCountL' => $cutiCountL,
            'dinasCountL' => $dinasCountL,
            'keluarCountL' => $keluarCountL,
            'eifelWFH' => $eifelWFH,
            'libertyWFH' => $libertyWFH,
            'wfhCount' => $wfhCount,
            'wfhCountL' => $wfhCountL,
        ];

        // Load view untuk PDF
        $pdf = \PDF::loadView('pdf.katering-report', $data);
        
        // Set paper size dan orientation
        $pdf->setPaper('A4', 'portrait');
        
        // Set options PDF
        $pdf->setOptions([
            'isHtml5ParserEnabled' => true,
            'isRemoteEnabled' => true,
            'defaultFont' => 'sans-serif'
        ]);
        
        // Generate nama file
        $fileName = "Katering_" . date('Y-m-d', strtotime($tanggal)) . ".pdf";
        
        // Download PDF dengan header yang benar
        return $pdf->download($fileName);
        
    } catch (\Exception $e) {
        \Log::error('Error generating katering PDF report: ' . $e->getMessage());
        \Log::error('Stack trace: ' . $e->getTraceAsString());
        
        return response()->json([
            'error' => 'Gagal membuat laporan katering PDF',
            'message' => $e->getMessage()
        ], 500);
    }
}
   public function ManualInput(Request $request)
{
    $validator = Validator::make($request->all(), [
        'tanggal' => 'required|date',
        'user_id' => 'required|exists:users,id',
        'status' => 'required|in:Hadir,Sakit,P1,P2,P3,C1,C2,DL,WFH,FP-TR,LK,Marein',
        'jam_kedatangan' => 'nullable|date_format:H:i',
        'jam_pulang' => 'nullable|date_format:H:i',
    ]);

    if ($validator->fails()) {
        return response()->json([
            'success' => false,
            'message' => 'Validasi gagal',
            'errors' => $validator->errors()
        ], 422);
    }

    // Validasi khusus: jika status Hadir, jam_kedatangan wajib
    if ($request->status === 'Hadir' && empty($request->jam_kedatangan)) {
        return response()->json([
            'success' => false,
            'message' => 'Jam kedatangan wajib diisi untuk status Hadir'
        ], 422);
    }

    // Get user info
    $user = User::find($request->user_id);
    
    if (!$user) {
        return response()->json([
            'success' => false,
            'message' => 'User tidak ditemukan'
        ], 404);
    }

    try {
        // Logika untuk menentukan status dan jam
        $finalStatus = $request->status;
        $jamKedatangan = $request->jam_kedatangan;
        $jamPulang = $request->jam_pulang;

        if ($request->status === 'Hadir') {
            // Cek jam kedatangan untuk menentukan On Time atau Terlambat
            $waktuKedatangan = \Carbon\Carbon::createFromFormat('H:i', $request->jam_kedatangan);
            $batasOnTime = \Carbon\Carbon::createFromFormat('H:i', '08:00');
            $batasBawah = \Carbon\Carbon::createFromFormat('H:i', '04:00');
            
            // Jika jam kedatangan antara 04:00 - 08:00
            if ($waktuKedatangan->between($batasBawah, $batasOnTime)) {
                $finalStatus = 'On Time';
            } else {
                $finalStatus = 'Terlambat';
            }
        } else {
            // Jika status selain Hadir, set jam ke 00:00
            $jamKedatangan = '00:00';
            $jamPulang = '00:00';
        }

        // Cek apakah data sudah ada, jika ya maka update (timpa)
        $kehadiran = Kehadiran::where('tanggal', $request->tanggal)
            ->where('uid', $request->user_id)
            ->first();

        $statusLama = $kehadiran?->status;
        $cutiAbsensi = app(CutiAbsensi::class);
        if ($finalStatus !== $statusLama && $cutiAbsensi->berlaku($finalStatus)
            && ($pesanCuti = $cutiAbsensi->cek((int) $request->user_id, $request->tanggal, $finalStatus))) {
            return response()->json(['success' => false, 'message' => $pesanCuti], 422);
        }

        if ($kehadiran) {
            // Update data yang sudah ada
            $kehadiran->update([
                'status' => $finalStatus,
                'jam_kedatangan' => $jamKedatangan,
                'jam_pulang' => $jamPulang,
            ]);
            
            $message = 'Data kehadiran berhasil diperbarui';
        } else {
            // Create attendance record baru
            $kehadiran = Kehadiran::create([
                'tanggal' => $request->tanggal,
                'uid' => $request->user_id,
                'status' => $finalStatus,
                'jam_kedatangan' => $jamKedatangan,
                'jam_pulang' => $jamPulang,
            ]);
            
            $message = 'Data kehadiran berhasil disimpan';
        }

        if ($pesanCuti = $this->selarasCuti($statusLama, $kehadiran->refresh())) {
            return response()->json(['success' => false, 'message' => $pesanCuti], 422);
        }
        if ($cutiAbsensi->berlaku($kehadiran->status)) {
            $message .= ' - ' . $kehadiran->status . ' masuk riwayat cuti, menunggu ACC HRD';
        }
        $kehadiran->refresh();

        return response()->json([
            'success' => true,
            'message' => $message,
            'data' => [
                'id' => $kehadiran->id,
                'tanggal' => $kehadiran->tanggal,
                'uid' => $kehadiran->uid,
                'user_name' => $user->name,
                'status' => $kehadiran->status,
                'jam_kedatangan' => $kehadiran->jam_kedatangan,
                'jam_pulang' => $kehadiran->jam_pulang,
                'created_at' => $kehadiran->created_at,
                'updated_at' => $kehadiran->updated_at,
            ]
        ], 200);
    } catch (\Exception $e) {
        return response()->json([
            'success' => false,
            'message' => 'Gagal menyimpan data: ' . $e->getMessage()
        ], 500);
    }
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
    public function dokumen()
    {
        return Inertia::render('Hrd/Absen/Dokumen', []);
    }
    public function printAbsensiMonthly(Request $request)
    {
    try {
        $request->validate([
            'bulan' => 'required|integer|min:1|max:12',
            'tahun' => 'required|integer|min:2000|max:2100',
            'tower' => 'required|string|in:Eiffel,Liberty'
        ]);
    
        $bulan = (int) $request->input('bulan');
        $tahun = (int) $request->input('tahun');
        $tower = $request->input('tower');

        // Hitung jumlah hari dalam bulan tersebut
        $jumlahHari = Carbon::create($tahun, $bulan, 1)->daysInMonth;

        // Ambil semua users yang aktif
        $users = User::where('active', true)
            ->bekerjaSejak(Carbon::create($tahun, $bulan, 1)->toDateString())
            ->select('id', 'name', 'email', 'tower', 'divisi', 'jabatan', 'tmk', 'perlu_absensi', 'tanggal_keluar')
            ->where('tower', $tower)
            ->orderBy('tower', 'asc')
            ->orderBy('id', 'asc')
            ->get();
        
        $dataPerTanggal = [];

        for ($hari = 1; $hari <= $jumlahHari; $hari++) {
            $tanggal = Carbon::create($tahun, $bulan, $hari)->format('Y-m-d');
            $carbonDate = Carbon::parse($tanggal);
            
            // Cek apakah hari Sabtu atau Minggu
            $isSaturdayOrSunday = $carbonDate->isSaturday() || $carbonDate->isSunday();

            // Cek apakah libur nasional
            $isNationalHoliday = Holiday::isHoliday($tanggal);

            // Tentukan apakah hari libur
            $isHoliday = $isSaturdayOrSunday || $isNationalHoliday;

            // Ambil kehadiran untuk tanggal ini
            $kehadiranHariIni = Kehadiran::where('tanggal', $tanggal)
                ->get()
                ->keyBy('uid');

            // Format data untuk setiap user di tanggal ini
            $dataAbsensi = [];
            foreach ($users as $user) {
                // Tidak ditampilkan lagi setelah tanggal keluar
                if ($user->sudahKeluarPada($tanggal)) {
                    continue;
                }

                $attendance = $kehadiranHariIni->get($user->id);

                // Tentukan status, jam kedatangan, dan jam pulang
                if ($isHoliday) {
                    $status = 'Libur Kerja';
                    $jamKedatangan = '00:00';
                    $jamPulang = '00:00';
                } elseif ($attendance) {
                    $status = $attendance->status;
                    $jamKedatangan = $attendance->jam_kedatangan 
                        ? Carbon::parse($attendance->jam_kedatangan)->format('H:i') 
                        : '-';
                    $jamPulang = $attendance->jam_pulang 
                        ? Carbon::parse($attendance->jam_pulang)->format('H:i') 
                        : '-';
                } else {
                    $status = 'N/A';
                    $jamKedatangan = '-';
                    $jamPulang = '-';
                }

                // Pegawai yang tidak perlu absensi: hari kerja tanpa catatan dihitung FP-TR
                if (!$isHoliday && empty($attendance?->status) && ($pengganti = $user->statusTanpaAbsensi($tanggal))) {
                    $status = $pengganti;
                }

                $dataAbsensi[] = [
                    'tanggal' => $tanggal,
                    'tower' => $user->tower ?? 'Tanpa Tower',
                    'tmk' => $user->tmk ?? '-',
                    'nama' => $user->name ?? '-',
                    'divisi' => $user->divisi ?? '-',
                    'jabatan' => $user->jabatan ?? '-',
                    'status' => $status,
                    'jam_kedatangan' => $jamKedatangan,
                    'jam_pulang' => $jamPulang,
                    'keterangan' => '-',
                ];
            }

            // Simpan data per tanggal
            $dataPerTanggal[] = [
                'tanggal' => $tanggal,
                'hari' => $carbonDate->locale('id')->dayName,
                'is_holiday' => $isHoliday,
                'data' => $dataAbsensi
            ];
        }

        // Nama bulan dalam bahasa Indonesia
        $namaBulan = [
            1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
            5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
            9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember'
        ];

        // Generate file Excel dengan multiple sheets
        $fileName = 'Absensi_' . $namaBulan[$bulan] . '_' . $tahun . '.xlsx';

        return Excel::download(
            new AbsensiMonthlyExport($dataPerTanggal, $bulan, $tahun), 
            $fileName
        );

    } catch (\Illuminate\Validation\ValidationException $e) {
        return response()->json([
            'error' => 'Validasi gagal',
            'message' => 'Format bulan (1-12) dan tahun (2000-2100) harus valid',
            'details' => $e->errors()
        ], 422);
    
    } catch (\Exception $e) {
        return response()->json([
            'error' => 'Terjadi kesalahan',
            'message' => $e->getMessage()
        ], 500);
    }
    }
        public function printAbsensiMonthlyPDF(Request $request)
    {
        try {
            $request->validate([
                'bulan' => 'required|integer|min:1|max:12',
                'tahun' => 'required|integer|min:2000|max:2100',
                'tower' => 'required|string|in:Eiffel,Liberty'
            ]);
        
            $bulan = (int) $request->input('bulan');
            $tahun = (int) $request->input('tahun');
            $tower = $request->input('tower');

            // Hitung jumlah hari dalam bulan tersebut
            $jumlahHari = Carbon::create($tahun, $bulan, 1)->daysInMonth;

            // Ambil semua users yang aktif
            $users = User::where('active', true)
                ->bekerjaSejak(Carbon::create($tahun, $bulan, 1)->toDateString())
                ->select('id', 'name', 'email', 'tower', 'divisi', 'jabatan', 'tmk', 'perlu_absensi', 'tanggal_keluar')
                ->where('tower', $tower)
                ->orderBy('tower', 'asc')
                ->orderBy('id', 'asc')
                ->get();
            
            $dataPerTanggal = [];

            for ($hari = 1; $hari <= $jumlahHari; $hari++) {
                $tanggal = Carbon::create($tahun, $bulan, $hari)->format('Y-m-d');
                $carbonDate = Carbon::parse($tanggal);
                
                // Cek apakah hari Sabtu atau Minggu
                $isSaturdayOrSunday = $carbonDate->isSaturday() || $carbonDate->isSunday();

                // Cek apakah libur nasional
                $isNationalHoliday = Holiday::isHoliday($tanggal);

                // Tentukan apakah hari libur
                $isHoliday = $isSaturdayOrSunday || $isNationalHoliday;

                // Ambil kehadiran untuk tanggal ini
                $kehadiranHariIni = Kehadiran::where('tanggal', $tanggal)
                    ->get()
                    ->keyBy('uid');

                // Format data untuk setiap user di tanggal ini
                $dataAbsensi = [];
                foreach ($users as $user) {
                    // Tidak ditampilkan lagi setelah tanggal keluar
                    if ($user->sudahKeluarPada($tanggal)) {
                        continue;
                    }

                    $attendance = $kehadiranHariIni->get($user->id);

                    // Tentukan status, jam kedatangan, dan jam pulang
                    if ($isHoliday) {
                        $status = 'Libur Kerja';
                        $jamKedatangan = '00:00';
                        $jamPulang = '00:00';
                    } elseif ($attendance) {
                        $status = $attendance->status;
                        $jamKedatangan = $attendance->jam_kedatangan 
                            ? Carbon::parse($attendance->jam_kedatangan)->format('H:i') 
                            : '-';
                        $jamPulang = $attendance->jam_pulang 
                            ? Carbon::parse($attendance->jam_pulang)->format('H:i') 
                            : '-';
                    } else {
                        $status = 'N/A';
                        $jamKedatangan = '-';
                        $jamPulang = '-';
                    }

                    // Pegawai yang tidak perlu absensi: hari kerja tanpa catatan dihitung FP-TR
                    if (!$isHoliday && empty($attendance?->status) && ($pengganti = $user->statusTanpaAbsensi($tanggal))) {
                        $status = $pengganti;
                    }

                    $dataAbsensi[] = [
                        'tanggal' => $tanggal,
                        'tower' => $user->tower ?? 'Tanpa Tower',
                        'tmk' => $user->tmk ?? '-',
                        'nama' => $user->name ?? '-',
                        'divisi' => $user->divisi ?? '-',
                        'jabatan' => $user->jabatan ?? '-',
                        'status' => $status,
                        'jam_kedatangan' => $jamKedatangan,
                        'jam_pulang' => $jamPulang,
                    ];
                }

                // Simpan data per tanggal
                $dataPerTanggal[] = [
                    'tanggal' => $tanggal,
                    'tanggal_formatted' => $carbonDate->locale('id')->translatedFormat('d F Y'),
                    'hari' => $carbonDate->locale('id')->dayName,
                    'is_holiday' => $isHoliday,
                    'data' => $dataAbsensi
                ];
            }

            // Nama bulan dalam bahasa Indonesia
            $namaBulan = [
                1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
                5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
                9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember'
            ];

            // Data untuk view
            $data = [
                'dataPerTanggal' => $dataPerTanggal,
                'bulan' => $namaBulan[$bulan],
                'tahun' => $tahun,
                'tower' => $tower,
                'generated_at' => Carbon::now()->locale('id')->translatedFormat('d F Y H:i:s')
            ];

            // Generate PDF
            $pdf = Pdf::loadView('pdf.absensi-monthly', $data)
                ->setPaper('a4', 'landscape')
                ->setOptions([
                    'isHtml5ParserEnabled' => true,
                    'isRemoteEnabled' => true,
                    'defaultFont' => 'sans-serif'
                ]);

            $fileName = 'Absensi_' . $namaBulan[$bulan] . '_' . $tahun . '_' . $tower . '.pdf';

            return $pdf->download($fileName);

        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'error' => 'Validasi gagal',
                'message' => 'Format bulan (1-12) dan tahun (2000-2100) harus valid',
                'details' => $e->errors()
            ], 422);
        
        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Terjadi kesalahan',
                'message' => $e->getMessage()
            ], 500);
        }
    }

   public function printRekapAll(Request $request)
    {
        try {
            $request->validate([
                'bulan' => 'required|integer|min:1|max:12',
                'tahun' => 'required|integer|min:2000|max:2100'
            ]);

            $bulan = (int) $request->input('bulan');
            $tahun = (int) $request->input('tahun');

            // Hitung jumlah hari dalam bulan tersebut
            $jumlahHari = Carbon::create($tahun, $bulan, 1)->daysInMonth;

            // Ambil semua users yang aktif
            $users = User::where('active', true)
                ->bekerjaSejak(Carbon::create($tahun, $bulan, 1)->toDateString())
                ->select('id', 'name', 'email', 'tower', 'divisi', 'jabatan', 'tmk', 'perlu_absensi', 'tanggal_keluar')
                ->orderBy('divisi', 'asc')
                ->orderBy('id', 'asc')
                ->get();
            // Array untuk menyimpan data per tanggal
            $dataPerTanggal = [];

            // Loop untuk setiap hari dalam bulan
            for ($hari = 1; $hari <= $jumlahHari; $hari++) {
                $tanggal = Carbon::create($tahun, $bulan, $hari)->format('Y-m-d');
                $carbonDate = Carbon::parse($tanggal);
                
                // Cek apakah hari Sabtu atau Minggu
                $isSaturdayOrSunday = $carbonDate->isSaturday() || $carbonDate->isSunday();

                // Cek apakah libur nasional
                $isNationalHoliday = Holiday::isHoliday($tanggal);

                // Tentukan apakah hari libur
                $isHoliday = $isSaturdayOrSunday || $isNationalHoliday;

                // Ambil kehadiran untuk tanggal ini
                $kehadiranHariIni = Kehadiran::where('tanggal', $tanggal)
                    ->get()
                    ->keyBy('uid');

                // Format data untuk setiap user di tanggal ini
                $formattedData = $users->reject(fn ($user) => $user->sudahKeluarPada($tanggal))->map(function ($user) use ($kehadiranHariIni, $tanggal, $isHoliday) {
                    $attendance = $kehadiranHariIni->get($user->id);

                    // Tentukan status
                    $status = 'N/A';
                    if ($isHoliday) {
                        $status = 'LK';
                    } elseif ($attendance) {
                        $status = $attendance->status;
                    }

                    // Pegawai yang tidak perlu absensi: hari kerja tanpa catatan dihitung FP-TR
                    if (!$isHoliday && empty($attendance?->status) && ($pengganti = $user->statusTanpaAbsensi($tanggal))) {
                        $status = $pengganti;
                    }

                    return [
                        'id' => $attendance->id ?? null,
                        'tanggal' => $tanggal,
                        'tower' => $user->tower ?? 'Tanpa Tower',
                        'status' => $status,
                        'jam_kedatangan' => $attendance && $attendance->jam_kedatangan 
                            ? Carbon::parse($attendance->jam_kedatangan)->format('H:i') 
                            : null,
                        'jam_pulang' => $attendance && $attendance->jam_pulang 
                            ? Carbon::parse($attendance->jam_pulang)->format('H:i') 
                            : null,
                        'user' => [
                            'id' => $user->id,
                            'name' => $user->name,
                            'divisi' => $user->divisi,
                            'jabatan' => $user->jabatan,
                            'tmk' => $user->tmk,
                            'tower' => $user->tower ?? 'Tanpa Tower',
                        ]
                    ];
                });

                $dataPerTanggal[] = [
                    'tanggal' => $tanggal,
                    'hari' => $carbonDate->locale('id')->dayName,
                    'is_holiday' => $isHoliday,
                    'total_users' => $formattedData->count(),
                    'total_hadir' => $kehadiranHariIni->count(),
                    'data' => $formattedData->values()->all()
                ];
            }

            // Generate Excel
            $namaBulan = Carbon::create($tahun, $bulan, 1)->locale('id')->monthName;
            $filename = "Monitoring_Kehadiran_{$namaBulan}_{$tahun}.xlsx";

            return Excel::download(new KehadiranExport($dataPerTanggal, $users, $bulan, $tahun, $jumlahHari), $filename);

        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'error' => 'Validasi gagal',
                'message' => 'Format bulan (1-12) dan tahun (2000-2100) harus valid',
                'details' => $e->errors()
            ], 422);
        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Terjadi kesalahan',
                'message' => $e->getMessage()
            ], 500);
        }
}


public function updateStatus(Request $request)
{
    try {
        $validated = $request->validate([
            'id' => 'nullable|integer',
            'status' => 'required|string',
            'jam_kedatangan' => 'nullable|string',
            'jam_pulang' => 'nullable|string',
            'tanggal' => 'required_if:id,null|date',
            'uid' => 'required_if:id,null|integer|exists:users,id',
        ]);

        // Jika ID ada, update data yang sudah ada
        if (!empty($validated['id'])) {
            $kehadiran = Kehadiran::find($validated['id']);
            
            if (!$kehadiran) {
                return response()->json([
                    'success' => false,
                    'message' => 'Data kehadiran tidak ditemukan'
                ], 404);
            }

            $statusLama = $kehadiran->status;
            if ($validated['status'] !== $statusLama && ($pesanCuti = app(CutiAbsensi::class)->cek((int) $kehadiran->uid, Carbon::parse($kehadiran->tanggal)->toDateString(), $validated['status']))) {
                return response()->json(['success' => false, 'message' => $pesanCuti], 422);
            }

            $kehadiran->update([
                'status' => $validated['status'],
                'jam_kedatangan' => $validated['jam_kedatangan'] ?? '00:00',
                'jam_pulang' => $validated['jam_pulang'] ?? '00:00',
            ]);

            if ($pesanCuti = $this->selarasCuti($statusLama, $kehadiran->refresh())) {
                return response()->json(['success' => false, 'message' => $pesanCuti], 422);
            }

            return response()->json([
                'success' => true,
                'message' => 'Status berhasil diupdate',
                'data' => $kehadiran->fresh()->load('user')
            ]);
        } 
        // Jika ID null, buat data baru
        else {
            // Cek apakah sudah ada data untuk user dan tanggal yang sama
            $existingKehadiran = Kehadiran::where('uid', $validated['uid'])
                ->where('tanggal', $validated['tanggal'])
                ->first();

            $cutiAbsensi = app(CutiAbsensi::class);
            $statusLamaAda = $existingKehadiran?->status;
            if ($validated['status'] !== $statusLamaAda && ($pesanCuti = $cutiAbsensi->cek((int) $validated['uid'], Carbon::parse($validated['tanggal'])->toDateString(), $validated['status']))) {
                return response()->json(['success' => false, 'message' => $pesanCuti], 422);
            }

            if ($existingKehadiran) {
                // Jika sudah ada, update saja
                $existingKehadiran->update([
                    'status' => $validated['status'],
                    'jam_kedatangan' => $validated['jam_kedatangan'] ?? '00:00',
                    'jam_pulang' => $validated['jam_pulang'] ?? '00:00',
                ]);

                if ($pesanCuti = $this->selarasCuti($statusLamaAda, $existingKehadiran->refresh())) {
                    return response()->json(['success' => false, 'message' => $pesanCuti], 422);
                }

                return response()->json([
                    'success' => true,
                    'message' => 'Status berhasil diupdate (data sudah ada)',
                    'data' => $existingKehadiran->fresh()->load('user')
                ]);
            }

            // Buat data baru
            $kehadiran = Kehadiran::create([
                'tanggal' => $validated['tanggal'],
                'uid' => $validated['uid'],
                'status' => $validated['status'],
                'jam_kedatangan' => $validated['jam_kedatangan'] ?? '00:00',
                'jam_pulang' => $validated['jam_pulang'] ?? '00:00',
            ]);

            if ($pesanCuti = $this->selarasCuti(null, $kehadiran->refresh())) {
                return response()->json(['success' => false, 'message' => $pesanCuti], 422);
            }

            return response()->json([
                'success' => true,
                'message' => 'Data kehadiran berhasil dibuat',
                'data' => $kehadiran->fresh()->load('user')
            ], 201);
        }
        
    } catch (\Illuminate\Validation\ValidationException $e) {
        return response()->json([
            'success' => false,
            'message' => 'Validation error',
            'errors' => $e->errors()
        ], 422);
    } catch (\Exception $e) {
        return response()->json([
            'success' => false,
            'message' => 'Error: ' . $e->getMessage()
        ], 500);
    }
}
public function printAbsensiCustom(Request $request)
{
    try {
        $request->validate([
            'tanggal_mulai' => 'required|date',
            'tanggal_akhir' => 'required|date|after_or_equal:tanggal_mulai',
            'tower' => 'required|string|in:Eiffel,Liberty'
        ]);
    
        $tanggalMulai = Carbon::parse($request->input('tanggal_mulai'));
        $tanggalAkhir = Carbon::parse($request->input('tanggal_akhir'));
        $tower = $request->input('tower');

        // Hitung jumlah hari
        $jumlahHari = $tanggalMulai->diffInDays($tanggalAkhir) + 1;

        // Ambil semua users yang aktif
        $users = User::where('active', true)
            ->bekerjaSejak($tanggalMulai->toDateString())
            ->select('id', 'name', 'email', 'tower', 'divisi', 'jabatan', 'tmk', 'perlu_absensi', 'tanggal_keluar')
            ->where('tower', $tower)
            ->orderBy('tower', 'asc')
            ->orderBy('name', 'asc')
            ->get();

        // Array untuk menyimpan data per tanggal
        $dataPerTanggal = [];

        // Loop untuk setiap hari dalam rentang tanggal
        $currentDate = $tanggalMulai->copy();
        while ($currentDate->lte($tanggalAkhir)) {
            $tanggal = $currentDate->format('Y-m-d');
            
            // Cek apakah hari Sabtu atau Minggu
            $isSaturdayOrSunday = $currentDate->isSaturday() || $currentDate->isSunday();

            // Cek apakah libur nasional
            $isNationalHoliday = Holiday::isHoliday($tanggal);

            // Tentukan apakah hari libur
            $isHoliday = $isSaturdayOrSunday || $isNationalHoliday;

            // Ambil kehadiran untuk tanggal ini
            $kehadiranHariIni = Kehadiran::where('tanggal', $tanggal)
                ->get()
                ->keyBy('uid');

            // Format data untuk setiap user di tanggal ini
            $dataAbsensi = [];
            foreach ($users as $user) {
                // Tidak ditampilkan lagi setelah tanggal keluar
                if ($user->sudahKeluarPada($tanggal)) {
                    continue;
                }

                $attendance = $kehadiranHariIni->get($user->id);

                // Tentukan status, jam kedatangan, dan jam pulang
                if ($isHoliday) {
                    $status = 'Libur Kerja';
                    $jamKedatangan = '00:00';
                    $jamPulang = '00:00';
                } elseif ($attendance) {
                    $status = $attendance->status;
                    $jamKedatangan = $attendance->jam_kedatangan 
                        ? Carbon::parse($attendance->jam_kedatangan)->format('H:i') 
                        : '-';
                    $jamPulang = $attendance->jam_pulang 
                        ? Carbon::parse($attendance->jam_pulang)->format('H:i') 
                        : '-';
                } else {
                    $status = 'N/A';
                    $jamKedatangan = '-';
                    $jamPulang = '-';
                }

                // Pegawai yang tidak perlu absensi: hari kerja tanpa catatan dihitung FP-TR
                if (!$isHoliday && empty($attendance?->status) && ($pengganti = $user->statusTanpaAbsensi($tanggal))) {
                    $status = $pengganti;
                }

                $dataAbsensi[] = [
                    'tanggal' => $tanggal,
                    'tower' => $user->tower ?? 'Tanpa Tower',
                    'tmk' => $user->tmk ?? '-',
                    'nama' => $user->name ?? '-',
                    'divisi' => $user->divisi ?? '-',
                    'jabatan' => $user->jabatan ?? '-',
                    'status' => $status,
                    'jam_kedatangan' => $jamKedatangan,
                    'jam_pulang' => $jamPulang,
                    'keterangan' => '-',
                ];
            }

            // Simpan data per tanggal
            $dataPerTanggal[] = [
                'tanggal' => $tanggal,
                'hari' => $currentDate->locale('id')->dayName,
                'is_holiday' => $isHoliday,
                'data' => $dataAbsensi
            ];

            // Pindah ke hari berikutnya
            $currentDate->addDay();
        }

        // Generate file Excel dengan multiple sheets
        $fileName = 'Absensi_Custom_' . 
                    $tanggalMulai->format('d-m-Y') . '_sd_' . 
                    $tanggalAkhir->format('d-m-Y') . '.xlsx';
        return Excel::download(
            new AbsensiCustomExport($dataPerTanggal, $tanggalMulai, $tanggalAkhir), 
            $fileName
        );

    } catch (\Illuminate\Validation\ValidationException $e) {
        return response()->json([
            'error' => 'Validasi gagal',
            'message' => 'Format tanggal harus valid dan tanggal akhir harus setelah atau sama dengan tanggal mulai',
            'details' => $e->errors()
        ], 422);
    
    } catch (\Exception $e) {
        return response()->json([
            'error' => 'Terjadi kesalahan',
            'message' => $e->getMessage()
        ], 500);
    }
}
}