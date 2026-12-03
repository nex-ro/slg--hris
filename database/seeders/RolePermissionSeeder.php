<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RolePermissionSeeder extends Seeder
{
    /**
     * Seed roles, permissions, dan sinkronkan kolom users.role yang sudah ada.
     */
    public function run(): void
    {
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        $permissions = [
            'pegawai.manage',
            'absensi.view',
            'absensi.manage',
            'cuti.approve.atasan',
            'cuti.approve.hrd',
            'izin.approve.atasan',
            'izin.approve.hrd',
            'sakit.manage',
            'dinas-luar.approve.atasan',
            'dinas-luar.approve.hrd',
            'inventaris.manage',
            'katering.export',
            'zkaccess.manage',
            'role.manage',
        ];

        foreach ($permissions as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }

        $rolePermissions = [
            'admin' => $permissions,
            'hrd' => [
                'pegawai.manage',
                'absensi.view',
                'absensi.manage',
                'cuti.approve.hrd',
                'izin.approve.hrd',
                'sakit.manage',
                'dinas-luar.approve.atasan',
                'dinas-luar.approve.hrd',
                'katering.export',
                'zkaccess.manage',
            ],
            'head' => [
                'absensi.view',
                'cuti.approve.atasan',
                'izin.approve.atasan',
                'dinas-luar.approve.atasan',
            ],
            'atasan' => [
                'absensi.view',
                'cuti.approve.atasan',
                'izin.approve.atasan',
                'dinas-luar.approve.atasan',
            ],
            'pegawai' => [
                'absensi.view',
            ],
            'eksekutif' => [
                'absensi.view',
                'inventaris.manage',
            ],
            'it' => [
                'absensi.view',
                'inventaris.manage',
                'zkaccess.manage',
            ],
        ];

        foreach ($rolePermissions as $roleName => $perms) {
            $role = Role::firstOrCreate(['name' => $roleName, 'guard_name' => 'web']);
            $role->syncPermissions($perms);
        }

        // Sinkronisasi seluruh user yang sudah ada berdasarkan kolom users.role
        User::whereNotNull('role')->chunk(100, function ($users) {
            foreach ($users as $user) {
                $roleName = strtolower(trim($user->role));
                if ($roleName !== '') {
                    Role::firstOrCreate(['name' => $roleName, 'guard_name' => 'web']);
                    // assignRole: role tambahan yang sudah diberikan tidak ikut terhapus
                    $user->assignRole($roleName);
                }
            }
        });
    }
}
