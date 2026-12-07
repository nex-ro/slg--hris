<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Menandai cuti yang lahir dari input absensi (C1/C2). Data lama dibiarkan null.
        Schema::table('pemakaian_cuti', function (Blueprint $table) {
            if (!Schema::hasColumn('pemakaian_cuti', 'sumber')) {
                $table->string('sumber', 20)->nullable()->after('is_manual');
            }
            if (!Schema::hasColumn('pemakaian_cuti', 'kehadiran_id')) {
                $table->unsignedBigInteger('kehadiran_id')->nullable()->after('sumber')->index();
            }
        });
    }

    public function down(): void
    {
        Schema::table('pemakaian_cuti', function (Blueprint $table) {
            foreach (['kehadiran_id', 'sumber'] as $kolom) {
                if (Schema::hasColumn('pemakaian_cuti', $kolom)) {
                    $table->dropColumn($kolom);
                }
            }
        });
    }
};
