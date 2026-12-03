<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Spatie\Permission\Models\Role;

class JadikanAdmin extends Command
{
    protected $signature = 'user:admin {email? : Email pegawai yang dijadikan admin} {--list : Tampilkan semua admin}';

    protected $description = 'Menjadikan seorang pegawai sebagai admin (role tertinggi), atau menampilkan daftar admin';

    public function handle(): int
    {
        if ($this->option('list') || !$this->argument('email')) {
            $admins = User::withAnyRoleName('admin')->orderBy('name')->get(['id', 'name', 'email', 'divisi', 'active']);
            $admins->isEmpty()
                ? $this->warn('Belum ada admin.')
                : $this->table(['ID', 'Nama', 'Email', 'Divisi', 'Aktif'], $admins->map->only(['id', 'name', 'email', 'divisi', 'active'])->all());

            return self::SUCCESS;
        }

        $user = User::with(['roles', 'positions'])->where('email', $this->argument('email'))->first();
        if (!$user) {
            $this->error('Pegawai dengan email tersebut tidak ditemukan.');

            return self::FAILURE;
        }

        // Status head divisi utama jangan hilang hanya karena role utamanya berganti
        $head = $user->divisi && $user->isHeadOf($user->divisi);
        $lama = strtolower(trim((string) $user->role));

        Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        $user->forceFill(['role' => 'admin', 'primary_is_head' => $head])->save();
        if ($lama !== '') {
            Role::firstOrCreate(['name' => $lama, 'guard_name' => 'web']);
            $user->assignRole($lama);
        }
        $user->assignRole('admin');

        $this->info("{$user->name} sekarang admin. Role lama tetap dimiliki.");

        return self::SUCCESS;
    }
}
