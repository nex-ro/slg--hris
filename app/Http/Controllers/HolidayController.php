<?php
namespace App\Http\Controllers;

use App\Models\Holiday;
use App\Services\CutiBersama;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Carbon\Carbon;

class HolidayController extends Controller
{
    public function index(Request $request)
    {
        $year = $request->get('year', date('Y'));
        $month = $request->get('month', date('m'));
        
        // Ambil SEMUA libur dalam tahun ini dan tahun depan (untuk kalender)
        $monthlyHolidays = Holiday::whereBetween('date', [
                now()->startOfYear(), 
                now()->addYear()->endOfYear()
            ])
            ->get()
            ->map(function ($holiday) {
                return [
                    'date' => $holiday->date->format('Y-m-d'),
                    'name' => $holiday->name
                ];
            })
            ->pluck('name', 'date')
            ->toArray();
        
        // Ambil semua libur yang belum lewat (dari hari ini ke depan)
        $allHolidays = Holiday::whereDate('date', '>=', now()->startOfDay())
            ->orderBy('date', 'asc')
            ->get()
            ->map(function ($holiday) {
                return [
                    'id' => $holiday->id,
                    'date' => $holiday->date->format('Y-m-d'),
                    'name' => $holiday->name,
                    'year' => $holiday->year,
                    'jenis_liburan' => $holiday->jenis_liburan
                ];
            });
        
        return Inertia::render('Hrd/Liburan', [
            'year' => (int) $year,
            'month' => (int) $month,
            'holidays' => $monthlyHolidays,
            'allHolidays' => $allHolidays
        ]);
    }
    
    /** Kalender libur untuk semua pegawai: hanya melihat, tanpa tambah/ubah/hapus. */
    public function kalender()
    {
        $holidays = Holiday::whereBetween('date', [now()->subYear()->startOfYear(), now()->addYears(2)->endOfYear()])
            ->orderBy('date')
            ->get()
            ->mapWithKeys(fn ($h) => [$h->date->format('Y-m-d') => ['name' => $h->name, 'jenis' => $h->jenis_liburan]])
            ->all();

        return Inertia::render('User/KalenderLibur', [
            'holidays' => $holidays,
            'tahun' => (int) now()->year,
            'bulan' => (int) now()->month,
        ]);
    }

    public function store(Request $request)
    {
        $request->validate([
            'name' => 'required|string',
            'start_date' => 'required|date',
            'end_date' => 'required|date|after_or_equal:start_date',
            'jenis_liburan' => 'required|in:tanggal_merah,cuti_bersama',
        ]);

        DB::beginTransaction();
        try {
            $currentDate = Carbon::parse($request->start_date);
            $endDate = Carbon::parse($request->end_date);
            $total = ['ini' => 0, 'depan' => 0, 'lewati' => 0];

            while ($currentDate->lte($endDate)) {
                $holiday = Holiday::create([
                    'date' => $currentDate->format('Y-m-d'),
                    'name' => $request->name,
                    'year' => $currentDate->year,
                    'jenis_liburan' => $request->jenis_liburan,
                ]);

                if ($request->jenis_liburan === 'cuti_bersama') {
                    foreach (app(CutiBersama::class)->potong($holiday) as $key => $jumlah) {
                        $total[$key] += $jumlah;
                    }
                }

                $currentDate->addDay();
            }

            DB::commit();

            return back()->with('success', 'Hari libur berhasil ditambahkan!' . $this->ringkasan($request->jenis_liburan, $total));
        } catch (\Exception $e) {
            DB::rollBack();

            return back()->with('error', 'Gagal menambahkan hari libur: ' . $e->getMessage());
        }
    }

    public function update(Request $request, $id)
    {
        $request->validate([
            'name' => 'required|string',
            'jenis_liburan' => 'required|in:tanggal_merah,cuti_bersama',
        ]);

        DB::beginTransaction();
        try {
            $holiday = Holiday::findOrFail($id);
            $berubah = $holiday->jenis_liburan !== $request->jenis_liburan;
            $total = ['ini' => 0, 'depan' => 0, 'lewati' => 0];

            if ($berubah && $holiday->jenis_liburan === 'cuti_bersama') {
                app(CutiBersama::class)->kembalikan($holiday);
            }

            $holiday->update(['name' => $request->name, 'jenis_liburan' => $request->jenis_liburan]);

            // Saldo hanya dihitung ulang jika pilihan potong cuti berubah
            if ($berubah && $request->jenis_liburan === 'cuti_bersama') {
                $total = app(CutiBersama::class)->potong($holiday);
            }

            DB::commit();

            return back()->with('success', 'Hari libur berhasil diperbarui!' . ($berubah ? $this->ringkasan($request->jenis_liburan, $total) : ''));
        } catch (\Exception $e) {
            DB::rollBack();

            return back()->with('error', 'Gagal memperbarui hari libur: ' . $e->getMessage());
        }
    }

    public function destroy($id)
    {
        DB::beginTransaction();
        try {
            $holiday = Holiday::findOrFail($id);

            if ($holiday->jenis_liburan === 'cuti_bersama') {
                app(CutiBersama::class)->kembalikan($holiday);
            }

            $holiday->delete();

            DB::commit();

            return back()->with('success', 'Hari libur berhasil dihapus!');
        } catch (\Exception $e) {
            DB::rollBack();

            return back()->with('error', 'Gagal menghapus hari libur: ' . $e->getMessage());
        }
    }

    private function ringkasan(string $jenis, array $total): string
    {
        if ($jenis !== 'cuti_bersama') {
            return ' Cuti tidak dipotong.';
        }

        return " Dipotong dari cuti tahun ini: {$total['ini']}, tahun depan: {$total['depan']}, dilewati (TMK kosong): {$total['lewati']}.";
    }
}
