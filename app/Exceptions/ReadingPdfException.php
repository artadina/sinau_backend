<?php

namespace App\Exceptions;

use RuntimeException;

// FR-L39, AC-69: carry localized bounded-render errors to the API response.
class ReadingPdfException extends RuntimeException
{
    public function __construct(
        public readonly int $status,
        public readonly string $errorCode,
        string $message,
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }
}
