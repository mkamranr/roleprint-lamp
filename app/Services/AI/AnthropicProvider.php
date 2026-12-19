<?php

declare(strict_types=1);

namespace App\Services\AI;

use Anthropic\Client;
use Anthropic\Core\Exceptions\APIConnectionException;
use Anthropic\Core\Exceptions\APIStatusException;
use GuzzleHttp\Client as GuzzleClient;

/** Claude via the official Anthropic PHP SDK, with structured JSON output. */
final class AnthropicProvider implements Provider
{
    public const DEFAULT_MODEL = 'claude-opus-5-5';

    private Client $client;

    public function __construct(
        string $apiKey,
        private readonly string $model = self::DEFAULT_MODEL,
        int $timeout = 60,
        ?string $baseUrl = null,
        ?GuzzleClient $transporter = null,
    ) {
        $this->client = new Client(
            apiKey: $apiKey,
            // Explicit, so a stray ANTHROPIC_BASE_URL in the host environment can't redirect requests (and the key).
            baseUrl: $baseUrl ?: 'https://api.anthropic.com',
            requestOptions: ['transporter' => $transporter ?? new GuzzleClient(['timeout' => $timeout, 'connect_timeout' => 10]), 'maxRetries' => 1],
        );
    }

    public function name(): string
    {
        return 'anthropic';
    }

    public function model(): string
    {
        return $this->model;
    }

    public function generate(string $system, string $user, array $schema, int $maxTokens): AIResult
    {
        try {
            $message = $this->client->beta->messages->create(
                model: $this->model,
                maxTokens: $maxTokens,
                system: $system,
                messages: [['role' => 'user', 'content' => $user]],
                // Short rewriting tasks: low effort keeps latency and cost down.
                outputConfig: ['effort' => 'low', 'format' => ['type' => 'json_schema', 'schema' => $schema]],
                // If a safety classifier declines, let the API retry on a suitable fallback model.
                fallbacks: 'default',
                betas: ['server-side-fallback-2026-07-01'],
            );
        } catch (APIStatusException $e) {
            $status = (int) ($e->status ?? 0);
            throw new AIException(match (true) {
                $status === 401, $status === 403 => 'The AI provider rejected the API key. Check the AI settings.',
                $status === 429 => 'The AI provider is rate-limiting requests. Please try again in a minute.',
                $status >= 500 => 'The AI provider is temporarily unavailable. You can keep editing manually.',
                default => 'The AI provider could not process this request.',
            }, 'http_' . $status, $e);
        } catch (APIConnectionException $e) {
            throw new AIException('Could not reach the AI provider (timeout or network). You can keep editing manually.', 'connection', $e);
        }

        if ($message->stopReason === 'refusal') {
            throw new AIException('The AI provider declined this request. You can keep editing manually.', 'refusal');
        }
        if ($message->stopReason === 'max_tokens') {
            throw new AIException('The AI response was cut short. Please try again.', 'max_tokens');
        }
        $text = '';
        foreach ($message->content as $block) {
            if ($block->type === 'text') {
                $text .= $block->text;
            }
        }
        $data = json_decode($text, true);
        if (!is_array($data)) {
            throw new AIException('The AI response was not in the expected format.', 'bad_json');
        }
        return new AIResult($data, $message->model ?: $this->model, $message->usage->inputTokens ?? null, $message->usage->outputTokens ?? null);
    }
}
