<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\OrgOption;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RolePermissionController extends Controller
{
    private function authorizeAccess(): void
    {
        $user = Auth::user();
        $hasAccess = ($user && $user->hasAnyRoleName(['admin', 'hrd']))
            || ($user && method_exists($user, 'can') && $user->can('role.manage'));

        if (!$hasAccess) {
            abort(403, 'Anda tidak memiliki akses ke halaman Manajemen Role & Permission.');
        }
    }

    /** Selain admin: role admin dan role yang dipegang sendiri tidak bisa diubah. */
    private function isLocked(Role $role): bool
    {
        $user = Auth::user();

        return !$user->isAdmin()
            && in_array(strtolower($role->name), ['admin', ...$user->roleNames()], true);
    }

    public function index()
    {
        $this->authorizeAccess();

        $roles = Role::with('permissions')
            ->withCount('users')
            ->orderBy('name')
            ->get()
            ->map(function ($role) {
                return [
                    'id' => $role->id,
                    'name' => $role->name,
                    'users_count' => $role->users_count,
                    'locked' => $this->isLocked($role),
                    'permissions' => $role->permissions->pluck('name')->values(),
                ];
            });

        $permissions = Permission::orderBy('name')->pluck('name')->values();

        return Inertia::render('Admin/Roles', [
            'roles' => $roles,
            'permissions' => $permissions,
            'orgOptions' => $this->orgOptionRows(),
            'companies' => Company::orderBy('initial')->get(['id', 'name', 'initial', 'location', 'active']),
        ]);
    }

    /** Daftar divisi/jabatan beserta pemakaiannya, untuk tabel di halaman Role & Akses. */
    private function orgOptionRows()
    {
        $users = User::with(['roles', 'positions'])->orderBy('name')->get();
        $same = fn ($a, $b) => mb_strtolower(trim((string) $a)) === mb_strtolower(trim((string) $b));

        return OrgOption::orderBy('name')->get(['id', 'type', 'name'])->map(function ($option) use ($users, $same) {
            $pairs = fn ($user) => collect([['divisi' => $user->divisi, 'jabatan' => $user->jabatan]])
                ->concat($user->positions->map(fn ($p) => ['divisi' => $p->divisi, 'jabatan' => $p->jabatan]))
                ->filter(fn ($pair) => $same($pair[$option->type], $option->name));

            $members = $users->filter(fn ($user) => $pairs($user)->isNotEmpty());
            $isDivisi = $option->type === 'divisi';

            return [
                'id' => $option->id,
                'type' => $option->type,
                'name' => $option->name,
                'users_count' => $members->count(),
                'heads' => $isDivisi
                    ? $members->filter(fn ($user) => $user->active && $user->isHeadOf($option->name))->pluck('name')->values()
                    : [],
                'divisions' => $isDivisi
                    ? []
                    : $members->flatMap(fn ($user) => $pairs($user)->pluck('divisi'))->filter()->unique()->sort()->values(),
            ];
        })->values();
    }

    public function store(Request $request)
    {
        $this->authorizeAccess();

        $validated = $request->validate([
            'name' => 'required|string|max:50|alpha_dash|unique:roles,name',
            'permissions' => 'nullable|array',
            'permissions.*' => 'string|exists:permissions,name',
        ], [
            'name.required' => 'Nama role wajib diisi.',
            'name.alpha_dash' => 'Nama role hanya boleh huruf, angka, strip (-), atau underscore (_).',
            'name.unique' => 'Nama role sudah terdaftar.',
        ]);

        if (strtolower(trim($validated['name'])) === 'admin' && !Auth::user()->isAdmin()) {
            return back()->withErrors(['name' => 'Role admin hanya bisa dibuat oleh admin.']);
        }

        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        $role = Role::create([
            'name' => strtolower(trim($validated['name'])),
            'guard_name' => 'web',
        ]);

        if (!empty($validated['permissions'])) {
            $role->syncPermissions($validated['permissions']);
        }

        return redirect()->back()->with('success', "Role '{$role->name}' berhasil dibuat.");
    }

    public function updatePermissions(Request $request, $id)
    {
        $this->authorizeAccess();

        $role = Role::findOrFail($id);
        if ($this->isLocked($role)) {
            return back()->withErrors(['error' => "Role '{$role->name}' hanya bisa diubah oleh admin."]);
        }

        $validated = $request->validate([
            'permissions' => 'nullable|array',
            'permissions.*' => 'string|exists:permissions,name',
        ]);

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
        $role->syncPermissions($validated['permissions'] ?? []);

        return redirect()->back()->with('success', "Permission untuk role '{$role->name}' berhasil diperbarui.");
    }

    public function destroy($id)
    {
        $this->authorizeAccess();

        $role = Role::findOrFail($id);
        if ($this->isLocked($role)) {
            return back()->withErrors(['error' => "Role '{$role->name}' hanya bisa dihapus oleh admin."]);
        }

        if (in_array($role->name, ['admin', 'hrd', 'pegawai'], true)) {
            return back()->withErrors(['error' => "Role bawaan '{$role->name}' tidak dapat dihapus."]);
        }

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
        $role->delete();

        return redirect()->back()->with('success', "Role '{$role->name}' berhasil dihapus.");
    }
}
