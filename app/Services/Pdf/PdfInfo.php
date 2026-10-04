<?php

namespace App\Services\Pdf;

final readonly class PdfInfo
{
    /**
     * @param  list<PageInfo>  $pages
     */
    public function __construct(
        public int $pageCount,
        public array $pages,
        public bool $encrypted = false,
    ) {}
}
