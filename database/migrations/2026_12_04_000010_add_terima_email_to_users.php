<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('users', 'terima_email')) {
            Schema::table('users', function (Blueprint $table) {
                $table->boolean('terima_email')->default(true);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('users', 'terima_email')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('terima_email');
            });
        }
    }
};
