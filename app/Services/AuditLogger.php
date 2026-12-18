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
            'ip_address' => $request?->ip(),
            'user_agent' => mb_substr((string) $request?->userAgent(), 0, 255),
            'created_at' => now(),
        ]);
    }
}
