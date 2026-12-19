<?php

declare(strict_types=1);

/**
 * Scheduled maintenance. Run daily via cPanel cron:
 *   php /path/to/roleprint/cron/run.php
 * Hosts that only allow URL cron jobs can call https://your-site/cron/CRON_SECRET instead.
 * Core features never depend on this script.
 */

use App\Core\App;
use App\Services\Maintenance;

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only');
}
if (!class_exists(App::class)) {
    require dirname(__DIR__) . '/vendor/autoload.php';
    App::boot(dirname(__DIR__));
}

$s = Maintenance::run();
echo 'Cleanup complete: ' . $s['uploads_deleted'] . ' expired uploads removed.' . ($s['backup'] ? ' Backup: ' . $s['backup'] : '') . "\n";
