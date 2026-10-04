<?php

namespace App\Services\Access;

use App\Enums\DocumentPermission;
use App\Enums\OrganizationRole;
use App\Enums\ShareRole;
use App\Models\Document;
use App\Models\DocumentShare;
use App\Models\Folder;
use App\Models\OrganizationMember;
use App\Models\ShareLink;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;

/**
 * The single source of truth for "who can do what to which document".
 *
 * Every policy, listing query, search, download, AI retrieval and signature
 * flow goes through this class. Effective permissions are the union of:
 * ownership, organization governance, team folders, direct/team shares and
 * active signature requests. See docs/ARCHITECTURE.md §3.3.
 */
class DocumentAccessService
{
    /** @var array<string, list<DocumentPermission>> */
    private array $rolePermissionCache = [];

    /** @var array<string, array<string, OrganizationRole>> */
    private array $orgRoleCache = [];

    /** @var array<string, array<string, string>> team_id => team role, per user */
    private array $teamCache = [];

    public function can(User $user, Document $document, DocumentPermission $permission): bool
    {
        return in_array($permission, $this->permissionsFor($user, $document), true);
    }

    /** @return list<DocumentPermission> */
    public function permissionsFor(User $user, Document $document): array
    {
        return $this->permissionsForMany($user, [$document])[$document->getKey()];
    }

    /**
     * Batch resolver used by listings: a constant number of queries no
     * matter how many documents are passed.
     *
     * @param  iterable<Document>  $documents
     * @return array<string, list<DocumentPermission>> document id => permissions
     */
    public function permissionsForMany(User $user, iterable $documents): array
    {
        $documents = collect($documents)->keyBy(fn (Document $d) => $d->getKey());
        $result = [];
        $pending = collect();

        foreach ($documents as $id => $document) {
            $result[$id] = [];
            if (! $user->isActive()) {
                continue;
            }
            $orgRole = $this->organizationRoles($user)[$document->organization_id] ?? null;
            if ($user->isSuperAdmin() || $document->owner_id === $user->getKey() || $orgRole?->governsDocuments()) {
                $result[$id] = DocumentPermission::all();
            } elseif (! $document->trashed()) {
                // Soft-deleted documents are only visible to owners and org governors.
                $pending->put($id, $document);
            }
        }

        if ($pending->isEmpty()) {
            return $result;
        }

        $teams = $this->teamRoles($user);
        $ids = $pending->keys()->all();

        $folders = Folder::query()
            ->whereIn('id', $pending->pluck('folder_id')->filter()->unique()->all())
            ->whereNotNull('team_id')
            ->get(['id', 'team_id', 'team_role'])
            ->keyBy('id');

        $shares = DocumentShare::query()
            ->active()
            ->whereIn('document_id', $ids)
            ->where(function (Builder $q) use ($user, $teams) {
                $q->where('shared_with_user_id', $user->getKey());
                if ($teams !== []) {
                    $q->orWhereIn('shared_with_team_id', array_keys($teams));
                }
            })
            ->get(['document_id', 'role', 'can_download'])
            ->groupBy('document_id');

        $signerDocuments = $this->signerDocumentIdsSubquery($user->getKey())
            ->whereIn('signature_requests.document_id', $ids)
            ->pluck('signature_requests.document_id')
            ->flip();

        foreach ($pending as $id => $document) {
            $granted = [];
            $isMember = isset($this->organizationRoles($user)[$document->organization_id]);
            $folder = $document->folder_id ? $folders->get($document->folder_id) : null;

            if ($folder !== null && $isMember && isset($teams[$folder->team_id])) {
                if ($teams[$folder->team_id] === 'manager') {
                    $result[$id] = DocumentPermission::all();

                    continue;
                }
                if ($folder->team_role !== null) {
                    $granted = [...$granted, ...$this->rolePermissions($folder->team_role->value)];
                }
            }

            foreach ($shares->get($id, collect()) as $share) {
                $permissions = $this->rolePermissions($share->role->value);
                if (! $share->can_download) {
                    $permissions = array_values(array_filter($permissions, fn ($p) => $p !== DocumentPermission::Download));
                }
                $granted = [...$granted, ...$permissions];
            }

            if ($signerDocuments->has($id)) {
                $granted = [...$granted, DocumentPermission::View, DocumentPermission::Sign];
            }

            $result[$id] = $this->unique($granted);
        }

        return $result;
    }

    /** @return list<DocumentPermission> */
    public function permissionsForLink(ShareLink $link): array
    {
        if (! $link->isUsable() || $link->document === null || $link->document->trashed()) {
            return [];
        }

        return $link->permission->grants($link->allow_download);
    }

