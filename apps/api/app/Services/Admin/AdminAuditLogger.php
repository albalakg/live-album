<?php

namespace App\Services\Admin;

use App\Models\AdminAuditLog;
use App\Models\User;
use Illuminate\Http\Request;

/** Writes one admin_audit_logs row per admin mutation. Never pass secrets in $before / $after. */
class AdminAuditLogger
{
    public function __construct(private ?Request $request = null)
    {
        $this->request ??= request();
    }

    public function record(User $admin, string $action, string $target_type, ?int $target_id, ?array $before, ?array $after): AdminAuditLog
    {
        $client_env = strtolower((string) $this->request?->header('X-Admin-Environment', ''));

        return AdminAuditLog::create([
            'admin_user_id' => $admin->id,
            'action' => $action,
            'target_type' => $target_type,
            'target_id' => $target_id,
            'before' => $before,
            'after' => $after,
            'client_environment' => in_array($client_env, ['local', 'prod'], true) ? $client_env : null,
            'server_environment' => mb_substr((string) app()->environment(), 0, 32),
            'ip' => $this->request?->ip(),
            'user_agent' => mb_substr((string) $this->request?->userAgent(), 0, 255) ?: null,
        ]);
    }

    /** Only the keys whose values changed, so the log reads as a diff. */
    public static function diff(array $before, array $after): array
    {
        $b = [];
        $a = [];
        foreach ($after as $key => $value) {
            if (($before[$key] ?? null) !== $value) {
                $b[$key] = $before[$key] ?? null;
                $a[$key] = $value;
            }
        }

        return [$b, $a];
    }

    public static function format(AdminAuditLog $log): array
    {
        $admin = $log->relationLoaded('admin') ? $log->admin : null;

        return [
            'id' => $log->id,
            'action' => $log->action,
            'target_type' => $log->target_type,
            'target_id' => $log->target_id,
            'before' => $log->before,
            'after' => $log->after,
            'client_environment' => $log->client_environment,
            'server_environment' => $log->server_environment,
            'admin' => $admin ? ['id' => $admin->id, 'name' => trim($admin->first_name . ' ' . $admin->last_name), 'email' => $admin->email] : ['id' => $log->admin_user_id],
            'created_at' => optional($log->created_at)->toIso8601String(),
        ];
    }
}
