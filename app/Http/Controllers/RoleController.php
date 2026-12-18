<?php

namespace App\Http\Controllers;

use App\Models\Permission;
use App\Models\Role;
use App\Services\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** Pengaturan hak akses dinamis per peran. */
class RoleController extends Controller
{
    public function index()
    {
        return view('roles.index', ['roles' => Role::withCount(['users', 'permissions'])->orderBy('id')->get()]);
    }

    public function store(Request $request)
    {
        $data = $request->validate(['name' => 'required|string|max:100|unique:roles,name', 'description' => 'nullable|string|max:255']);
        $role = Role::create($data + ['slug' => Str::slug($data['name']).'-'.Str::lower(Str::random(4)), 'is_system' => false]);
        AuditLogger::log('create', 'role', "Membuat peran {$role->name}", $role);

        return redirect()->route('roles.edit', $role)->with('success', 'Peran dibuat. Atur hak aksesnya di bawah.');
    }

    public function edit(Role $role)
    {
        return view('roles.edit', [
            'role' => $role,
            'groups' => Permission::orderBy('id')->get()->groupBy('group'),
            'owned' => $role->permissions()->pluck('permissions.id')->all(),
        ]);
    }

    public function update(Request $request, Role $role)
    {
        abort_if($role->slug === 'super-admin', 403, 'Super Admin selalu memiliki seluruh hak akses.');
        $data = $request->validate([
            'name' => 'required|string|max:100|unique:roles,name,'.$role->id, 'description' => 'nullable|string|max:255',
            'permissions' => 'array', 'permissions.*' => 'integer|exists:permissions,id',
        ]);
        $before = $role->permissions()->pluck('key')->all();
        $role->update(['name' => $data['name'], 'description' => $data['description'] ?? null]);
        $role->permissions()->sync($data['permissions'] ?? []);
        $after = $role->permissions()->pluck('key')->all();
        AuditLogger::log('permission_change', 'role', "Mengubah hak akses peran {$role->name}: +".count(array_diff($after, $before)).' / -'.count(array_diff($before, $after)), $role,
            ['removed' => array_values(array_diff($before, $after))], ['added' => array_values(array_diff($after, $before))]);

        return back()->with('success', 'Hak akses diperbarui. Berlaku pada permintaan berikutnya pengguna terkait.');
    }

    public function destroy(Role $role)
    {
        if ($role->is_system) {
            return back()->with('error', 'Peran bawaan tidak dapat dihapus.');
        }
        if ($role->users()->exists()) {
            return back()->with('error', 'Peran masih dipakai pengguna. Pindahkan pengguna terlebih dahulu.');
        }
        AuditLogger::log('delete', 'role', "Menghapus peran {$role->name}", $role);
        $role->delete();

        return redirect()->route('roles.index')->with('success', 'Peran dihapus.');
    }
}
