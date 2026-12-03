<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('surat_dinas', function (Blueprint $table) {
            $table->foreignId('pemberi_tugas_id')->nullable()->after('pemberi_tugas')->constrained('users')->nullOnDelete();
            $table->string('status_atasan')->nullable()->after('status');
            $table->text('catatan_atasan')->nullable()->after('status_atasan');
            $table->foreignId('disetujui_atasan_id')->nullable()->after('catatan_atasan')->constrained('users')->nullOnDelete();
            $table->string('disetujui_atasan_nama')->nullable()->after('disetujui_atasan_id');
            $table->string('disetujui_atasan_jabatan')->nullable()->after('disetujui_atasan_nama');
            $table->timestamp('disetujui_atasan_pada')->nullable()->after('disetujui_atasan_jabatan');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('surat_dinas', function (Blueprint $table) {
            $table->dropForeign(['pemberi_tugas_id']);
            $table->dropForeign(['disetujui_atasan_id']);
            $table->dropColumn([
                'pemberi_tugas_id',
                'status_atasan',
                'catatan_atasan',
                'disetujui_atasan_id',
                'disetujui_atasan_nama',
                'disetujui_atasan_jabatan',
                'disetujui_atasan_pada',
            ]);
        });
    }
};
