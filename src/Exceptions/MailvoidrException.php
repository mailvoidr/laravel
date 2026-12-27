<?php

namespace Mailvoidr\Laravel\Exceptions;

use Exception;
use Mailvoidr\Laravel\DTO\BatchEmailResult;

class MailvoidrException extends Exception
{
    /**
     * @param  array<string, array<int, string>|string>  $errors
     * @param  list<BatchEmailResult>  $results  Why each email was refused, when a batch had none accepted.
     */
    public function __construct(
        string $message,
        public readonly int $statusCode = 0,
        public readonly array $errors = [],
        ?\Throwable $previous = null,
        public readonly array $results = [],
    ) {
        parent::__construct($message, $statusCode, $previous);
    }
}
