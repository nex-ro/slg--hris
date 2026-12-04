<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Kolom input cuti manual. Pada sebagian database kolom ini sudah ada, jadi dicek dulu.
        if (!Schema::hasColumn('pemakaian_cuti', 'is_manual')) {
            Schema::table('pemakaian_cuti', fn (Blueprint $table) => $table->boolean('is_manual')->default(false));
        }
        if (!Schema::hasColumn('pemakaian_cuti', 'file_path')) {
            Schema::table('pemakaian_cuti', fn (Blueprint $table) => $table->string('file_path')->nullable());
        }

        // Cuti manual lama yang masih "diproses" belum memesan kuota; disamakan dengan pengajuan biasa
        DB::transaction(function () {
            $pending = DB::table('pemakaian_cuti')
                ->where('is_manual', true)
                ->where('status_final', 'diproses')
                ->whereNotNull('jatah_cuti_id')
                ->get(['jatah_cuti_id', 'jumlah_hari']);

            foreach ($pending as $cuti) {
                $jatah = DB::table('jatah_cuti')->where('id', $cuti->jatah_cuti_id)->first();
                if (!$jatah) {
                    continue;
                }
                DB::table('jatah_cuti')->where('id', $jatah->id)->update([
                    'sisa_cuti' => (float) $jatah->sisa_cuti - (float) $cuti->jumlah_hari,
                    'cuti_reserved' => (float) $jatah->cuti_reserved + (float) $cuti->jumlah_hari,
                ]);
            }
        });
    }

    public function down(): void
    {
        // Kolom tidak dihapus karena bisa jadi sudah ada sebelum migrasi ini
    }
};
