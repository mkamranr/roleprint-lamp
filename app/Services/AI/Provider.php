<?php

declare(strict_types=1);

namespace App\Services\AI;

/**
 * Provider adapter (spec §7.2). Implementations send one request and return JSON
 * that is expected to match $schema; AIService validates it strictly afterwards.
 */
interface Provider
{
    public function name(): string;

    public function model(): string;

    /** @param array $schema JSON Schema (object, additionalProperties false) */
    public function generate(string $system, string $user, array $schema, int $maxTokens): AIResult;
}
