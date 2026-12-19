<?php

declare(strict_types=1);

namespace App\Modules;

use App\Core\Auth;
use App\Core\Response;
use App\Core\View;

abstract class Controller
{
    protected function view(string $view, array $data = [], ?string $layout = 'layouts/app'): Response
    {
        return Response::html(View::render($view, $data, $layout));
    }

    protected function redirect(string $to): Response
    {
        return Response::redirect($to);
    }

    protected function back(\App\Core\Request $request, string $fallback = '/dashboard'): Response
    {
        // Only follow same-site referers, and only their path (never another host).
        $ref = safe_referer($request->header('Referer'));
        return Response::redirect($ref ?? $fallback);
    }

    protected function uid(): int
    {
        return Auth::id();
    }
}
