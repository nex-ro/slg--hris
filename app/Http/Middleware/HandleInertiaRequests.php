<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that is loaded on the first page visit.
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determine the current asset version.
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();
        $roles = [];
        $permissions = [];

        if ($user) {
            try {
                $roles = $user->roleNames();
                $permissions = $user->getAllPermissions()->pluck('name')->toArray();
            } catch (\Throwable $e) {
                // Fallback aman jika tabel Spatie belum dimigrasi
                $roles = $user->role ? [strtolower($user->role)] : [];
            }
        }

        $headDivisions = [];
        if ($user) {
            try {
                $headDivisions = $user->headDivisions();
            } catch (\Throwable $e) {
                // Fallback aman jika tabel head_divisions belum dimigrasi
            }
        }

        $bisaMenyetujuiCuti = false;
        if ($user) {
            try {
                $bisaMenyetujuiCuti = $user->bisaMenyetujuiCuti();
            } catch (\Throwable $e) {
                // Fallback aman jika tabel terkait belum dimigrasi
            }
        }

        return [
            ...parent::share($request),
            'auth' => [
                'user' => $user,
                'roles' => $roles,
                'permissions' => $permissions,
                'head_divisions' => $headDivisions,
                'bisa_menyetujui_cuti' => $bisaMenyetujuiCuti,
            ],
            'csrf_token' => csrf_token(),
        ];
    }
}