    /**
     * Query of every non-trashed document the user can at least view.
     * This is the only way listings, search and AI retrieval find documents.
     */
    public function viewableQuery(User $user): Builder
    {
        $query = Document::query();

        if ($user->isSuperAdmin()) {
            return $query;
        }
        if (! $user->isActive()) {
            return $query->whereRaw('1 = 0');
        }

        $userId = $user->getKey();
        $governedOrgs = collect($this->organizationRoles($user))
            ->filter(fn (OrganizationRole $role) => $role->governsDocuments())
            ->keys()->all();
        $memberOrgs = array_keys($this->organizationRoles($user));
        $teams = $this->teamRoles($user);
        $teamIds = array_keys($teams);

        return $query->where(function (Builder $q) use ($userId, $governedOrgs, $memberOrgs, $teamIds) {
            $q->where('documents.owner_id', $userId);

            if ($governedOrgs !== []) {
                $q->orWhereIn('documents.organization_id', $governedOrgs);
            }

            if ($teamIds !== []) {
                $q->orWhere(function (Builder $q) use ($teamIds, $memberOrgs, $userId) {
                    $q->whereIn('documents.organization_id', $memberOrgs)
                        ->whereIn('documents.folder_id', Folder::query()
                            ->select('id')
                            ->whereIn('team_id', $teamIds)
                            ->where(fn (Builder $f) => $f->whereNotNull('team_role')->orWhereIn('team_id', $this->managedTeamSubquery($userId))));
                });
            }

            $q->orWhereIn('documents.id', $this->sharedDocumentIdsSubquery($userId, $teamIds));
            $q->orWhereIn('documents.id', $this->signerDocumentIdsSubquery($userId));
        });
    }

    /** Documents shared with the user (direct, team or team folder) that they do not own. */
    public function sharedWithQuery(User $user): Builder
    {
        $teamIds = array_keys($this->teamRoles($user));
        $memberOrgs = array_keys($this->organizationRoles($user));

        return Document::query()
            ->where('documents.owner_id', '!=', $user->getKey())
            ->where(function (Builder $q) use ($user, $teamIds, $memberOrgs) {
                $q->whereIn('documents.id', $this->sharedDocumentIdsSubquery($user->getKey(), $teamIds));
                if ($teamIds !== []) {
                    $q->orWhere(fn (Builder $q) => $q
                        ->whereIn('documents.organization_id', $memberOrgs)
                        ->whereIn('documents.folder_id', Folder::query()->select('id')->whereIn('team_id', $teamIds)->whereNotNull('team_role')));
                }
            });
    }

    /** @return list<string> */
    public function viewableDocumentIds(User $user, ?array $restrictTo = null): array
    {
        $query = $this->viewableQuery($user)->select('documents.id');
        if ($restrictTo !== null) {
            $query->whereIn('documents.id', $restrictTo);
        }

        return $query->pluck('documents.id')->all();
    }

    /**
     * Permissions a Spatie role grants on documents. Admins can change role
     * permissions and every share using that role follows.
     *
     * @return list<DocumentPermission>
     */
    public function rolePermissions(string $roleName): array
    {
        return $this->rolePermissionCache[$roleName] ??= $this->loadRolePermissions($roleName);
    }

    public function flushCache(): void
    {
        $this->rolePermissionCache = [];
        $this->orgRoleCache = [];
        $this->teamCache = [];
    }

    /** @return list<DocumentPermission> */
    private function loadRolePermissions(string $roleName): array
    {
        $role = Role::query()->where('name', $roleName)->where('guard_name', 'web')->first();
        if ($role === null) {
            return ShareRole::tryFrom($roleName) ? [DocumentPermission::View] : [];
        }

        return array_values(array_filter(array_map(
            fn (string $name) => DocumentPermission::tryFrom($name),
            $role->permissions->pluck('name')->all(),
        )));
    }

    /** @return array<string, OrganizationRole> */
    private function organizationRoles(User $user): array
    {
        return $this->orgRoleCache[$user->getKey()] ??= OrganizationMember::query()
            ->where('user_id', $user->getKey())
            ->pluck('role', 'organization_id')
            ->map(fn ($role) => $role instanceof OrganizationRole ? $role : OrganizationRole::from($role))
            ->all();
    }

    /** @return array<string, string> */
    private function teamRoles(User $user): array
    {
        return $this->teamCache[$user->getKey()] ??= DB::table('team_user')
            ->join('teams', 'teams.id', '=', 'team_user.team_id')
            ->whereNull('teams.deleted_at')
            ->where('team_user.user_id', $user->getKey())
            ->pluck('team_user.role', 'team_user.team_id')
            ->all();
    }

    private function managedTeamSubquery(string $userId): \Illuminate\Database\Query\Builder
    {
        return DB::table('team_user')->select('team_id')->where('user_id', $userId)->where('role', 'manager');
    }

    private function sharedDocumentIdsSubquery(string $userId, array $teamIds): \Illuminate\Database\Query\Builder
    {
        return DB::table('document_shares')
            ->select('document_id')
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->where(function ($q) use ($userId, $teamIds) {
                $q->where('shared_with_user_id', $userId);
                if ($teamIds !== []) {
                    $q->orWhereIn('shared_with_team_id', $teamIds);
                }
            });
    }

    private function signerDocumentIdsSubquery(string $userId): \Illuminate\Database\Query\Builder
    {
        return DB::table('signature_requests')
            ->join('signature_request_signers', 'signature_request_signers.signature_request_id', '=', 'signature_requests.id')
            ->select('signature_requests.document_id')
            ->where('signature_request_signers.user_id', $userId)
            ->whereIn('signature_requests.status', ['sent', 'in_progress', 'completed']);
    }

    /**
     * @param  list<DocumentPermission>  $permissions
     * @return list<DocumentPermission>
     */
    private function unique(array $permissions): array
    {
        $out = [];
        foreach ($permissions as $permission) {
            $out[$permission->value] = $permission;
        }

        return array_values($out);
    }
}
