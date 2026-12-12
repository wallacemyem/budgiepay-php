<?php

declare(strict_types=1);

namespace BudgiePay;

/** An error response from the API. */
class BudgiePayException extends \RuntimeException
{
    public function __construct(
        string $message,
        public readonly int $status,
        public readonly string $errorCode,
        public readonly mixed $details = null,
    ) {
        parent::__construct($message, $status);
    }
}
