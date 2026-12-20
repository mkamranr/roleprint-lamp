<?php

declare(strict_types=1);

namespace App\Services\AI;

use App\Core\Crypto;
use App\Core\Database;
use App\Core\ValidationException;

/** Saves provider configuration. API keys are encrypted at rest and never sent back to the browser. */
final class ProviderSettings
{
    public const PROVIDERS = ['anthropic' => 'Anthropic (Claude)', 'openai-compatible' => 'OpenAI or OpenAI-compatible endpoint'];

    public static function save(string $scope, ?int $uid, array $in, bool $trusted): void
    {
        $provider = (string) ($in['provider'] ?? '');
        if (!isset(self::PROVIDERS[$provider])) {
            throw new ValidationException(['provider' => ['Choose a provider.']]);
        }
        $existing = $scope === 'global' ? AIService::globalSettings() : AIService::userSettings((int) $uid);
        $baseUrl = trim((string) ($in['base_url'] ?? ''));
        $model = trim((string) ($in['model'] ?? ''));
        $key = trim((string) ($in['api_key'] ?? ''));
        $errors = [];

        if ($provider === 'anthropic') {
            $model = $model ?: AnthropicProvider::DEFAULT_MODEL;
            $baseUrl = $trusted ? $baseUrl : ''; // users always use the official endpoint
        } else {
            $baseUrl = $baseUrl ?: 'https://api.openai.com/v1';
            if ($model === '') {
                $errors['model'] = ['Enter the model name your endpoint expects.'];
            }
        }
        if ($baseUrl !== '') {
            $err = self::checkUrl($baseUrl, $trusted);
            if ($err) {
                $errors['base_url'] = [$err];
            }
        }
        if (!preg_match('/^[A-Za-z0-9._:\/-]{1,120}$/', $model)) {
            $errors['model'] ??= ['Model names may contain letters, numbers, dots, dashes, colons and slashes.'];
        }
        if ($key === '' && !($existing && $existing['encrypted_api_key'] && $existing['provider'] === $provider)) {
            $errors['api_key'] = ['Enter an API key.'];
        }
        if (mb_strlen($key) > 500) {
            $errors['api_key'] = ['That key is too long.'];
        }
        if ($errors) {
            throw new ValidationException($errors);
        }

        $opts = [];
        $opts['timeout'] = max(5, min(300, (int) ($in['timeout'] ?? config('ai.timeout'))));
        $opts['reasoning'] = Reasoning::normalize($in['reasoning'] ?? 'auto');
        if ($scope === 'global') {
            $opts['daily_limit'] = max(0, min(10000, (int) ($in['daily_limit'] ?? config('ai.daily_limit_hosted'))));
        }
        if ($provider === 'openai-compatible' && isset($in['temperature']) && $in['temperature'] !== '') {
            $opts['temperature'] = max(0, min(2, (float) $in['temperature']));
        }
        $row = [
            'provider' => $provider,
            'base_url' => $baseUrl ?: null,
            'model' => $model,
            'settings_json' => json_encode($opts),
            'is_enabled' => !empty($in['is_enabled']) ? 1 : 0,
            'updated_at' => now(),
        ];
        if ($key !== '') {
            $row['encrypted_api_key'] = Crypto::encrypt($key);
        }
        if ($existing) {
            Database::update('ai_provider_settings', $row, ['id' => $existing['id']]);
        } else {
            Database::insert('ai_provider_settings', $row + ['scope' => $scope, 'user_id' => $uid, 'created_at' => now()]);
        }
    }

    /** Admins may point at private endpoints (e.g. a self-hosted gateway); users may only use public HTTPS hosts. */
    public static function checkUrl(string $url, bool $trusted): ?string
    {
        $parts = parse_url($url);
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = (string) ($parts['host'] ?? '');
        if (!$host || !in_array($scheme, ['https', 'http'], true) || isset($parts['user']) || isset($parts['query']) || isset($parts['fragment'])) {
            return 'Enter a base URL such as https://api.example.com/v1';
        }
        if ($trusted) {
            return null;
        }
        if ($scheme !== 'https') {
            return 'The endpoint must use HTTPS.';
        }
        $ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : (gethostbynamel($host) ?: []);
        if (!$ips) {
            return 'That host name could not be resolved.';
        }
        foreach ($ips as $ip) {
            if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                return 'Private or internal network addresses are not allowed.';
            }
        }
        return null;
    }

    /** Safe view of a settings row for templates. */
    public static function view(?array $row): array
    {
        if (!$row) {
            return ['provider' => 'anthropic', 'base_url' => '', 'model' => AnthropicProvider::DEFAULT_MODEL, 'key_mask' => '', 'is_enabled' => 1, 'opts' => [], 'exists' => false];
        }
        $key = $row['encrypted_api_key'] ? Crypto::decrypt($row['encrypted_api_key']) : null;
        return ['provider' => $row['provider'], 'base_url' => (string) $row['base_url'], 'model' => (string) $row['model'], 'key_mask' => $row['encrypted_api_key'] ? ($key ? Crypto::mask($key) : 'saved, but cannot be decrypted (APP_KEY changed?)') : '', 'is_enabled' => (int) $row['is_enabled'], 'opts' => json_decode((string) $row['settings_json'], true) ?: [], 'exists' => true];
    }
}
