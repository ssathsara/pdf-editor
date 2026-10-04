<?php

namespace App\Actions\Documents;

use App\Jobs\PurgeDocument;
use App\Models\Document;
use App\Models\User;
use App\Services\Activity\ActivityLogger;

/** Trash → restore → purge. Purging removes every stored byte (all versions, pages, assets). */
class DeleteDocument
{
    public function __construct(private readonly ActivityLogger $activity) {}

    public function trash(User $user, Document $document): void
    {
        $document->delete();
        $document->shareLinks()->whereNull('revoked_at')->update(['revoked_at' => now()]);
        $this->activity->document('document.deleted', $document, $user);
    }

    public function restore(User $user, Document $document): void
    {
        $document->restore();
        $this->activity->document('document.restored', $document, $user);
    }

    public function purge(?User $user, Document $document): void
    {
        $this->activity->audit('document.purged', $user, null, [
            'document_id' => $document->id, 'title' => $document->title,
        ], $document->organization_id);

        PurgeDocument::dispatch($document->id);
    }
}
