<?php

declare(strict_types=1);

namespace App\Modules\Home;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Modules\Controller;
use App\Services\CountryPacks;
use App\Services\Templates;

final class HomeController extends Controller
{
    public function index(Request $request): Response
    {
        return $this->view('home/landing', [
            'title' => app_name() . ' — ' . config('app.tagline'),
            'templates' => Templates::all(),
            'countries' => CountryPacks::all(),
            'signedIn' => Auth::check(),
        ], 'layouts/marketing');
    }

    public function privacy(Request $request): Response
    {
        return $this->view('home/privacy', ['title' => 'Privacy policy'] + self::legal(), 'layouts/marketing');
    }

    public function terms(Request $request): Response
    {
        return $this->view('home/terms', ['title' => 'Terms of use'] + self::legal(), 'layouts/marketing');
    }

    public function help(Request $request): Response
    {
        return $this->view('home/help', ['title' => 'Help'] + self::legal(), Auth::check() ? 'layouts/app' : 'layouts/marketing');
    }

    private static function legal(): array
    {
        $email = (string) config('app.support_email');
        return [
            'operator' => (string) config('app.operator_name') ?: 'the operator of ' . app_name(),
            'operatorShort' => (string) config('app.operator_name') ?: 'we',
            'contact' => $email !== '' ? '<a href="mailto:' . e($email) . '">' . e($email) . '</a>' : 'the contact address published on this website',
            'updated' => (string) config('app.legal_updated'),
            'jurisdiction' => (string) config('app.legal_jurisdiction'),
            'hostingLocation' => (string) config('app.hosting_location'),
            'needsSetup' => Auth::isAdmin() && (config('app.operator_name') === '' || $email === '' || config('app.legal_jurisdiction') === ''),
            'nav' => 'help',
        ];
    }

    /** Lightweight health probe for monitoring (no sensitive details). */
    public function health(Request $request): Response
    {
        try {
            Database::value('SELECT 1');
            return Response::json(['status' => 'ok']);
        } catch (\Throwable) {
            return Response::json(['status' => 'degraded'], 503);
        }
    }

    /** URL cron for hosts that only support "wget/curl a URL" cron jobs: GET /cron/{CRON_SECRET}. */
    public function cron(Request $request, string $key): Response
    {
        $secret = (string) config('app.cron_secret');
        if (strlen($secret) < 24 || !hash_equals($secret, $key)) {
            \App\Core\RateLimiter::enforce('cron-miss:' . $request->ip(), 10, 3600);
            throw new \App\Core\HttpException(404);
        }
        \App\Core\RateLimiter::enforce('cron-run', 6, 3600);
        $s = \App\Services\Maintenance::run();
        return new Response('OK ' . $s['uploads_deleted'] . ' uploads removed' . ($s['backup'] ? ', backup ' . $s['backup'] : '') . "\n", 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }
}
