<?php

declare(strict_types=1);

namespace App\Services\AI;

final class AIResult
{
    public function __construct(
        public readonly array $data,
        public readonly string $model,
        public readonly ?int $inputTokens = null,
        public readonly ?int $outputTokens = null,
    ) {
    }
}
