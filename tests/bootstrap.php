<?php

declare(strict_types=1);

define('ROLEPRINT_TESTING', true);

require dirname(__DIR__) . '/vendor/autoload.php';

spl_autoload_register(function (string $class): void {
    if (str_starts_with($class, 'Tests\\')) {
        require __DIR__ . '/' . str_replace('\\', '/', substr($class, 6)) . '.php';
    }
});

\App\Core\App::boot(dirname(__DIR__));
\App\Core\App::setConfig('app.debug', false);
\App\Core\App::setConfig('app.url', 'http://roleprint.test');
\App\Core\App::setConfig('mail.driver', 'log');

// A clean checkout (for example in CI) has no .env, so give the suite a throwaway key.
if ((string) config('app.key') === '') {
    \App\Core\App::setConfig('app.key', 'base64:' . base64_encode(random_bytes(32)));
}
