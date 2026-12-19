<?php

declare(strict_types=1);

/**
 * One-time web installer for hosts without SSH.
 *
 * Writes .env, generates APP_KEY and CRON_SECRET, creates the database tables and the
 * administrator account, then locks itself (storage/installed.lock). To prove the person
 * running it controls the hosting account, it asks for a setup code that it writes to
 * storage/install-code.txt, readable only through the host's File Manager or FTP.
 */

use App\Core\App;
use App\Core\Database;
use App\Core\Migrator;

$base = dirname(__DIR__);
$lock = $base . '/storage/installed.lock';
$codeFile = $base . '/storage/install-code.txt';
$envFile = $base . '/.env';

header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header('Cache-Control: no-store');

function h(?string $s): string
{
    return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
}

function page(string $title, string $body): never
{
    echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
        . '<meta name="robots" content="noindex"><title>' . h($title) . ' · Roleprint setup</title><style>'
        . 'body{font:15px/1.5 system-ui,-apple-system,Segoe UI,Roboto,sans-serif;background:#f6f7fb;color:#1d2433;margin:0;padding:32px 16px}'
        . 'main{max-width:640px;margin:0 auto;background:#fff;border:1px solid #e3e6ee;border-radius:14px;padding:28px 32px}'
        . 'h1{font-size:22px;margin:0 0 4px}h2{font-size:16px;margin:24px 0 8px;padding-top:16px;border-top:1px solid #eef0f5}'
        . 'label{display:block;font-weight:600;margin:12px 0 4px}input{width:100%;box-sizing:border-box;padding:9px 11px;border:1px solid #cfd4e0;border-radius:8px;font:inherit}'
        . '.hint{color:#5d667a;font-size:13px;margin:3px 0 0}.row{display:grid;grid-template-columns:2fr 1fr;gap:12px}'
        . 'button{margin-top:22px;background:#2346d8;color:#fff;border:0;border-radius:8px;padding:11px 20px;font:inherit;font-weight:600;cursor:pointer}'
        . '.err{background:#fdecec;border:1px solid #f3b9b9;color:#8a1c1c;padding:10px 14px;border-radius:8px;margin:14px 0}'
        . '.ok{background:#e9f7ef;border:1px solid #b5e2c6;color:#155d33;padding:10px 14px;border-radius:8px;margin:14px 0}'
        . 'ul.checks{list-style:none;padding:0;margin:8px 0}ul.checks li{padding:2px 0}code{background:#f0f2f7;padding:1px 5px;border-radius:4px}'
        . 'a{color:#2346d8}</style></head><body><main><h1>Roleprint setup</h1>' . $body . '</main></body></html>';
    exit;
}

/** Quote a value for .env so the app's loader reads it back exactly. */
function env_value(string $v): string
{
    if (preg_match('/[\r\n]/', $v)) {
        throw new InvalidArgumentException('Values cannot contain line breaks.');
    }
    if ($v === '' || preg_match('/^[A-Za-z0-9_.:\/@+\-]+$/', $v)) {
        return $v;
    }
    if (!str_contains($v, '"')) {
        return '"' . $v . '"';
    }
    if (!str_contains($v, "'")) {
        return "'" . $v . "'";
    }
    throw new InvalidArgumentException('A value cannot contain both single and double quotes.');
}

// ---------------------------------------------------------------- already installed?
if (is_file($lock)) {
    http_response_code(404);
    page('Already installed', '<p>Roleprint is already installed. This page is disabled.</p><p><a href="./">Go to the app</a></p>');
}

// ---------------------------------------------------------------- requirements
$checks = [
    'PHP 8.2 or newer (you have ' . PHP_VERSION . ')' => PHP_VERSION_ID >= 80200,
    'PDO MySQL extension (pdo_mysql)' => extension_loaded('pdo_mysql'),
    'mbstring extension' => extension_loaded('mbstring'),
    'fileinfo extension' => extension_loaded('fileinfo'),
    'openssl extension' => extension_loaded('openssl'),
    'zip extension' => extension_loaded('zip'),
    'dom / xml extension' => extension_loaded('dom'),
    'vendor/ folder uploaded' => is_file($base . '/vendor/autoload.php'),
    'storage/ folder is writable' => is_writable($base . '/storage'),
    'App folder is writable (to create .env)' => is_file($envFile) ? is_writable($envFile) : is_writable($base),
];
$optional = [
    'gd extension (images in PDFs)' => extension_loaded('gd'),
    'curl extension (AI providers)' => extension_loaded('curl'),
];
$failed = array_keys(array_filter($checks, fn ($ok) => !$ok));

