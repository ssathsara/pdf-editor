<?php

namespace App\Jobs;

use App\Enums\VersionSource;
use App\Models\ConversionJob;
use App\Models\Document;
use App\Models\DocumentAsset;
use App\Models\User;
use App\Services\Activity\ActivityLogger;
use App\Services\Documents\EditorStateService;
use App\Services\Documents\VersionManager;
use App\Services\Onboarding\OnboardingTracker;
use App\Services\Pdf\PdfEngine;
use App\Services\Storage\DocumentStorage;
use App\Services\Storage\TemporaryFiles;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Queue\SerializesModels;
use Throwable;

/**
 * Flattens the saved editor objects onto the base version and stores the
 * result as a new immutable version. The editor objects are then cleared
 * because they are now part of the page content.
 */
class GenerateEditedPdf implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    public int $timeout = 900;

    public function __construct(public string $jobId, public string $documentId)
    {
        $this->onQueue('pdf');
    }

    /** One version-producing job per document at a time. */
    public function middleware(): array
    {
        return [(new WithoutOverlapping('doc-write:'.$this->documentId))->releaseAfter(10)->expireAfter(1200)];
    }

    public function handle(
        PdfEngine $engine,
        DocumentStorage $storage,
        EditorStateService $editor,
        VersionManager $versions,
        ActivityLogger $activity,
        OnboardingTracker $onboarding,
    ): void {
        $job = ConversionJob::findOrFail($this->jobId);
        $job->markRunning();
        $document = Document::findOrFail($job->input['document_id']);
        $user = User::find($job->user_id);
        $base = $document->currentVersion;

        if ($base === null || $base->getKey() !== ($job->input['base_version_id'] ?? null)) {
            $job->markFailed(__('errors.editor_conflict'));

            return;
        }

        $temp = new TemporaryFiles;
        try {
            $source = $storage->toLocalTemp($base, $temp);
            $objects = $editor->objectsByPage($document, $base->getKey());
            $assets = DocumentAsset::query()->where('document_id', $document->id)->get()->keyBy('id');
            $assetPaths = [];
            $resolve = function (string $assetId) use ($assets, $storage, $temp, &$assetPaths): ?string {
                if (! isset($assetPaths[$assetId]) && $assets->has($assetId)) {
                    $assetPaths[$assetId] = $storage->toLocalTemp($assets[$assetId], $temp);
                }

                return $assetPaths[$assetId] ?? null;
            };

            $output = $temp->path('pdf');
            $engine->applyObjects($source, $objects, $resolve, $output);

            $version = $versions->createFromLocalFile(
                $document, $output, VersionSource::Edit, $user,
                $job->input['change_summary'] ?? __('documents.edited_in_editor'),
                'application/pdf', 'pdf',
            );
            $editor->clear($document);

            $activity->document('document.edited', $document, $user, ['version' => $version->version_number, 'objects' => array_sum(array_map('count', $objects))]);
            $onboarding->mark($user, 'editor');
            $job->markCompleted(['document_ids' => [$document->id], 'version_ids' => [$version->id]]);
        } finally {
            $temp->cleanup();
        }
    }

    public function failed(Throwable $e): void
    {
        ConversionJob::find($this->jobId)?->markFailed($e instanceof \App\Exceptions\DomainException ? $e->getMessage() : __('errors.processing_failed'));
    }
}
