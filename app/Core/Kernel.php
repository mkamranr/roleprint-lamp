<?php

declare(strict_types=1);

namespace App\Core;

/** HTTP kernel: session, security headers, CSRF, middleware, error rendering. */
final class Kernel
{
    public function __construct(private readonly Router $router)
    {
    }

    public function handle(Request $request): Response
    {
        try {
            \App\Services\Updater::autoMigrate(); // after a manual upload: bring the database up to date once
            Session::start($request->isSecure());
            $match = $this->router->match($request->method, $request->path);
            if ($match === null) {
                throw new HttpException(404);
            }
            [$action, $params, $middleware] = $match;

            if ($this->inMaintenance($request)) {
                return $this->secure($this->maintenance($request));
            }

            if (!in_array($request->method, ['GET', 'HEAD'], true) && !in_array('no-csrf', $middleware, true)) {
                Csrf::verify($request);
            }
            if ($redirect = $this->runMiddleware($middleware, $request)) {
                return $this->secure($redirect);
            }
            [$class, $method] = $action;
            $response = (new $class())->$method($request, ...array_values($params));
            if (is_string($response)) {
                $response = Response::html($response);
            }
            return $this->secure($response);
        } catch (ValidationException $e) {
            if ($request->wantsJson()) {
                return $this->secure(Response::json(['message' => 'Please correct the highlighted fields.', 'errors' => $e->errors], 422));
            }
            $back = safe_referer($request->header('Referer')) ?? '/';
            return $this->secure(Response::redirect($back)->withErrors($e->errors)->withInput($request->all()));
        } catch (HttpException $e) {
            if ($e->status === 401) {
                return $request->wantsJson()
                    ? Response::json(['message' => $e->getMessage()], 401)
                    : Response::redirect('/login');
            }
            return $this->secure($this->error($request, $e->status, $e->getMessage()));
        } catch (\Throwable $e) {
            error_log((string) $e);
            $message = config('app.debug') ? $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine() : 'An unexpected error occurred. Your saved work is safe — please try again.';
            return $this->secure($this->error($request, 500, $message));
        }
    }

    private function runMiddleware(array $middleware, Request $request): ?Response
    {
        foreach ($middleware as $mw) {
            switch ($mw) {
                case 'auth':
                    if (!Auth::check()) {
                        Session::put('_intended', $request->method === 'GET' ? $request->path : null);
                        return $request->wantsJson() ? Response::json(['message' => 'Please sign in.'], 401) : Response::redirect('/login');
                    }
                    break;
                case 'guest':
                    if (Auth::check()) {
                        return Response::redirect('/dashboard');
                    }
                    break;
                case 'onboarded':
                    $user = Auth::user();
                    if ($user && !$user['onboarded_at']) {
                        return Response::redirect('/onboarding');
                    }
                    break;
                case 'admin':
                    if (!Auth::isAdmin()) {
                        throw new HttpException(403);
                    }
                    break;
            }
        }
        return null;
    }

    /** Paths that stay reachable in maintenance mode so admins can sign in and turn it off. */
    private const MAINTENANCE_OPEN = ['/login', '/logout', '/health', '/privacy', '/terms', '/help'];

    private function inMaintenance(Request $request): bool
    {
        if (!Flags::enabled('maintenance') || Auth::isAdmin()) {
            return false;
        }
        $path = '/' . trim($request->path, '/');
        foreach (self::MAINTENANCE_OPEN as $open) {
            if ($path === $open || str_starts_with($path, $open . '/')) {
                return false;
            }
        }
        return !str_starts_with($path, '/cron/') && !str_starts_with($path, '/assets/');
    }

    private function maintenance(Request $request): Response
    {
        $message = 'Roleprint is being updated and will be back shortly. Your data is safe.';
        if ($request->wantsJson()) {
            $res = Response::json(['message' => $message . ' Unsaved changes in this tab were not saved; please keep this tab open and try again in a few minutes.'], 503);
        } else {
            try {
                $res = Response::html(View::render('errors/maintenance', ['title' => 'Down for maintenance', 'message' => $message], 'layouts/plain'), 503);
            } catch (\Throwable) {
                $res = Response::html('<h1>Down for maintenance</h1><p>' . e($message) . '</p>', 503);
            }
        }
        $res->headers['Retry-After'] = '600';
        return $res;
    }

    private function error(Request $request, int $status, string $message): Response
    {
        if ($request->wantsJson()) {
            return Response::json(['message' => $message], $status);
        }
        try {
            $html = View::render('errors/error', ['status' => $status, 'message' => $message, 'title' => 'Error ' . $status], 'layouts/plain');
        } catch (\Throwable) {
            $html = '<h1>Error ' . $status . '</h1><p>' . e($message) . '</p>';
        }
        return Response::html($html, $status);
    }

    private function secure(Response $response): Response
    {
        $response->headers += [
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'SAMEORIGIN',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            'Permissions-Policy' => 'camera=(), microphone=(), geolocation=()',
            'Content-Security-Policy' => "default-src 'self'; script-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; font-src 'self' data:; frame-src 'self'; frame-ancestors 'self'; form-action 'self'; base-uri 'self'; object-src 'none'",
        ];
        if (!isset($response->headers['Cache-Control'])) {
            $response->headers['Cache-Control'] = 'no-store, private';
        }
        if (config('app.env') === 'production') {
            $response->headers['Strict-Transport-Security'] = 'max-age=31536000';
        }
        return $response;
    }
}
