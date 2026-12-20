<?php

declare(strict_types=1);

namespace App\Services\AI;

/**
 * The "Reasoning / thinking" setting, and helpers shared by the providers so that reasoning models
 * (Claude with thinking, OpenAI o-series / GPT-5, DeepSeek-R1, Qwen and similar) work as well as plain ones.
 */
final class Reasoning
{
    public const OPTIONS = [
        'auto' => 'Automatic (recommended)',
        'off' => 'Off / as little as possible',
        'low' => 'On — low',
        'medium' => 'On — medium',
        'high' => 'On — high (slowest)',
    ];

    public static function normalize(mixed $v): string
    {
        return is_string($v) && isset(self::OPTIONS[$v]) ? $v : 'auto';
    }

    /**
     * Thinking tokens count towards the output limit, so the limit is raised to leave room for the answer.
     * You pay only for tokens actually used.
     */
    public static function maxTokens(int $answerTokens, string $mode): int
    {
        return $answerTokens + ['auto' => 6000, 'off' => 2000, 'low' => 4000, 'medium' => 10000, 'high' => 20000][$mode];
    }

    /**
     * The JSON object in a model's reply, tolerating what reasoning and older models add around it:
     * <think>…</think> blocks, Markdown code fences or a sentence before the JSON.
     */
    public static function extractJson(string $text): ?array
    {
        $text = trim(preg_replace('/<(think|thinking|reasoning)>.*?<\/\1>/is', '', $text) ?? $text);
        $text = preg_replace('/^.*?<\/(think|thinking|reasoning)>/is', '', $text) ?? $text; // opening tag cut off by the server
        $data = json_decode(trim($text), true);
        if (is_array($data)) {
            return $data;
        }
        if (preg_match('/```(?:json)?\s*(\{.*\})\s*```/is', $text, $m)) {
            $data = json_decode($m[1], true);
            if (is_array($data)) {
                return $data;
            }
        }
        $start = strpos($text, '{');
        $end = strrpos($text, '}');
        if ($start !== false && $end > $start) {
            $data = json_decode(substr($text, $start, $end - $start + 1), true);
            if (is_array($data)) {
                return $data;
            }
        }
        return null;
    }

    /** Instruction used when an endpoint cannot enforce a JSON schema itself. */
    public static function schemaInstruction(array $schema): string
    {
        return "\n\nReply with one JSON object only, no other text, matching this JSON Schema:\n" . json_encode($schema, JSON_UNESCAPED_SLASHES);
    }
}
