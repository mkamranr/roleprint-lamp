<?php

declare(strict_types=1);

namespace App\Core;

final class HttpException extends \RuntimeException
{
    public function __construct(public readonly int $status, string $message = '')
    {
        parent::__construct($message ?: match ($status) {
            403 => 'You do not have access to this page.',
            404 => 'The page you are looking for could not be found.',
            419 => 'Your session expired. Please go back, refresh the page and try again.',
            429 => 'Too many attempts. Please wait a moment and try again.',
            default => 'Something went wrong.',
        }, $status);
    }
}
