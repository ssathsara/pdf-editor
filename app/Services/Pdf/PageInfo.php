<?php

namespace App\Services\Pdf;

/**
 * Page geometry as displayed: width/height already account for the page's
 * own /Rotate, matching PDF.js' default viewport and the editor coordinate
 * contract (docs/PDF_EDITOR.md).
 */
final readonly class PageInfo
{
    public function __construct(
        public int $number,
        public float $width,
        public float $height,
        public int $rotation = 0,
    ) {}
}
