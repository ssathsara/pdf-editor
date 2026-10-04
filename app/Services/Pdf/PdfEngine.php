<?php

namespace App\Services\Pdf;

/**
 * All PDF byte manipulation goes through this interface. Implementations
 * operate on local file paths; callers handle storage and temp files.
 * Coordinates are PDF points, top-left origin of the displayed page.
 */
interface PdfEngine
{
    public function inspect(string $path): PdfInfo;

    /** @return array<int, string> page number => text */
    public function extractText(string $path): array;

    /** @param list<string> $paths */
    public function merge(array $paths, string $output): void;

    /** @param list<int> $pages 1-based, in output order */
    public function extractPages(string $path, array $pages, string $output): void;

    /** @param array<int, int> $rotations page => clockwise degrees (90|180|270) */
    public function rotatePages(string $path, array $rotations, string $output): void;

    /** @param array<int, array{x: float, y: float, width: float, height: float}> $boxes page => crop box */
    public function cropPages(string $path, array $boxes, string $output): void;

    /**
     * Flatten editor objects onto the pages.
     *
     * @param  array<int, list<array>>  $objectsByPage  page => objects (see docs/PDF_EDITOR.md)
     * @param  callable(string $assetId): ?string  $assetPath  resolves an asset id to a local image file
     */
    public function applyObjects(string $path, array $objectsByPage, callable $assetPath, string $output): void;

    /**
     * @param  array{type: string, text?: string, image?: string, opacity: float, rotation: float, position: string, font_size?: int, color?: string, pages?: ?list<int>}  $options
     */
    public function watermark(string $path, array $options, string $output): void;

    /** @param list<string> $imagePaths */
    public function imagesToPdf(array $imagePaths, string $output): void;

    /** @param 'maximum'|'recommended'|'high_quality'|'lossless' $level */
    public function compress(string $path, string $level, string $output): void;

    /**
     * @param  array{print?: bool, copy?: bool, modify?: bool, extract?: bool}  $permissions
     */
    public function encrypt(string $path, string $output, ?string $userPassword, string $ownerPassword, array $permissions): void;

    /** Render one page to PNG (used by redaction, OCR and thumbnails). */
    public function rasterizePage(string $path, int $page, int $dpi, string $outputPng): void;

    /**
     * Rebuild the given pages as images (with boxes burned in) so no text or
     * vector content survives on them. Other pages are copied unchanged.
     *
     * @param  array<int, string>  $pageImages  page => local PNG already containing the redaction boxes
     */
    public function replacePagesWithImages(string $path, array $pageImages, string $output): void;

    public function canRasterize(): bool;
}
