<?php

declare(strict_types=1);

namespace App\Services\AI;

use Anthropic\Client;
use Anthropic\Core\Exceptions\APIConnectionException;
use Anthropic\Core\Exceptions\APIStatusException;
use GuzzleHttp\Client as GuzzleClient;

/**
 * Claude via the official Anthropic PHP SDK, with structured JSON output.
 *
 * Works with thinking models and older ones: the output limit leaves room for thinking, and if a
 * model rejects a newer parameter (effort, disabled thinking, server-side fallback, structured
 * output), the request is repeated without it.
 */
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
        private readonly string $reasoning = 'auto',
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

    /** Server-side refusal fallback is offered for these model families. */
    private function supportsFallbacks(): bool
    {
        return (bool) preg_match('/^claude-(fable|mythos|opus-5|sonnet-5-5)/', $this->model);
    }

    public function generate(string $system, string $user, array $schema, int $maxTokens): AIResult
    {
        $mode = Reasoning::normalize($this->reasoning);
        $opts = [
            'effort' => in_array($mode, ['low', 'medium', 'high'], true) ? $mode : 'low',
            'thinkingOff' => $mode === 'off',
            'fallbacks' => $this->supportsFallbacks(),
            'schema' => true,
        ];
        $notes = [];
        // Each step drops one newer feature that an older or different model may not accept.
        $steps = [
            'thinkingOff' => 'This model cannot turn thinking off; the lowest effort is used instead.',
            'fallbacks' => 'Server-side refusal fallback is not available for this model.',
            'effort' => 'This model does not accept an effort setting.',
            'schema' => 'This model does not support structured output; JSON is requested in the prompt instead.',
        ];
        while (true) {
            try {
                $message = $this->send($system, $user, $schema, Reasoning::maxTokens($maxTokens, $mode), $opts);
                break;
            } catch (APIStatusException $e) {
                $status = (int) ($e->status ?? 0);
                $next = $status === 400 ? self::nextStep($opts, $steps, strtolower($e->getMessage())) : null;
                if ($next === null) {
                    throw new AIException(match (true) {
                        $status === 401, $status === 403 => 'The AI provider rejected the API key. Check the AI settings.',
                        $status === 404 => 'The AI provider does not know this model name. Check the model in the AI settings.',
                        $status === 429 => 'The AI provider is rate-limiting requests. Please try again in a minute.',
                        $status >= 500 => 'The AI provider is temporarily unavailable. You can keep editing manually.',
                        default => 'The AI provider could not process this request.',
                    }, 'http_' . $status, $e);
                }
                $opts[$next] = false;
                $notes[] = $steps[$next];
            } catch (APIConnectionException $e) {
                if (preg_match('/timed? ?out|error 28/i', $e->getMessage() . ' ' . ($e->getPrevious()?->getMessage() ?? ''))) {
                    throw new AIException('The model did not finish within the timeout. It may be thinking for a long time: set Reasoning / thinking to Off or Low in the AI settings, choose a faster model, or raise the timeout.', 'timeout', $e);
                }
                throw new AIException('Could not reach the AI provider (network or DNS error). Check that your host allows outbound HTTPS to the provider.', 'connection', $e);
            }
        }

        if ($message->stopReason === 'refusal') {
            throw new AIException('The AI provider declined this request. You can keep editing manually.', 'refusal');
        }
        if ($message->stopReason === 'max_tokens') {
            throw new AIException('The AI response was cut short. If this keeps happening, set Reasoning to a lower level in the AI settings.', 'max_tokens');
        }
        $text = '';
        $reasoned = false;
        foreach ($message->content as $block) {
            if ($block->type === 'text') {
                $text .= $block->text;
            } elseif (in_array($block->type, ['thinking', 'redacted_thinking'], true)) {
                $reasoned = true;
            }
        }
        $data = Reasoning::extractJson($text);
        if ($data === null) {
            throw new AIException('The AI response was not in the expected format.', 'bad_json');
        }
        return new AIResult($data, $message->model ?: $this->model, $message->usage->inputTokens ?? null, $message->usage->outputTokens ?? null, $reasoned, null, $notes);
    }

    private function send(string $system, string $user, array $schema, int $maxTokens, array $o): object
    {
        $outputConfig = [];
        if ($o['effort']) {
            $outputConfig['effort'] = $o['effort']; // short rewriting tasks: low keeps latency and cost down
        }
        if ($o['schema']) {
            $outputConfig['format'] = ['type' => 'json_schema', 'schema' => $schema];
        }
        return $this->client->beta->messages->create(
            model: $this->model,
            maxTokens: $maxTokens,
            system: $o['schema'] ? $system : $system . Reasoning::schemaInstruction($schema),
            messages: [['role' => 'user', 'content' => $user]],
            outputConfig: $outputConfig ?: null,
            thinking: $o['thinkingOff'] ? ['type' => 'disabled'] : null,
            // If a safety classifier declines, let the API retry on a suitable fallback model.
            fallbacks: $o['fallbacks'] ? 'default' : null,
            betas: $o['fallbacks'] ? ['server-side-fallback-2026-07-01'] : null,
        );
    }

    /** Which feature to drop after a 400: the one the error names, else the newest still in use. */
    private static function nextStep(array $opts, array $steps, string $error): ?string
    {
        $hints = ['thinkingOff' => ['thinking', 'disabled'], 'fallbacks' => ['fallback'], 'effort' => ['effort'], 'schema' => ['output_config', 'format', 'schema', 'json']];
        foreach ($hints as $k => $words) {
            if ($opts[$k]) {
                foreach ($words as $w) {
                    if (str_contains($error, $w)) {
                        return $k;
                    }
                }
            }
        }
        foreach (array_keys($steps) as $k) {
            if ($opts[$k]) {
                return $k;
            }
        }
        return null;
    }
}
