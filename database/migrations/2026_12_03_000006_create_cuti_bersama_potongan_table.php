<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Kolom yang dipakai aplikasi tetapi belum tercatat di migrasi
        if (!Schema::hasColumn('holidays', 'jenis_liburan')) {
            Schema::table('holidays', fn (Blueprint $t) => $t->string('jenis_liburan')->default('tanggal_merah'));
        }
        foreach (['cuti_bersama', 'cuti_reserved'] as $column) {
            if (!Schema::hasColumn('jatah_cuti', $column)) {
                Schema::table('jatah_cuti', fn (Blueprint $t) => $t->decimal($column, 5, 2)->default(0));
            }
        }

        // Catatan siapa dipotong dari jatah mana, supaya bisa dikembalikan dengan tepat
        Schema::create('cuti_bersama_potongan', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('holiday_id')->index();
            $table->unsignedBigInteger('uid');
            $table->unsignedBigInteger('jatah_cuti_id');
            $table->unsignedBigInteger('pemakaian_cuti_id')->nullable();
            $table->boolean('tahun_depan')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cuti_bersama_potongan');
    }
};
