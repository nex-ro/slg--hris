<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;

/** Merapikan data lama agar setiap pegawai hanya punya satu role. */
class SatuRoleCommand extends Command
{
    protected $signature = 'user:satu-role {--terapkan : Simpan perubahan. Tanpa opsi ini hanya menampilkan daftar}';

    protected $description = 'Menampilkan atau merapikan pegawai yang masih punya lebih dari satu role';

    /** Role yang dipertahankan, dari yang paling diutamakan. Role buatan sendiri berada sebelum "pegawai". */
    private const URUTAN = ['admin', 'hrd', 'eksekutif', 'it', 'head', 'atasan', 'manager', 'spv', 'supervisor', 'direktur'];

    private const DASAR = ['pegawai', 'karyawan', 'employee', 'site'];

    public function handle(): int
    {
        $users = User::with(['roles', 'positions'])->orderBy('name')->get()
            ->filter(fn (User $u) => count($u->roleNames()) > 1);

        if ($users->isEmpty()) {
            $this->info('Semua pegawai sudah satu role.');

            return self::SUCCESS;
        }

        $terapkan = (bool) $this->option('terapkan');
        $baris = [];

        DB::transaction(function () use ($users, $terapkan, &$baris) {
            foreach ($users as $user) {
                $roles = $user->roleNames();
                $pakai = collect($roles)->sortBy(fn ($r) => $this->peringkat($r))->first();
                $lepas = array_values(array_diff($roles, [$pakai]));

                $baris[] = [$user->name, implode(', ', $roles), $pakai, implode(', ', $lepas), $this->catatan($user, $pakai, $lepas)];

                if (!$terapkan) {
                    continue;
                }

                // Status head, SPV, dan Manager dipindahkan ke centang agar tidak ikut hilang
                $ubah = ['role' => $pakai, 'primary_is_head' => (bool) ($user->divisi && $user->isHeadOf($user->divisi))];
                if (array_intersect($lepas, ['spv', 'supervisor'])) {
                    $ubah['primary_is_spv'] = true;
                }
                if (in_array('manager', $lepas, true)) {
                    $ubah['primary_is_manager'] = true;
                }

                Role::firstOrCreate(['name' => $pakai, 'guard_name' => 'web']);
                $user->forceFill($ubah)->save();
                $user->syncRoles([$pakai]);
            }
        });

        $this->table(['Nama', 'Role sekarang', 'Dipakai', 'Dilepas', 'Perlu dicek'], $baris);

        $terapkan
            ? $this->info(count($baris) . ' pegawai sudah dirapikan menjadi satu role.')
            : $this->warn('Belum ada yang diubah. Jika daftar sudah sesuai, jalankan: php artisan user:satu-role --terapkan');

        return self::SUCCESS;
    }

    private function peringkat(string $role): int
    {
        $posisi = array_search($role, self::URUTAN, true);

        if ($posisi !== false) {
            return $posisi;
        }

        return in_array($role, self::DASAR, true) ? 200 : 100;
    }

    private function catatan(User $user, string $pakai, array $lepas): string
    {
        $catatan = [];

        if (array_intersect($lepas, ['it', 'eksekutif']) && !in_array($pakai, ['admin', 'eksekutif', 'it'], true)) {
            $catatan[] = 'akses inventaris hilang';
        }
        if (array_intersect($lepas, ['head', 'atasan']) && !in_array($pakai, ['admin', 'eksekutif', 'it'], true)
            && !$user->headDivisions()) {
            $catatan[] = 'tidak memimpin divisi, halaman head hilang';
        }
        $lain = array_diff($lepas, [...self::URUTAN, ...self::DASAR]);
        if ($lain) {
            $catatan[] = 'role khusus dilepas: ' . implode(', ', $lain);
        }

        return implode('; ', $catatan) ?: '-';
    }
}
