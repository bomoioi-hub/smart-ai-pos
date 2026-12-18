<?php

namespace App\Services;

use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;

/** Mencatat aktivitas penting ke audit_logs. */
class AuditLogger
{
    public static function log(string $action, string $module, string $description, ?Model $subject = null, ?array $old = null, ?array $new = null, ?int $userId = null): void
    {
        $request = request();
        AuditLog::create([
            'user_id' => $userId ?? auth()->id(),
            'action' => $action,
            'module' => $module,
            'description' => mb_substr($description, 0, 500),
            'subject_type' => $subject ? class_basename($subject) : null,
            'subject_id' => $subject?->getKey(),
            'old_values' => $old,
            'new_values' => $new,
            // Mode demo: audit log dapat dibuka siapa pun, jadi IP & browser pengunjung tidak disimpan.
            'ip_address' => config('smartmart.demo.enabled') ? null : $request?->ip(),
            'user_agent' => config('smartmart.demo.enabled') ? null : mb_substr((string) $request?->userAgent(), 0, 255),
            'created_at' => now(),
        ]);
    }
}
