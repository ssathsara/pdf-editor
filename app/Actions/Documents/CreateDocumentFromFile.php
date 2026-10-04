<?php

namespace App\Actions\Documents;

use App\Enums\DocumentStatus;
use App\Enums\VersionSource;
use App\Events\DocumentUploaded;
use App\Exceptions\DomainException;
use App\Models\Document;
use App\Models\Folder;
use App\Models\Organization;
use App\Models\User;
use App\Services\Activity\ActivityLogger;
use App\Services\Billing\EntitlementService;
use App\Services\Billing\Limit;
use App\Services\Documents\VersionManager;
use App\Services\Security\MalwareScanner;
use App\Services\Uploads\FileInspector;
use Illuminate\Support\Facades\DB;

/**
 * The upload pipeline shared by direct uploads, chunked uploads, inbound
 * email, cloud imports and tool outputs:
 * inspect (magic bytes) → duplicate check → malware scan → quota → store
 * as version 1 → queue processing.
 */
class CreateDocumentFromFile
{
    public function __construct(
        private readonly FileInspector $inspector,
        private readonly MalwareScanner $scanner,
        private readonly EntitlementService $entitlements,
        private readonly VersionManager $versions,
        private readonly ActivityLogger $activity,
    ) {}

    public function handle(
        User $user,
        Organization $organization,
        string $localPath,
        string $originalName,
        ?Folder $folder = null,
        ?string $title = null,
        VersionSource $source = VersionSource::Upload,
        bool $allowDuplicate = false,
        array $metadata = [],
    ): Document {
        $file = $this->inspector->inspect($localPath, $originalName);

        if (! $allowDuplicate && config('docspace.uploads.detect_duplicates')) {
            $existing = Document::query()
                ->where('organization_id', $organization->getKey())
                ->where('owner_id', $user->getKey())
                ->where('checksum_sha256', $file->checksum)
                ->first(['id', 'title']);
            if ($existing !== null) {
                throw new DomainException(__('errors.duplicate_document'), 409, [
                    'duplicate_of' => ['id' => $existing->id, 'title' => $existing->title],
                ]);
            }
        }

        $scan = $this->scanner->scan($localPath);
        if (! $scan->clean) {
            $this->activity->audit('upload.malware_rejected', $user, context: ['signature' => $scan->signature, 'filename' => $originalName]);
            throw new DomainException(__('errors.upload_infected'), 422);
        }

        $this->entitlements->ensure($organization, Limit::Documents);
        $this->entitlements->ensure($organization, Limit::Storage, $file->sizeBytes);

        $document = DB::transaction(fn () => Document::create([
            'organization_id' => $organization->getKey(),
            'owner_id' => $user->getKey(),
            'folder_id' => $folder?->getKey(),
            'title' => $title ?? $this->titleFrom($originalName),
            'original_filename' => mb_substr(basename($originalName), 0, 255),
            'kind' => $file->kind,
            'mime_type' => $file->mimeType,
            'extension' => $file->extension,
            'size_bytes' => $file->sizeBytes,
            'status' => DocumentStatus::Processing,
            'checksum_sha256' => $file->checksum,
            'metadata' => array_filter([...$metadata, 'malware_scanned' => $scan->scanned]),
        ]));

        try {
            $this->versions->createFromLocalFile($document, $localPath, $source, $user, null, $file->mimeType, $file->extension);
        } catch (\Throwable $e) {
            $document->forceDelete();
            throw $e;
        }

        $this->entitlements->record($organization, Limit::Documents);
        app(\App\Services\Onboarding\OnboardingTracker::class)->mark($user, 'upload');
        $this->activity->document('document.uploaded', $document, $user, [
            'filename' => $document->original_filename, 'size' => $file->sizeBytes, 'kind' => $file->kind,
        ]);
        event(new DocumentUploaded($document->fresh(), $user));

        return $document->fresh();
    }

    private function titleFrom(string $filename): string
    {
        $title = trim(pathinfo(basename($filename), PATHINFO_FILENAME));

        return mb_substr($title !== '' ? $title : 'Untitled', 0, 200);
    }
}
