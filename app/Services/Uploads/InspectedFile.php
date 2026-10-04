<?php

namespace App\Services\Uploads;

final readonly class InspectedFile
{
    public function __construct(
        public string $kind,
        public string $mimeType,
        public string $extension,
        public int $sizeBytes,
        public string $checksum,
    ) {}
}
