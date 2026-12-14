<?php

namespace App\Exceptions;

class SystemRestoreFailedException extends \RuntimeException
{
    public function __construct(
        string $message,
        public readonly ?string $preRestoreFile = null,
        int $code = 0,
        ?\Throwable $previous = null
    ) {
        parent::__construct($message, $code, $previous);
    }
}
