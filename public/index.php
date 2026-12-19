<?php

declare(strict_types=1);

use App\Core\App;
use App\Core\Kernel;
use App\Core\Request;

// Built-in dev server (php -S): let it serve real static files directly.
if (PHP_SAPI === 'cli-server' && is_file(__DIR__ . parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH))) {
    return false;
}

// When the host forces everything into the web root, point this at the app directory instead.
$basePath = dirname(__DIR__);

// Fresh upload: nothing is configured yet, so send the visitor to the one-time installer.
if (!is_file($basePath . '/.env') && !is_file($basePath . '/storage/installed.lock') && is_file(__DIR__ . '/install.php')) {
    header('Location: ' . rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? '/'), '/\\') . '/install.php', true, 302);
    exit;
}

require $basePath . '/vendor/autoload.php';

App::boot($basePath);

$router = require $basePath . '/routes/web.php';
(new Kernel($router))->handle(Request::capture())->send();
