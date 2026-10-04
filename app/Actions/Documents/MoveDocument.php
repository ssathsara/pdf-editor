<?php

namespace App\Actions\Documents;

use App\Models\Document;
use App\Models\Folder;
use App\Models\User;
use App\Services\Activity\ActivityLogger;
use Illuminate\Auth\Access\AuthorizationException;

class MoveDocument
{
    public function __construct(private readonly ActivityLogger $activity) {}

    public function handle(User $user, Document $document, ?Folder $folder): void
    {
        if ($folder !== null && ! $this->canUseFolder($user, $folder)) {
            throw new AuthorizationException;
        }
        if ($document->folder_id === $folder?->id) {
            return;
        }

        $from = $document->folder_id;
        $document->forceFill(['folder_id' => $folder?->id])->save();
        $this->activity->document('document.moved', $document, $user, ['from_folder' => $from, 'to_folder' => $folder?->id]);
    }

    /** Own folders, or team folders of teams the user belongs to. */
    public function canUseFolder(User $user, Folder $folder): bool
    {
        if ($folder->owner_id === $user->id || $user->organizationRole($folder->organization_id)?->governsDocuments()) {
            return true;
        }

        return $folder->team_id !== null && $user->teams()->where('teams.id', $folder->team_id)->exists();
    }
}
