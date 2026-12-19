<?php

declare(strict_types=1);

use App\Core\App;
use App\Core\Csrf;
use App\Core\Session;

/** Escape for HTML output. */
function e(mixed $value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function config(string $key, mixed $default = null): mixed
{
    return App::config($key, $default);
}

function env(string $key, mixed $default = null): mixed
{
    $value = $_ENV[$key] ?? getenv($key);
    if ($value === false || $value === null) {
        return $default;
    }
    return match (strtolower((string) $value)) {
        'true' => true,
        'false' => false,
        'null' => null,
        default => $value,
    };
}

function base_path(string $path = ''): string
{
    return App::basePath() . ($path !== '' ? '/' . ltrim($path, '/') : '');
}

function storage_path(string $path = ''): string
{
    return base_path('storage' . ($path !== '' ? '/' . ltrim($path, '/') : ''));
}

/** Root-relative URL (respects a sub-directory install). Works whatever host name the visitor used. */
function url(string $path = '', array $query = []): string
{
    $base = rtrim((string) parse_url((string) config('app.url', ''), PHP_URL_PATH), '/');
    $url = $base . '/' . ltrim($path, '/');
    return $query ? $url . '?' . http_build_query($query) : $url;
}

/** Absolute URL for links that leave the site (emails). */
function absolute_url(string $path = '', array $query = []): string
{
    $origin = preg_replace('#^(https?://[^/]+).*$#', '$1', rtrim((string) config('app.url', ''), '/'));
    return $origin . url($path, $query);
}

/** App-relative path + query of a same-site referer (for "back" redirects), or null. Never follows another host. */
function safe_referer(?string $ref): ?string
{
    if (!$ref) {
        return null;
    }
    $host = parse_url($ref, PHP_URL_HOST);
    $allowed = [strtolower((string) parse_url('http://' . ($_SERVER['HTTP_HOST'] ?? ''), PHP_URL_HOST)), strtolower((string) parse_url((string) config('app.url'), PHP_URL_HOST))];
    if ($host !== null && !in_array(strtolower($host), $allowed, true)) {
        return null;
    }
    $path = '/' . ltrim((string) (parse_url($ref, PHP_URL_PATH) ?: '/'), '/');
    $base = rtrim((string) parse_url((string) config('app.url', ''), PHP_URL_PATH), '/');
    if ($base !== '' && str_starts_with($path, $base)) {
        $path = substr($path, strlen($base)) ?: '/';
    }
    $query = parse_url($ref, PHP_URL_QUERY);
    return $path . ($query ? '?' . $query : '');
}

function asset(string $path): string
{
    $file = base_path('public/assets/' . ltrim($path, '/'));
    $version = is_file($file) ? substr((string) filemtime($file), -6) : '1';
    return url('assets/' . ltrim($path, '/')) . '?v=' . $version;
}

function csrf_field(): string
{
    return '<input type="hidden" name="_token" value="' . e(Csrf::token()) . '">';
}

function method_field(string $method): string
{
    return '<input type="hidden" name="_method" value="' . e(strtoupper($method)) . '">';
}

function old(string $key, mixed $default = ''): mixed
{
    $old = Session::get('_old_input', []);
    return $old[$key] ?? $default;
}

function errors(?string $key = null): mixed
{
    $errors = Session::get('_errors', []);
    if ($key === null) {
        return $errors;
    }
    return $errors[$key][0] ?? null;
}

/** Renders a field's first validation error (or nothing). */
function field_error(string $key): string
{
    $msg = errors($key);
    return $msg ? '<div class="error" id="' . e($key) . '-error" role="alert">' . e($msg) . '</div>' : '';
}

function flash(string $key): mixed
{
    return Session::getFlash($key);
}

function now(): string
{
    return gmdate('Y-m-d H:i:s');
}

function app_name(): string
{
    return (string) config('app.name', 'Roleprint');
}

/** Format a stored Y-m or Y-m-d date for display. */
function fmt_month(?string $date, string $format = 'M Y'): string
{
    if (!$date) {
        return '';
    }
    $date = strlen($date) === 7 ? $date . '-01' : $date;
    $ts = strtotime($date);
    return $ts ? date($format, $ts) : $date;
}

function fmt_date_range(?string $start, ?string $end, bool $current = false, string $format = 'M Y'): string
{
    $s = fmt_month($start, $format);
    $e = $current ? 'Present' : fmt_month($end, $format);
    if ($s && $e) {
        return $s . ' – ' . $e;
    }
    return $s ?: $e;
}

function time_ago(?string $datetime): string
{
    if (!$datetime) {
        return '';
    }
    $diff = time() - strtotime($datetime . ' UTC');
    return match (true) {
        $diff < 60 => 'just now',
        $diff < 3600 => floor($diff / 60) . ' min ago',
        $diff < 86400 => floor($diff / 3600) . ' h ago',
        $diff < 86400 * 2 => 'yesterday',
        $diff < 86400 * 14 => floor($diff / 86400) . ' days ago',
        default => gmdate('M j, Y', strtotime($datetime . ' UTC')),
    };
}

/** Inline SVG icon (Lucide-style, stroke based). */
function icon(string $name, int $size = 18, string $class = ''): string
{
    static $paths = null;
    $paths ??= require base_path('resources/views/partials/icons.php');
    $body = $paths[$name] ?? $paths['circle'];
    return '<svg class="icon ' . e($class) . '" width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $body . '</svg>';
}

function json_out(mixed $value): string
{
    return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
}

function str_limit(string $value, int $limit = 100): string
{
    return mb_strlen($value) > $limit ? rtrim(mb_substr($value, 0, $limit - 1)) . '…' : $value;
}

/** Render a form field with isolated scope. Options: type, value, required, help, attrs, options, rows, placeholder, class, id. */
function field(string $name, string $label, array $opts = []): string
{
    return \App\Core\View::partial('field', ['name' => $name, 'label' => $label] + $opts);
}
