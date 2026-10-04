<?php

namespace App\Services\Documents;

use App\Enums\DocumentStatus;
use App\Enums\VersionSource;
use App\Events\DocumentVersionCreated;
use App\Jobs\ProcessDocument;
use App\Models\Document;
use App\Models\DocumentVersion;
use App\Models\User;
use App\Services\Billing\EntitlementService;
use App\Services\Billing\Limit;
use App\Services\Storage\DocumentStorage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The only code path that writes document bytes. Versions are immutable and
 * append-only; the original upload is never overwritten.
 */
class VersionManager
{
    public function __construct(
        private readonly DocumentStorage $storage,
        private readonly EntitlementService $entitlements,
    ) {}

    public function createFromLocalFile(
        Document $document,
        string $localPath,
        VersionSource $source,
        ?User $author,
        ?string $summary = null,
        ?string $mimeType = null,
        ?string $extension = null,
        bool $process = true,
    ): DocumentVersion {
        $size = filesize($localPath);
        $this->entitlements->ensure($document->organization, Limit::Storage, $size);

        $versionId = (string) Str::ulid();
        $extension ??= $document->extension;
        $path = $this->storage->versionPath($document, $versionId, $extension);
        $this->storage->putFile($path, $localPath);

        try {
            $version = DB::transaction(function () use ($document, $versionId, $path, $localPath, $size, $source, $author, $summary, $mimeType) {
                $number = (int) DocumentVersion::query()->where('document_id', $document->getKey())->lockForUpdate()->max('version_number') + 1;

                $version = new DocumentVersion([
                    'document_id' => $document->getKey(),
                    'version_number' => $number,
                    'disk' => $this->storage->diskName(),
                    'storage_path' => $path,
                    'mime_type' => $mimeType ?? $document->mime_type,
                    'size_bytes' => $size,
                    'checksum_sha256' => hash_file('sha256', $localPath),
                    'source' => $source,
                    'change_summary' => $summary,
                    'created_by' => $author?->getKey(),
                ]);
                $version->id = $versionId;
                $version->save();

                $document->forceFill([
                    'current_version_id' => $version->getKey(),
                    'size_bytes' => $size,
                    'mime_type' => $version->mime_type,
                    'status' => DocumentStatus::Processing,
                    'processing_error' => null,
                ])->save();

                return $version;
            });
        } catch (\Throwable $e) {
            $this->storage->delete($this->storage->diskName(), $path);
            throw $e;
        }

        $this->entitlements->record($document->organization, Limit::Storage, $size);
        event(new DocumentVersionCreated($document, $version, $author));

        if ($process) {
            ProcessDocument::dispatch($document->getKey(), $version->getKey());
        }

        return $version;
    }

    /** Restore = copy an old version into a brand-new version (history stays append-only). */
    public function restore(Document $document, DocumentVersion $version, User $author): DocumentVersion
    {
        $temp = new \App\Services\Storage\TemporaryFiles;
        try {
            $local = $this->storage->toLocalTemp($version, $temp);

            return $this->createFromLocalFile(
                $document, $local, VersionSource::Restore, $author,
                __('documents.restored_from_version', ['number' => $version->version_number]),
                $version->mime_type, pathinfo($version->storage_path, PATHINFO_EXTENSION),
            );
        } finally {
            $temp->cleanup();
        }
    }
}
