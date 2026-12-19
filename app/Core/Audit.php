<?php

declare(strict_types=1);

namespace App\Core;

/** Audit events. Never pass resume content or secrets in $metadata. */
final class Audit
{
    public static function log(string $action, ?string $entityType = null, ?int $entityId = null, array $metadata = [], ?int $userId = null): void
    {
        try {
            Database::insert('audit_logs', [
                'user_id' => $userId ?? (Auth::user()['id'] ?? null),
                'action' => $action,
                'entity_type' => $entityType,
                'entity_id' => $entityId,
                'metadata_json' => $metadata ? json_encode($metadata) : null,
                'ip_hash' => isset($_SERVER['REMOTE_ADDR']) ? hash_hmac('sha256', $_SERVER['REMOTE_ADDR'], (string) config('app.key')) : null,
                'created_at' => now(),
            ]);
        } catch (\Throwable $e) {
            error_log('Audit failure: ' . $e->getMessage());
        }
    }
}
