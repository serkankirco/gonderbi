<?php

namespace App\Domain\Import\Exceptions;

use RuntimeException;

class InvalidFeedItem extends RuntimeException
{
    public function __construct(
        public readonly string $errorCode,
        string $message,
        public readonly ?string $supplierSku = null,
    ) {
        parent::__construct($message);
    }
}
