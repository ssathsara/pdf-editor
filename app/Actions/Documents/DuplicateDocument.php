<?php

namespace App\Actions\Documents;

use App\Enums\VersionSource;
use App\Models\Document;
use App\Models\Folder;
use App\Models\Organization;
use App\Models\User;
use App\Services\Activity\ActivityLogger;
use App\Services\Storage\DocumentStorage;
use App\Services\Storage\TemporaryFiles;

/** Copy the current version of a document into a new document owned by $user. */
class DuplicateDocument
{
    public function __construct(
        private readonly CreateDocumentFromFile $create,
        private readonly DocumentStorage $storage,
        private readonly ActivityLogger $activity,
    ) {}

    public function handle(User $user, Document $source, Organization $organization, ?Folder $folder = null, ?string $title = null): Document
    {
        $temp = new TemporaryFiles;
        try {
            $local = $this->storage->toLocalTemp($source->currentVersion, $temp);
            $copy = $this->create->handle(
                $user, $organization, $local, $source->original_filename,
                $folder ?? ($source->organization_id === $organization->id && $source->owner_id === $user->id ? $source->folder : null),
                $title ?? __('documents.duplicate_title', ['title' => $source->title]),
                VersionSource::Upload,
                allowDuplicate: true,
            );
            $this->activity->document('document.duplicated', $source, $user, ['copy_id' => $copy->id]);

            return $copy;
        } finally {
            $temp->cleanup();
        }
    }
}
