<?php

namespace App\Jobs;

use App\Enums\DocumentStatus;
use App\Events\DocumentProcessed;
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
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Post-upload/-edit processing for one version: page geometry, text
 * extraction (feeds search and AI), OCR detection and thumbnails.
 * Fires DocumentProcessed so AI indexing / notifications can follow.
 */
class ProcessDocument implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout = 600;

    public array $backoff = [10, 60, 180];

    public function __construct(public string $documentId, public string $versionId)
    {
        $this->onQueue('pdf');
    }

    public function middleware(): array
    {
        return [(new WithoutOverlapping($this->versionId))->expireAfter(900)];
    }

    public function handle(PdfEngine $engine, DocumentStorage $storage): void
    {
        $document = Document::withTrashed()->find($this->documentId);
        $version = DocumentVersion::find($this->versionId);
        if ($document === null || $version === null) {
            return;
        }

        $temp = new TemporaryFiles;
        try {
            $local = $storage->toLocalTemp($version, $temp);
            $pages = match ($document->kind) {
                'pdf' => $this->pdfPages($engine, $local),
                'image' => $this->imagePages($local),
                default => [], // Office files: previewed after conversion (ConvertDocument).
            };

            DB::transaction(function () use ($document, $version, $pages) {
                DocumentPage::query()->where('document_version_id', $version->getKey())->delete();
                foreach ($pages as $page) {
                    DocumentPage::create([
                        'document_id' => $document->getKey(),
                        'document_version_id' => $version->getKey(),
                        ...$page,
                    ]);
                }

                $textChars = array_sum(array_map(fn ($p) => mb_strlen((string) ($p['text'] ?? '')), $pages));
                $version->forceFill(['page_count' => count($pages) ?: null])->save();

                // Only move the document forward if this is still its current version.
                if ($document->current_version_id === $version->getKey()) {
                    $document->forceFill([
                        'page_count' => count($pages) ?: null,
                        'status' => DocumentStatus::Ready,
                        'processing_error' => null,
                        'needs_ocr' => in_array($document->kind, ['pdf', 'image'], true) && count($pages) > 0 && $textChars < 20 * count($pages),
                    ])->save();
                }
            });

            if ($engine->canRasterize() && $document->kind === 'pdf') {
                GenerateThumbnails::dispatch($document->getKey(), $version->getKey());
            }

            event(new DocumentProcessed($document->fresh(), $version));
        } finally {
            $temp->cleanup();
        }
    }

    public function failed(Throwable $e): void
    {
        Log::warning('Document processing failed', ['document_id' => $this->documentId, 'version_id' => $this->versionId, 'error' => $e->getMessage()]);

        Document::withTrashed()->whereKey($this->documentId)
            ->where('current_version_id', $this->versionId)
            ->update([
                'status' => DocumentStatus::Failed,
                'processing_error' => mb_substr($e instanceof \App\Exceptions\DomainException ? $e->getMessage() : __('errors.processing_failed'), 0, 500),
            ]);
    }

    private function pdfPages(PdfEngine $engine, string $path): array
    {
        $info = $engine->inspect($path);
        $text = $engine->extractText($path);

        return array_map(fn ($page) => [
            'page_number' => $page->number,
            'width_pt' => $page->width,
            'height_pt' => $page->height,
            'rotation' => $page->rotation,
            'text' => ($text[$page->number] ?? '') !== '' ? $text[$page->number] : null,
            'text_source' => ($text[$page->number] ?? '') !== '' ? 'native' : null,
        ], $info->pages);
    }

    private function imagePages(string $path): array
    {
        $size = @getimagesize($path);

        return [[
            'page_number' => 1,
            // Images are laid out at 72 dpi (1 px = 1 pt) in the viewer/editor.
            'width_pt' => $size ? $size[0] : 0,
            'height_pt' => $size ? $size[1] : 0,
            'rotation' => 0,
            'text' => null,
            'text_source' => null,
        ]];
    }
}
