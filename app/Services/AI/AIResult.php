<?php

declare(strict_types=1);

namespace App\Services\AI;

final class AIResult
{
    /**
     * @param ?int $reasoningTokens tokens the model spent thinking, when the provider reports them
     * @param list<string> $notes adjustments made to get an answer (shown by the connection test)
     */
    public function __construct(
        public readonly array $data,
        public readonly string $model,
        public readonly ?int $inputTokens = null,
        public readonly ?int $outputTokens = null,
        public readonly bool $reasoned = false,
        public readonly ?int $reasoningTokens = null,
        public readonly array $notes = [],
    ) {
    }
}
