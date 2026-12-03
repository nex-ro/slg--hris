<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('org_options', function (Blueprint $table) {
            $table->id();
            $table->string('type', 20); // divisi | jabatan
            $table->string('name');
            $table->timestamps();

            $table->unique(['type', 'name']);
        });

        Schema::table('users', function (Blueprint $table) {
            // null = ikuti aturan lama (head jika role utamanya head/atasan)
            $table->boolean('primary_is_head')->nullable();
        });

        // Isi pilihan awal dari data pegawai yang sudah ada
        foreach (['divisi', 'jabatan'] as $type) {
            DB::table('users')->pluck($type)
                ->merge(DB::table('user_positions')->pluck($type))
                ->map(fn ($name) => trim((string) $name))
                ->filter()
                ->unique(fn ($name) => mb_strtolower($name))
                ->each(fn ($name) => DB::table('org_options')->insert([
                    'type' => $type,
                    'name' => $name,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]));
        }

        // Role dasar harus tersedia sebagai pilihan di form pegawai
        foreach (['pegawai', 'hrd', 'head', 'site', 'eksekutif', 'it'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('primary_is_head'));
        Schema::dropIfExists('org_options');
    }
};
