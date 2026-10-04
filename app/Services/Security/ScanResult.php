<?php

namespace App\Services\Security;

final readonly class ScanResult
{
    public function __construct(
        public bool $clean,
        public bool $scanned,
        public ?string $signature = null,
    ) {}

    public static function clean(): self
    {
        return new self(true, true);
    }

    public static function notScanned(): self
    {
        return new self(true, false);
    }

    public static function infected(string $signature): self
    {
        return new self(false, true, $signature);
    }
}
