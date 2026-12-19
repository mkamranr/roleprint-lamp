<?php

declare(strict_types=1);

namespace App\Services\AI;

/** A provider or validation failure. The message is safe to show to users (no secrets, no content). */
final class AIException extends \RuntimeException
{
    public function __construct(string $message, public readonly string $reason = 'error', ?\Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }
}
