<?php

declare(strict_types=1);

namespace Tests;

use App\Core\App;
use App\Core\Auth;
use App\Core\Csrf;
use App\Core\Database;
use App\Core\Kernel;
use App\Core\Migrator;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Services\DemoSeeder;

/** Every test gets a fresh in-memory SQLite database and a fake session. */
abstract class TestCase extends \PHPUnit\Framework\TestCase
{
    private static ?\App\Core\Router $router = null;

    protected function setUp(): void
    {
        App::setConfig('database', ['driver' => 'sqlite', 'database' => ':memory:']);
        Database::setConnection(null);
        Migrator::run();
        Session::fake();
        \App\Core\Flags::reset();
        Auth::actingAs(null);
    }

    protected function user(string $email = 'a@example.com', bool $profile = true, string $role = 'user'): array
    {
        $id = DemoSeeder::createUser($email, 'password-123456', $role, 'Test ' . $email);
        if ($profile) {
            DemoSeeder::seedProfile($id);
        }
        return Database::first('SELECT * FROM users WHERE id = ?', [$id]);
    }

    /** Runs a request through the real kernel. POST requests get a valid CSRF token unless $csrf is false. */
    protected function call(string $method, string $path, array $data = [], ?array $as = null, bool $csrf = true, ?array $json = null): Response
    {
        Auth::actingAs($as);
        if ($method !== 'GET' && $csrf && $json === null) {
            $data['_token'] = Csrf::token();
        }
        [$p, $q] = array_pad(explode('?', $path, 2), 2, '');
        parse_str($q, $query);
        $server = ['REQUEST_METHOD' => $method, 'REMOTE_ADDR' => '127.0.0.1', 'HTTP_HOST' => 'roleprint.test'];
        if ($json !== null) {
            $server['CONTENT_TYPE'] = 'application/json';
            $server['HTTP_ACCEPT'] = 'application/json';
            if ($csrf) {
                $server['HTTP_X_CSRF_TOKEN'] = Csrf::token();
            }
        }
        $request = new Request($method, $p, $method === 'GET' ? array_merge($query, $data) : $query, $method === 'GET' ? [] : $data, [], $server, $json !== null ? json_encode($json) : '');
        self::$router ??= require dirname(__DIR__) . '/routes/web.php';
        $response = (new Kernel(self::$router))->handle($request);
        Auth::actingAs(null);
        return $response;
    }
}
