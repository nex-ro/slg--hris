<?php

namespace App\Http\Controllers;

use App\Models\OrgOption;
use App\Models\User;
use App\Models\UserPosition;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class OrgOptionController extends Controller
{
    private function authorizeAccess(Request $request): void
    {
        $user = $request->user();

        abort_unless($user->hasAnyRoleName(['admin', 'hrd']) || $user->can('role.manage'), 403);
    }

    public function store(Request $request)
    {
        $this->authorizeAccess($request);
        $request->merge(['name' => trim((string) $request->input('name'))]);

        $validated = $request->validate([
            'type' => ['required', Rule::in(OrgOption::TYPES)],
            'name' => [
                'required', 'string', 'max:255',
                Rule::unique('org_options', 'name')->where('type', $request->input('type')),
            ],
        ], [
            'name.required' => 'Nama wajib diisi.',
            'name.unique' => 'Nama tersebut sudah ada.',
        ]);

        OrgOption::create($validated);

        return back()->with('success', 'Pilihan berhasil ditambahkan.');
    }

    public function destroy(Request $request, $id)
    {
        $this->authorizeAccess($request);
        $option = OrgOption::findOrFail($id);

        $used = User::where($option->type, $option->name)->exists()
            || UserPosition::where($option->type, $option->name)->exists();

        if ($used) {
            return back()->withErrors(['error' => "'{$option->name}' masih dipakai pegawai, tidak dapat dihapus."]);
        }

        $option->delete();

        return back()->with('success', 'Pilihan berhasil dihapus.');
    }
}