$list = '<ul class="checks">';
foreach ($checks as $label => $ok) {
    $list .= '<li>' . ($ok ? '✅' : '❌') . ' ' . h($label) . '</li>';
}
foreach ($optional as $label => $ok) {
    $list .= '<li>' . ($ok ? '✅' : '⚠️') . ' ' . h($label) . ($ok ? '' : ' — optional') . '</li>';
}
$list .= '</ul>';

if ($failed) {
    page('Requirements', '<p>Fix these items, then reload this page.</p>' . $list
        . '<p class="hint">PHP version and extensions are set in cPanel under <b>Select PHP Version</b> or <b>MultiPHP Manager</b>. '
        . 'Folder permissions are set in <b>File Manager</b> (folders 755).</p>');
}

// ---------------------------------------------------------------- setup code
if (!is_file($codeFile)) {
    $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    $code = '';
    for ($i = 0; $i < 12; $i++) {
        $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
    }
    file_put_contents($codeFile, $code . PHP_EOL);
    @chmod($codeFile, 0600);
}
$expectedCode = trim((string) file_get_contents($codeFile));

$https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
$host = preg_replace('/[^A-Za-z0-9.\-:]/', '', (string) ($_SERVER['HTTP_HOST'] ?? 'localhost'));
$path = rtrim(str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/'))), '/');
$path = preg_replace('#/public$#', '', $path);
$guessUrl = ($https ? 'https' : 'http') . '://' . $host . $path;

$in = [
    'code' => '', 'app_url' => $guessUrl,
    'db_host' => 'localhost', 'db_port' => '3306', 'db_name' => '', 'db_user' => '', 'db_pass' => '',
    'admin_name' => '', 'admin_email' => '', 'admin_pass' => '', 'admin_pass2' => '',
];
$errors = [];

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    foreach ($in as $k => $v) {
        $in[$k] = trim((string) ($_POST[$k] ?? ''));
    }
    if (!hash_equals($expectedCode, strtoupper($in['code']))) {
        $errors[] = 'The setup code is not correct. Open storage/install-code.txt in File Manager and copy the code.';
        usleep(500000);
    }
    if (!preg_match('#^https?://[^\s/]+(/[^\s]*)?$#', $in['app_url'])) {
        $errors[] = 'Enter the site address, for example https://roleprint.example.com';
    }
    foreach (['db_host' => 'Database host', 'db_name' => 'Database name', 'db_user' => 'Database user'] as $k => $label) {
        if ($in[$k] === '') {
            $errors[] = "$label is required.";
        }
    }
    if (!ctype_digit($in['db_port'])) {
        $errors[] = 'Database port must be a number.';
    }
    if ($in['admin_name'] === '' || mb_strlen($in['admin_name']) > 120) {
        $errors[] = 'Enter your name (up to 120 characters).';
    }
    if (!filter_var($in['admin_email'], FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Enter a valid administrator email address.';
    }
    if (mb_strlen($in['admin_pass']) < 10) {
        $errors[] = 'The administrator password must be at least 10 characters.';
    } elseif ($in['admin_pass'] !== $in['admin_pass2']) {
        $errors[] = 'The two passwords do not match.';
    }

    $pdo = null;
    if (!$errors) {
        try {
            $pdo = new PDO(
                sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $in['db_host'], (int) $in['db_port'], $in['db_name']),
                $in['db_user'], $in['db_pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 10]
            );
        } catch (Throwable $e) {
            $errors[] = 'Could not connect to the database. Check the name, user and password, and that the user has been added to the database with ALL PRIVILEGES. (' . h($e->getMessage()) . ')';
        }
    }
    if (!$errors && $pdo) {
        try {
            $exists = $pdo->query("SHOW TABLES LIKE 'users'")->fetchColumn();
            if ($exists && (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn() > 0) {
                $errors[] = 'This database already contains Roleprint users. Use an empty database, or create storage/installed.lock if the app is already set up.';
            }
        } catch (Throwable $e) {
            $errors[] = 'Could not read the database: ' . h($e->getMessage());
        }
    }

    if (!$errors) {
        try {
            $template = is_file($envFile) ? (string) file_get_contents($envFile) : (string) file_get_contents($base . '/.env.example');
            $existingKey = preg_match('/^APP_KEY=(base64:\S+)$/m', $template, $m) ? $m[1] : '';
            $values = [
                'APP_ENV' => 'production',
                'APP_DEBUG' => 'false',
                'APP_URL' => rtrim($in['app_url'], '/'),
                'APP_KEY' => $existingKey ?: 'base64:' . base64_encode(random_bytes(32)),
                'DB_DRIVER' => 'mysql',
                'DB_HOST' => $in['db_host'],
                'DB_PORT' => $in['db_port'],
                'DB_DATABASE' => $in['db_name'],
                'DB_USERNAME' => $in['db_user'],
                'DB_PASSWORD' => $in['db_pass'],
                'MAIL_FROM_ADDRESS' => 'no-reply@' . (parse_url($in['app_url'], PHP_URL_HOST) ?: 'example.com'),
                'CRON_SECRET' => bin2hex(random_bytes(24)),
                'DEMO_MODE' => 'false',
            ];
            foreach ($values as $key => $value) {
                $line = $key . '=' . env_value($value);
                $template = preg_match('/^' . $key . '=.*$/m', $template)
                    ? preg_replace('/^' . $key . '=.*$/m', str_replace(['\\', '$'], ['\\\\', '\\$'], $line), $template)
                    : rtrim($template) . PHP_EOL . $line . PHP_EOL;
            }
            if (file_put_contents($envFile, $template) === false) {
                throw new RuntimeException('Could not write the .env file.');
            }
            @chmod($envFile, 0600);

            require $base . '/vendor/autoload.php';
            App::boot($base);
            Migrator::run();

            $email = mb_strtolower($in['admin_email']);
            $now = gmdate('Y-m-d H:i:s');
            Database::transaction(function () use ($in, $email, $now) {
                $id = Database::insert('users', [
                    'name' => $in['admin_name'],
                    'email' => $email,
                    'password_hash' => password_hash($in['admin_pass'], PASSWORD_DEFAULT),
                    'role' => 'admin',
                    'status' => 'active',
                    'session_version' => 1,
                    'email_verified_at' => $now,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                Database::insert('user_settings', ['user_id' => $id, 'preferred_language' => 'en-US', 'created_at' => $now, 'updated_at' => $now]);
            });

            file_put_contents($lock, 'Installed ' . $now . " UTC\n");
            @unlink($codeFile);
        } catch (Throwable $e) {
            $errors[] = 'Setup stopped: ' . h($e->getMessage());
        }
    }

    if (!$errors) {
        page('Done', '<div class="ok"><b>Roleprint is installed.</b></div>'
            . '<p>Sign in with <b>' . h(mb_strtolower($in['admin_email'])) . '</b> and the password you just chose.</p>'
            . '<p>This installer is now locked. For extra safety you can delete <code>public/install.php</code> in File Manager.</p>'
            . '<p>Next: set up email (SMTP) in <code>.env</code> so password-reset emails are sent, and open <b>Admin → Diagnostics</b> to test PDF and Word export.</p>'
            . '<p><a href="login"><button type="button">Go to sign in</button></a></p>');
    }
}

$err = $errors ? '<div class="err">' . implode('<br>', $errors) . '</div>' : '';
$v = fn (string $k) => h($in[$k]);

page('Install', $err . '<p>All requirements are met.</p>' . $list . '
<form method="post" autocomplete="off">
  <h2>1. Setup code</h2>
  <label for="code">Setup code</label>
  <input id="code" name="code" value="' . $v('code') . '" required>
  <p class="hint">In cPanel File Manager, open <code>storage/install-code.txt</code> inside the Roleprint folder and copy the 12-character code. This proves you own the hosting account.</p>

  <h2>2. Site address</h2>
  <label for="app_url">Site address</label>
  <input id="app_url" name="app_url" value="' . $v('app_url') . '" required>
  <p class="hint">The subdomain address, for example <code>https://roleprint.example.com</code>. Use https once SSL is active.</p>

  <h2>3. MySQL database</h2>
  <p class="hint">Create it first in cPanel → <b>MySQL Databases</b>, create a user, and add the user to the database with ALL PRIVILEGES. cPanel adds your account prefix to both names, for example <code>acct_roleprint</code>.</p>
  <div class="row"><div><label for="db_host">Host</label><input id="db_host" name="db_host" value="' . $v('db_host') . '" required></div>
  <div><label for="db_port">Port</label><input id="db_port" name="db_port" value="' . $v('db_port') . '" required></div></div>
  <label for="db_name">Database name</label><input id="db_name" name="db_name" value="' . $v('db_name') . '" required>
  <label for="db_user">Database user</label><input id="db_user" name="db_user" value="' . $v('db_user') . '" required>
  <label for="db_pass">Database password</label><input id="db_pass" name="db_pass" type="password" value="' . $v('db_pass') . '">

  <h2>4. Administrator account</h2>
  <label for="admin_name">Your name</label><input id="admin_name" name="admin_name" value="' . $v('admin_name') . '" required>
  <label for="admin_email">Email</label><input id="admin_email" name="admin_email" type="email" value="' . $v('admin_email') . '" required>
  <label for="admin_pass">Password (at least 10 characters)</label><input id="admin_pass" name="admin_pass" type="password" minlength="10" required>
  <label for="admin_pass2">Repeat password</label><input id="admin_pass2" name="admin_pass2" type="password" minlength="10" required>

  <button type="submit">Install Roleprint</button>
</form>');
