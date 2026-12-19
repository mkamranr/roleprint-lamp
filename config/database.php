<?php

return [
    'driver' => env('DB_DRIVER', 'mysql'),       // mysql | sqlite
    'host' => env('DB_HOST', '127.0.0.1'),
    'port' => (int) env('DB_PORT', 3306),
    'database' => env('DB_DATABASE', 'roleprint'), // for sqlite: path relative to the app root
    'username' => env('DB_USERNAME', ''),
    'password' => env('DB_PASSWORD', ''),
];
