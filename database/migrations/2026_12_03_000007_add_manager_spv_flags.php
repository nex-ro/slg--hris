<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLES = [
        'users' => ['primary_is_manager', 'primary_is_spv', 'primary_is_head'],
        'user_positions' => ['is_manager', 'is_spv', 'is_head'],
    ];

    public function up(): void
    {
        foreach (self::TABLES as $name => [$manager, $spv, $head]) {
            Schema::table($name, function (Blueprint $table) use ($manager, $spv) {
                $table->boolean($manager)->default(false);
                $table->boolean($spv)->default(false);
            });

            // Isi awal dari nama jabatan yang sudah ada, agar tidak perlu dicentang ulang satu per satu
            foreach (DB::table($name)->get(['id', 'jabatan', $head]) as $row) {
                if ($row->{$head}) {
                    continue;
                }

                $isSpv = preg_match('/\b(spv|supervisor)\b/i', (string) $row->jabatan) === 1;
                $isManager = !$isSpv && preg_match('/\b(manager|manajer)\b/i', (string) $row->jabatan) === 1;

                if ($isSpv || $isManager) {
                    DB::table($name)->where('id', $row->id)->update([$manager => $isManager, $spv => $isSpv]);
                }
            }
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $name => [$manager, $spv]) {
            Schema::table($name, fn (Blueprint $table) => $table->dropColumn([$manager, $spv]));
        }
    }
};
