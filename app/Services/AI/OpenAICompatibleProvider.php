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
        private readonly string $reasoning = 'auto',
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

    /** OpenRouter takes its own "reasoning" object, which it maps to each model's way of controlling thinking. */
    private function isOpenRouter(): bool
    {
        $host = strtolower((string) parse_url($this->baseUrl, PHP_URL_HOST));
        return $host === 'openrouter.ai' || str_ends_with($host, '.openrouter.ai');
    }

    /** OpenAI's reasoning families, which take max_completion_tokens and no temperature. */
    private function isOpenAIReasoningModel(): bool
    {
        return (bool) preg_match('/^(o\d|gpt-5)/i', basename($this->model));
    }

    /**
     * Reasoning models and other servers differ in what they accept, so a request the endpoint rejects
     * with HTTP 400 is repeated without the parameter it names: temperature, reasoning_effort,
     * max_tokens (→ max_completion_tokens), a too-large output limit, then json_schema (→ json_object → prompt only).
     */
    public function generate(string $system, string $user, array $schema, int $maxTokens): AIResult
    {
        $mode = Reasoning::normalize($this->reasoning);
        $reasoningModel = $this->isOpenAIReasoningModel();
        $o = [
            'tokenParam' => $reasoningModel ? 'max_completion_tokens' : 'max_tokens',
            'tokens' => Reasoning::maxTokens($maxTokens, $mode),
            'temperature' => $reasoningModel ? null : $this->temperature,
            // "Automatic" asks for little thinking where the endpoint lets us say so: without it some models
            // think for thousands of tokens and run past the timeout before writing the answer.
            'effort' => in_array($mode, ['low', 'medium', 'high'], true) ? $mode
                : ($reasoningModel || ($this->isOpenRouter() && $mode === 'auto') ? 'low' : ($this->isOpenRouter() ? 'off' : null)),
            'openrouter' => $this->isOpenRouter(),
            'format' => 'json_schema',
        ];
        $notes = [];
        for ($attempt = 0; ; $attempt++) {
            [$status, $body] = ($this->http)(rtrim($this->baseUrl, '/') . '/chat/completions', ['Authorization: Bearer ' . $this->apiKey, 'Content-Type: application/json'], (string) json_encode($this->payload($system, $user, $schema, $o)), $this->timeout);
            if ($status === 0) {
                throw $body === 'timeout'
                    ? new AIException("The model did not finish within the {$this->timeout}-second timeout. It may be thinking for a long time: set Reasoning / thinking to Off or Low in the AI settings, choose a faster model, or raise the timeout.", 'timeout')
                    : new AIException('Could not reach the AI provider (network or DNS error). Check the base URL, and that your host allows outbound HTTPS.', 'connection');
            }
            if ($status === 400 && $attempt < 6 && ($note = self::adjust($o, strtolower($body), $maxTokens))) {
                $notes[] = $note;
                continue;
            }
            break;
        }
        if ($status >= 400) {
            throw new AIException(match (true) {
                $status === 401, $status === 403 => 'The AI provider rejected the API key. Check the AI settings.',
                $status === 404 => 'The endpoint or model was not found. Check the base URL and model name in the AI settings.',
                $status === 429 => 'The AI provider is rate-limiting requests. Please try again in a minute.',
                $status >= 500 => 'The AI provider is temporarily unavailable. You can keep editing manually.',
                default => 'The AI provider could not process this request.',
            }, 'http_' . $status);
        }
        $json = json_decode($body, true);
        $choice = $json['choices'][0] ?? null;
        $msg = $choice['message'] ?? [];
        $content = (string) ($msg['content'] ?? '');
        $reasoningTokens = $json['usage']['completion_tokens_details']['reasoning_tokens'] ?? null;
        $reasoned = !empty($msg['reasoning_content']) || !empty($msg['reasoning']) || (int) $reasoningTokens > 0 || preg_match('/<(think|thinking|reasoning)>/i', $content);
        $data = Reasoning::extractJson($content);
        if ($data === null) {
            if (($choice['finish_reason'] ?? '') === 'length') {
                throw new AIException('The AI response was cut short' . ($reasoned ? ' while the model was still thinking. Set Reasoning to a lower level in the AI settings' : '') . '. Please try again.', 'max_tokens');
            }
            throw new AIException(!empty($msg['refusal']) ? 'The AI provider declined this request.' : 'The AI response was not in the expected format.', 'bad_json');
        }
        return new AIResult($data, (string) ($json['model'] ?? $this->model), $json['usage']['prompt_tokens'] ?? null, $json['usage']['completion_tokens'] ?? null, (bool) $reasoned, $reasoningTokens !== null ? (int) $reasoningTokens : null, $notes);
    }

    private function payload(string $system, string $user, array $schema, array $o): array
    {
        $p = [
            'model' => $this->model,
            $o['tokenParam'] => $o['tokens'],
            'messages' => [['role' => 'system', 'content' => $o['format'] === 'json_schema' ? $system : $system . Reasoning::schemaInstruction($schema)], ['role' => 'user', 'content' => $user]],
        ];
        if ($o['format'] === 'json_schema') {
            $p['response_format'] = ['type' => 'json_schema', 'json_schema' => ['name' => 'result', 'strict' => true, 'schema' => $schema]];
        } elseif ($o['format'] === 'json_object') {
            $p['response_format'] = ['type' => 'json_object'];
        }
        if ($o['temperature'] !== null) {
            $p['temperature'] = $o['temperature'];
        }
        if ($o['effort'] !== null) {
            if ($o['openrouter']) {
                $p['reasoning'] = $o['effort'] === 'off' ? ['enabled' => false] : ['effort' => $o['effort']];
            } else {
                $p['reasoning_effort'] = $o['effort'];
            }
        }
        return $p;
    }

    /** Changes the request after a 400 and says what changed, or returns null when nothing is left to try. */
    private static function adjust(array &$o, string $error, int $answerTokens): ?string
    {
        if ($o['temperature'] !== null && str_contains($error, 'temperature')) {
            $o['temperature'] = null;
            return 'This model does not accept a temperature; it was left out.';
        }
        if ($o['effort'] !== null && str_contains($error, 'reasoning')) {
            $o['effort'] = null;
            return 'This model or endpoint does not accept a reasoning level; its default is used.';
        }
        if ($o['tokenParam'] === 'max_tokens' && str_contains($error, 'max_completion_tokens')) {
            $o['tokenParam'] = 'max_completion_tokens';
            return 'This is a reasoning model: the output limit is sent as max_completion_tokens.';
        }
        if ($o['tokenParam'] === 'max_completion_tokens' && str_contains($error, 'max_completion_tokens') && str_contains($error, 'max_tokens')) {
            $o['tokenParam'] = 'max_tokens';
            return 'This endpoint expects max_tokens.';
        }
        if ($o['tokens'] > $answerTokens && (str_contains($error, 'max_tokens') || str_contains($error, 'max_completion_tokens') || str_contains($error, 'maximum') || str_contains($error, 'context length'))) {
            $o['tokens'] = $answerTokens;
            return 'This model has a smaller output limit; the room left for thinking was reduced.';
        }
        if ($o['format'] === 'json_schema') {
            $o['format'] = 'json_object';
            return 'This endpoint does not support JSON schemas; JSON mode is used instead.';
        }
        if ($o['format'] === 'json_object') {
            $o['format'] = 'none';
            return 'This endpoint does not support JSON mode; JSON is requested in the prompt instead.';
        }
        return null;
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
        if ($response === false) {
            $timedOut = curl_errno($ch) === CURLE_OPERATION_TIMEDOUT;
            curl_close($ch);
            return [0, $timedOut ? 'timeout' : 'connect'];
        }
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        return [$status, (string) $response];
    }
}
