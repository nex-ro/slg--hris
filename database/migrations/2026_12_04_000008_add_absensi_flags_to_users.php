<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (!Schema::hasColumn('users', 'default_tidak_makan')) {
                $table->boolean('default_tidak_makan')->default(false);
            }
            if (!Schema::hasColumn('users', 'perlu_absensi')) {
                $table->boolean('perlu_absensi')->default(true);
            }
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['default_tidak_makan', 'perlu_absensi']));
    }
};
