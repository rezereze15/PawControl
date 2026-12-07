<?php

namespace App\Services;

use RuntimeException;

/**
 * Why a Gemini call gave no usable answer, as one of the REASONS below, so the page can
 * say what happened without showing Google's raw error.
 */
final class GeminiException extends RuntimeException
{
    /** No GEMINI_API_KEY in .env. */
    public const NOT_CONFIGURED = 'not_configured';

    /** The free tier's limit was reached (HTTP 429): try again later. */
    public const BUSY = 'busy';

    /** Anything else: network error, bad key, blocked or unreadable answer. */
    public const FAILED = 'failed';

    public function __construct(public readonly string $reason, string $message = '')
    {
        parent::__construct($message !== '' ? $message : $reason);
    }
}
