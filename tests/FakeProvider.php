<?php

declare(strict_types=1);

namespace Tests;

use App\Services\AI\AIException;
use App\Services\AI\AIResult;
use App\Services\AI\Provider;

final class FakeProvider implements Provider
{
    public array $calls = [];

    /** @param array|\Throwable $response */
    public function __construct(public array|\Throwable $response)
    {
    }

    public function name(): string
    {
        return 'fake';
    }

    public function model(): string
    {
        return 'fake-model';
    }

    public function generate(string $system, string $user, array $schema, int $maxTokens): AIResult
    {
        $this->calls[] = compact('system', 'user', 'schema', 'maxTokens');
        if ($this->response instanceof \Throwable) {
            throw $this->response;
        }
        return new AIResult($this->response, 'fake-model', 100, 50);
    }
}
