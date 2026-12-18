<?php

namespace App\Http\Controllers;

use App\Models\Role;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/**
 * Manajemen akun. Admin Swalayan hanya dapat mengelola pegawai operasional;
 * akun & peran Super Admin hanya dapat diubah oleh Super Admin.
 */
class UserController extends Controller
{
    public function index(Request $request)
    {
        $users = User::with('role')->when($request->q, fn ($q, $t) => $q->where(fn ($w) => $w->where('name', 'like', "%$t%")->orWhere('username', 'like', "%$t%")))
            ->when($request->role, fn ($q, $r) => $q->where('role_id', $r))->orderBy('name')->get();

        return view('users.index', ['users' => $users, 'roles' => $this->assignableRoles($request->user())]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $data['password'] = $request->input('password');
        $data['pin'] = $request->filled('pin') ? Hash::make($request->pin) : null;
        $user = User::create($data);
        AuditLogger::log('create', 'user', "Membuat akun {$user->username} ({$user->role->name})", $user);

        return back()->with('success', 'Pengguna berhasil ditambahkan.');
    }

    public function update(Request $request, User $user)
    {
        $this->guardTarget($request->user(), $user);
        $data = $this->validated($request, $user);
        $old = $user->only(['name', 'username', 'role_id', 'is_active']);
        if ($request->filled('password')) {
            $data['password'] = $request->password;
        }
        if ($request->filled('pin')) {
            $data['pin'] = Hash::make($request->pin);
        }
        if ($user->id === $request->user()->id && (! $data['is_active'] || $data['role_id'] != $user->role_id)) {
            return back()->with('error', 'Anda tidak dapat menonaktifkan atau mengubah peran akun sendiri.');
        }
        $user->update($data);
        if ($old['role_id'] != $user->role_id) {
            AuditLogger::log('role_change', 'user', "Peran {$user->username} diubah menjadi {$user->role->name}", $user, $old, $user->only(array_keys($old)));
        } else {
            AuditLogger::log('update', 'user', "Mengubah akun {$user->username}", $user, $old, $user->only(array_keys($old)));
        }

        return back()->with('success', 'Data pengguna diperbarui.');
    }

    public function destroy(Request $request, User $user)
    {
        $this->guardTarget($request->user(), $user);
        if ($user->id === $request->user()->id) {
            return back()->with('error', 'Tidak dapat menghapus akun sendiri.');
        }
        $user->update(['is_active' => false]);
        $user->delete(); // soft delete: riwayat transaksi tetap utuh
        AuditLogger::log('delete', 'user', "Menghapus akun {$user->username}", $user);

        return back()->with('success', 'Pengguna dihapus (riwayat transaksinya tetap tersimpan).');
    }

    protected function validated(Request $request, ?User $user = null): array
    {
        $roleIds = $this->assignableRoles($request->user())->pluck('id')->all();
        $data = $request->validate([
            'name' => 'required|string|max:120',
            'username' => ['required', 'alpha_dash', 'max:50', Rule::unique('users')->ignore($user?->id)],
            'email' => ['nullable', 'email', 'max:150', Rule::unique('users')->ignore($user?->id)],
            'phone' => 'nullable|string|max:30',
            'role_id' => ['required', Rule::in($roleIds)],
            'password' => [$user ? 'nullable' : 'required', Password::min(8)->letters()->numbers()],
            'pin' => 'nullable|digits_between:4,8',
            'is_active' => 'nullable|boolean',
        ], [], ['role_id' => 'peran', 'password' => 'kata sandi']);
        unset($data['password'], $data['pin']);
        $data['is_active'] = $request->boolean('is_active', true);

        return $data;
    }

    protected function assignableRoles(User $actor)
    {
        return Role::orderBy('id')->when(! $actor->isSuperAdmin(), fn ($q) => $q->where('slug', '!=', 'super-admin'))->get();
    }

    protected function guardTarget(User $actor, User $target): void
    {
        abort_if(! $actor->isSuperAdmin() && $target->isSuperAdmin(), 403, 'Hanya Super Admin yang dapat mengubah akun Super Admin.');
    }
}
