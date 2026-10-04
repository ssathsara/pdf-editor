<?php

namespace App\Jobs;

use App\Enums\VersionSource;
use App\Exceptions\DomainException;
use App\Models\ConversionJob;
use App\Models\Document;
use App\Models\User;
use App\Services\Activity\ActivityLogger;
use App\Services\Documents\EditorStateService;
use App\Services\Documents\VersionManager;
use App\Services\Pdf\PdfEngine;
use App\Services\Storage\DocumentStorage;
use App\Services\Storage\TemporaryFiles;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

/**
 * Page management (reorder, rotate, delete) for a document. The final page
 * order and rotations are computed from the operation list, then applied in
 * one pass → one new version.
 */
class ApplyPageOperations implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    public int $timeout = 900;

    public function __construct(public string $jobId, public string $documentId)
    {
        $this->onQueue('pdf');
    }

    public function middleware(): array
    {
        return [(new \Illuminate\Queue\Middleware\WithoutOverlapping('doc-write:'.$this->documentId))->releaseAfter(10)->expireAfter(1200)];
    }

    public function handle(PdfEngine $engine, DocumentStorage $storage, VersionManager $versions, EditorStateService $editor, ActivityLogger $activity): void
    {
        $job = ConversionJob::findOrFail($this->jobId);
        $job->markRunning();
        $document = Document::findOrFail($job->input['document_id']);
        $user = User::find($job->user_id);
        $base = $document->currentVersion;

        if ($editor->hasObjects($document)) {
            throw new DomainException(__('errors.save_edits_first'), 409);
        }

        [$order, $rotations] = self::plan((int) $document->page_count, $job->input['operations'] ?? []);

        $temp = new TemporaryFiles;
        try {
            $source = $storage->toLocalTemp($base, $temp);
            $reordered = $temp->path('pdf');
            $engine->extractPages($source, $order, $reordered);

            $final = $reordered;
            if (array_filter($rotations)) {
                // Rotations are keyed by original page; map them to new positions.
                $byNewPosition = [];
                foreach ($order as $position => $original) {
                    if (! empty($rotations[$original])) {
                        $byNewPosition[$position + 1] = $rotations[$original];
                    }
                }
                $final = $temp->path('pdf');
                $engine->rotatePages($reordered, $byNewPosition, $final);
            }

            $version = $versions->createFromLocalFile($document, $final, VersionSource::Tool, $user, __('documents.pages_changed'), 'application/pdf', 'pdf');
            $activity->document('document.pages_changed', $document, $user, ['operations' => count($job->input['operations'] ?? [])]);
            $job->markCompleted(['document_ids' => [$document->id], 'version_ids' => [$version->id]]);
        } finally {
            $temp->cleanup();
        }
    }

    /**
     * Pure planning step (unit tested): returns the final order of original
     * page numbers and clockwise rotation per original page.
     *
     * @param  list<array{type: string, page?: int, angle?: int, from?: int, to?: int}>  $operations
     * @return array{0: list<int>, 1: array<int, int>}
     */
    public static function plan(int $pageCount, array $operations): array
    {
        $order = range(1, max(1, $pageCount));
        $rotations = [];

        foreach ($operations as $op) {
            switch ($op['type']) {
                case 'rotate':
                    $original = $order[$op['page'] - 1] ?? throw new DomainException(__('errors.page_out_of_range', ['page' => $op['page'], 'count' => count($order)]));
                    $rotations[$original] = ((($rotations[$original] ?? 0) + (int) $op['angle']) % 360 + 360) % 360;
                    break;
                case 'delete':
                    if (! isset($order[$op['page'] - 1])) {
                        throw new DomainException(__('errors.page_out_of_range', ['page' => $op['page'], 'count' => count($order)]));
                    }
                    array_splice($order, $op['page'] - 1, 1);
                    break;
                case 'move':
                    $moved = array_splice($order, $op['from'] - 1, 1);
                    if ($moved === []) {
                        throw new DomainException(__('errors.page_out_of_range', ['page' => $op['from'], 'count' => count($order)]));
                    }
                    array_splice($order, max(0, min(count($order), $op['to'] - 1)), 0, $moved);
                    break;
            }
        }

        if ($order === []) {
            throw new DomainException(__('errors.cannot_delete_all_pages'));
        }

        return [$order, $rotations];
    }

    public function failed(Throwable $e): void
    {
        ConversionJob::find($this->jobId)?->markFailed($e instanceof DomainException ? $e->getMessage() : __('errors.processing_failed'));
    }
}
