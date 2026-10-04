<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Base for expected business-rule failures. The message is safe to show to
 * users and is rendered in the standard API envelope with the given status.
 */
class DomainException extends RuntimeException
{
    public function __construct(string $message, protected int $status = 422, protected array $errors = [])
    {
        parent::__construct($message);
    }

    public function status(): int
    {
        return $this->status;
    }

    public function errors(): array
    {
        return $this->errors;
    }
}
