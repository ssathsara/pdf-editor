<?php

namespace App\Jobs;

use App\Models\Document;
use App\Models\DocumentAsset;
use App\Models\DocumentVersion;
use App\Services\Billing\EntitlementService;
use App\Services\Storage\DocumentStorage;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/** Permanently deletes a document, all versions, thumbnails and assets, and releases quota. */
class PurgeDocument implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 5;

    public function __construct(public string $documentId) {}

    public function handle(DocumentStorage $storage, EntitlementService $entitlements): void
    {
        $document = Document::withTrashed()->with('organization')->find($this->documentId);
        if ($document === null) {
            return;
        }

        $versions = DocumentVersion::query()->where('document_id', $document->id)->get(['id', 'disk', 'storage_path', 'size_bytes']);
        $assets = DocumentAsset::query()->where('document_id', $document->id)->get(['id', 'disk', 'storage_path', 'size_bytes']);
        $freed = (int) $versions->sum('size_bytes');

        // Break the FK to the current version before rows are cascaded.
        $document->forceFill(['current_version_id' => null])->saveQuietly();

        foreach ($versions as $version) {
            $storage->delete($version->disk, $version->storage_path);
        }
        foreach ($assets as $asset) {
            $storage->delete($asset->disk, $asset->storage_path);
        }
        $storage->deleteDirectory($storage->diskName(), sprintf('%s/documents/%s', $document->organization_id, $document->id));

        $document->forceDelete();

        if ($document->organization !== null) {
            $entitlements->adjustStorage($document->organization, -$freed);
        }
    }
}
