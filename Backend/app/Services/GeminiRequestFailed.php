<?php

namespace App\Services;

use RuntimeException;
use Throwable;

/**
 * Gemini could not give a usable verdict.
 *
 * Transient failures (timeouts, network errors, 429 and 5xx responses, garbled answers) are worth retrying;
 * the others (missing or invalid key, bad request) will keep failing until the configuration is fixed.
 */
class GeminiRequestFailed extends RuntimeException
{
    public function __construct(string $message, public readonly bool $transient, ?Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }
}
