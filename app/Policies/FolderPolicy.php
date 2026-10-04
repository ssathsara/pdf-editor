<?php

namespace App\Policies;

use App\Models\Folder;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class FolderPolicy
{
    public function view(User $user, Folder $folder): Response
    {
        if ($this->manages($user, $folder) || $this->isTeamMember($user, $folder)) {
            return Response::allow();
        }

        return Response::denyAsNotFound();
    }

    public function update(User $user, Folder $folder): Response
    {
        if ($this->manages($user, $folder) || $this->isTeamManager($user, $folder)) {
            return Response::allow();
        }

        return $this->isTeamMember($user, $folder) ? Response::deny() : Response::denyAsNotFound();
    }

    public function delete(User $user, Folder $folder): Response
    {
        return $this->update($user, $folder);
    }

    private function manages(User $user, Folder $folder): bool
    {
        return $folder->owner_id === $user->id
            || (bool) $user->organizationRole($folder->organization_id)?->governsDocuments();
    }

    private function isTeamMember(User $user, Folder $folder): bool
    {
        return $folder->team_id !== null && $user->teams()->where('teams.id', $folder->team_id)->exists();
    }

    private function isTeamManager(User $user, Folder $folder): bool
    {
        return $folder->team_id !== null
            && $user->teams()->where('teams.id', $folder->team_id)->wherePivot('role', 'manager')->exists();
    }
}
