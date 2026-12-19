<?php

declare(strict_types=1);

namespace App\Services\AI;

/**
 * Any endpoint implementing the OpenAI chat-completions contract
 * (OpenAI itself, Azure-style gateways, self-hosted servers). Plain cURL, no extra dependency.
 */
final class OpenAICompatibleProvider implements Provider
{
    /** @var callable(string $url, array $headers, string $body, int $timeout): array{0:int,1:string} */
    private $http;

    public function __construct(
        private readonly string $baseUrl,
        private readonly string $apiKey,
        private readonly string $model,
        private readonly int $timeout = 60,
        private readonly ?float $temperature = null,
        ?callable $http = null,
    ) {
        $this->http = $http ?? [self::class, 'curl'];
    }

    public function name(): string
    {
        return 'openai-compatible';
    }

    public function model(): string
    {
        return $this->model;
    }

    public function generate(string $system, string $user, array $schema, int $maxTokens): AIResult
    {
        $payload = [
            'model' => $this->model,
            'max_tokens' => $maxTokens,
            'messages' => [['role' => 'system', 'content' => $system], ['role' => 'user', 'content' => $user]],
            'response_format' => ['type' => 'json_schema', 'json_schema' => ['name' => 'result', 'strict' => true, 'schema' => $schema]],
        ];
        if ($this->temperature !== null) {
            $payload['temperature'] = $this->temperature;
        }
        $url = rtrim($this->baseUrl, '/') . '/chat/completions';
        [$status, $body] = ($this->http)($url, ['Authorization: Bearer ' . $this->apiKey, 'Content-Type: application/json'], (string) json_encode($payload), $this->timeout);
        if ($status === 0) {
            throw new AIException('Could not reach the AI provider (timeout or network). You can keep editing manually.', 'connection');
        }
        if ($status >= 400) {
            throw new AIException(match (true) {
                $status === 401, $status === 403 => 'The AI provider rejected the API key. Check the AI settings.',
                $status === 429 => 'The AI provider is rate-limiting requests. Please try again in a minute.',
                $status >= 500 => 'The AI provider is temporarily unavailable. You can keep editing manually.',
                default => 'The AI provider could not process this request.',
            }, 'http_' . $status);
        }
        $json = json_decode($body, true);
        $choice = $json['choices'][0] ?? null;
        if (($choice['finish_reason'] ?? '') === 'length') {
            throw new AIException('The AI response was cut short. Please try again.', 'max_tokens');
        }
        $data = json_decode((string) ($choice['message']['content'] ?? ''), true);
        if (!is_array($data)) {
            throw new AIException(!empty($choice['message']['refusal']) ? 'The AI provider declined this request.' : 'The AI response was not in the expected format.', 'bad_json');
        }
        return new AIResult($data, (string) ($json['model'] ?? $this->model), $json['usage']['prompt_tokens'] ?? null, $json['usage']['completion_tokens'] ?? null);
    }

    /** @return array{0:int,1:string} */
    public static function curl(string $url, array $headers, string $body, int $timeout): array
    {
        if (!function_exists('curl_init')) {
            throw new AIException('The PHP cURL extension is required for this AI provider.', 'no_curl');
        }
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS | CURLPROTO_HTTP,
            CURLOPT_FOLLOWLOCATION => false,
        ]);
        $response = curl_exec($ch);
        $status = $response === false ? 0 : (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        return [$status, (string) $response];
    }
}
