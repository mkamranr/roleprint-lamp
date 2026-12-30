<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Audit;
use App\Core\Database;

/** Scheduled housekeeping, run by cron (CLI) or the secret cron URL. Core features never depend on it. */
final class Maintenance
{
    public static function run(): array
    {
        @set_time_limit(300);
        $now = now();
        $expired = Database::select('SELECT id, stored_filename FROM uploads WHERE expires_at IS NOT NULL AND expires_at < ?', [$now]);
        foreach ($expired as $u) {
            @unlink(storage_path('private/uploads/' . basename($u['stored_filename'])));
            Database::execute('DELETE FROM uploads WHERE id = ?', [$u['id']]);
        }
        $tokens = Database::execute('DELETE FROM user_tokens WHERE expires_at < ? OR used_at IS NOT NULL', [$now]);
        $limits = Database::execute('DELETE FROM rate_limits WHERE reset_at < ?', [time()]);
        $auditDays = max(30, (int) config('app.audit_retention_days', 365));
        Database::execute('DELETE FROM audit_logs WHERE created_at < ?', [gmdate('Y-m-d H:i:s', time() - 86400 * $auditDays)]);
        foreach (glob(storage_path('cache/docx*')) ?: [] as $f) {
            if (filemtime($f) < time() - 3600) {
                @unlink($f);
            }
        }
        // Keep the error log from growing without bound on small hosting quotas.
        $log = storage_path('logs/php-error.log');
        if (is_file($log) && filesize($log) > 5 * 1048576) {
            @rename($log, $log . '.1');
        }

        $backup = null;
        if (config('app.backup_daily')) {
            $today = gmdate('Ymd');
            $hasToday = array_filter(BackupService::list(), fn ($b) => $b['kind'] === 'Automatic' && str_contains($b['name'], '-' . $today . '-'));
            if (!$hasToday) {
                try {
                    $backup = BackupService::create('auto');
                    BackupService::prune((int) config('app.backup_keep', 7));
                } catch (\Throwable $e) {
                    error_log('Daily backup failed: ' . $e->getMessage());
                    $backup = 'failed';
                }
            }
        }
        // Look for a new release so administrators see it; nothing is installed without their click.
        if (config('app.updates_enabled', true) && !defined('ROLEPRINT_TESTING')) {
            Updater::checkQuietly();
        }

        $summary = ['uploads_deleted' => count($expired), 'tokens' => $tokens, 'rate_limits' => $limits, 'backup' => $backup];
        Audit::log('cron.run', null, null, $summary, null);
        return $summary;
    }
}
