<?php

namespace App\Exceptions;

class QuotaExceededException extends DomainException
{
    public function __construct(string $limit, int|float $used, int|float|null $allowed)
    {
        parent::__construct(
            __('errors.quota_exceeded', ['limit' => str_replace('_', ' ', $limit)]),
            402,
            ['limit' => $limit, 'used' => $used, 'allowed' => $allowed],
        );
    }
}
