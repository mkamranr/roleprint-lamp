<?php

return [
    'name' => env('APP_NAME', 'Roleprint'),
    'tagline' => 'Your career. Your story. Your next move.',
    'env' => env('APP_ENV', 'production'),
    'debug' => (bool) env('APP_DEBUG', false),
    'url' => env('APP_URL', 'http://localhost:8000'),
    'key' => env('APP_KEY', ''),
    'session_cookie' => 'roleprint_session',
    'session_lifetime' => (int) env('SESSION_LIFETIME', 120),
    'registration_open' => (bool) env('REGISTRATION_OPEN', true),
    'require_verification' => (bool) env('REQUIRE_EMAIL_VERIFICATION', false),
    'demo_mode' => (bool) env('DEMO_MODE', false),
    'cron_secret' => env('CRON_SECRET', ''),
    // Backups (Admin → Backups, cron, bin/console backup:*)
    'backup_daily' => (bool) env('BACKUP_DAILY', true),
    'backup_keep' => (int) env('BACKUP_KEEP', 7),
    'backup_password' => (string) env('BACKUP_PASSWORD', ''),
    // Updates (Admin → Updates): releases are looked up on GitHub; an admin clicks to install
    'updates_enabled' => (bool) env('UPDATES_ENABLED', true),
    'update_repo' => (string) env('UPDATE_REPO', 'mkamranr/roleprint-lamp'),
    'support_email' => env('SUPPORT_EMAIL', ''),
    'operator_name' => env('OPERATOR_NAME', ''),
    'legal_updated' => env('LEGAL_UPDATED', '18 December 2026'),
    'legal_jurisdiction' => env('LEGAL_JURISDICTION', ''),
    'hosting_location' => env('HOSTING_LOCATION', ''),
    'audit_retention_days' => (int) env('AUDIT_RETENTION_DAYS', 365),
];
