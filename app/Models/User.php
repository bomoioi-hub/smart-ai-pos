<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use Notifiable, SoftDeletes;

    protected $guarded = ['id'];

    protected $hidden = ['password', 'pin', 'remember_token'];

    /** Cache izin per request agar tidak query berulang. */
    protected ?array $permissionCache = null;

    protected function casts(): array
    {
        return [
            'last_login_at' => 'datetime',
            'is_active' => 'boolean',
            'password' => 'hashed',
        ];
    }

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    public function isSuperAdmin(): bool
    {
        return $this->role?->slug === 'super-admin';
    }

    /** Daftar key permission milik pengguna (Super Admin memiliki semua). */
    public function permissionKeys(): array
    {
        if ($this->permissionCache === null) {
            $this->permissionCache = $this->isSuperAdmin()
                ? Permission::pluck('key')->all()
                : ($this->role?->permissions()->pluck('key')->all() ?? []);
        }

        return $this->permissionCache;
    }

    public function hasPermission(string ...$keys): bool
    {
        if ($this->isSuperAdmin()) {
            return true;
        }
        $owned = $this->permissionKeys();
        foreach ($keys as $key) {
            if (in_array($key, $owned, true)) {
                return true;
            }
        }

        return false;
    }

    public function flushPermissionCache(): void
    {
        $this->permissionCache = null;
    }
}
