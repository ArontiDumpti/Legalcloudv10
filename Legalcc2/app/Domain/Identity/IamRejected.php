<?php

namespace App\Domain\Identity;

final class IamRejected extends \RuntimeException
{
    public function __construct(
        public readonly int $status,
        string $message,
        public readonly string $errorCode = 'identity_error',
    ) {
        parent::__construct($message);
    }
}
