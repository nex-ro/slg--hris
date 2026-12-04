<?php

use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('users', 'username')) {
            Schema::table('users', function (Blueprint $table) {
                $table->string('username')->nullable()->after('name');
            });
        }

        // Username awal = nama. Nama kembar diberi angka; pegawai yang masih aktif didahulukan.
        $users = DB::table('users')
            ->where(fn ($q) => $q->whereNull('username')->orWhere('username', ''))
            ->orderByRaw('tanggal_keluar IS NOT NULL')
            ->orderByDesc('active')
            ->orderBy('id')
            ->get(['id', 'name', 'email']);

        foreach ($users as $user) {
            DB::table('users')->where('id', $user->id)->update([
                'username' => User::usernameUnik($user->name, $user->id, $user->email),
            ]);
        }

        Schema::table('users', function (Blueprint $table) {
            $table->unique('username');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['username']);
            $table->dropColumn('username');
        });
    }
};
