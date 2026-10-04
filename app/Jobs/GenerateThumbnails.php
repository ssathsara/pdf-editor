<?php

namespace App\Jobs;

use App\Models\Document;
use App\Models\DocumentPage;
use App\Models\DocumentVersion;
use App\Services\Pdf\PdfEngine;
use App\Services\Storage\DocumentStorage;
use App\Services\Storage\TemporaryFiles;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Renders small JPEG thumbnails server-side (needs Ghostscript or poppler).
 * Without a rasterizer the SPA renders thumbnails client-side with PDF.js.
 */
class GenerateThumbnails implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    public int $timeout = 600;

    /** Only the first pages get server thumbnails; the viewer renders the rest lazily. */
    private const MAX_PAGES = 50;

    public function __construct(public string $documentId, public string $versionId)
    {
        $this->onQueue('pdf');
    }

    public function handle(PdfEngine $engine, DocumentStorage $storage): void
    {
        $document = Document::find($this->documentId);
        $version = DocumentVersion::find($this->versionId);
        if ($document === null || $version === null || ! $engine->canRasterize()) {
            return;
        }

        $temp = new TemporaryFiles;
        try {
            $local = $storage->toLocalTemp($version, $temp);
            $pages = DocumentPage::query()->where('document_version_id', $version->getKey())
                ->orderBy('page_number')->limit(self::MAX_PAGES)->get();

            foreach ($pages as $page) {
                $png = $temp->path('png');
                $engine->rasterizePage($local, $page->page_number, 36, $png);
                $jpeg = $this->toJpeg($png, $temp);
                $path = $storage->thumbnailPath($document, $version->getKey(), $page->page_number);
                $storage->putFile($path, $jpeg);
                $page->forceFill(['thumbnail_path' => $path])->save();
            }
        } finally {
            $temp->cleanup();
        }
    }

    private function toJpeg(string $png, TemporaryFiles $temp): string
    {
        $image = imagecreatefrompng($png);
        $out = $temp->path('jpg');
        imagejpeg($image, $out, 72);
        imagedestroy($image);

        return $out;
    }
}
