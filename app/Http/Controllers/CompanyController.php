<?php

namespace App\Http\Controllers;

use App\Models\Company;
use Illuminate\Http\Request;

class CompanyController extends Controller
{
    private function authorizeAccess(Request $request): void
    {
        $user = $request->user();

        abort_unless($user->hasAnyRoleName(['admin', 'hrd']) || $user->can('role.manage'), 403);
    }

    public function store(Request $request)
    {
        $this->authorizeAccess($request);
        $request->merge(['initial' => strtoupper(trim((string) $request->input('initial')))]);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'initial' => 'required|string|max:20|unique:companies,initial',
            'location' => 'nullable|string|max:255',
        ], [
            'name.required' => 'Nama PT wajib diisi.',
            'initial.required' => 'Singkatan wajib diisi.',
            'initial.unique' => 'Singkatan tersebut sudah dipakai.',
        ]);

        Company::create($validated);

        return back()->with('success', 'PT berhasil ditambahkan.');
    }

    public function destroy(Request $request, $id)
    {
        $this->authorizeAccess($request);
        Company::findOrFail($id)->delete();

        return back()->with('success', 'PT berhasil dihapus.');
    }
}
