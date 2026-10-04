<?php

namespace App\Repositories;

use App\Models\Document;
use App\Models\Organization;
use App\Models\User;
use App\Services\Access\DocumentAccessService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Read-side queries for document listings. Every query starts from the
 * access service, so a listing can never include a document the user
 * cannot open.
 */
class DocumentRepository
{
    public const SCOPES = ['mine', 'shared', 'recent', 'favorites', 'trash', 'archived', 'all'];

    private const SORTS = ['title' => 'documents.title', 'created_at' => 'documents.created_at', 'updated_at' => 'documents.updated_at', 'size' => 'documents.size_bytes'];

    public function __construct(private readonly DocumentAccessService $access) {}

    /**
     * @param  array{scope?: string, folder_id?: ?string, q?: ?string, tag?: ?string, kind?: ?string, sort?: ?string, dir?: ?string, per_page?: ?int}  $filters
     */
    public function list(User $user, Organization $organization, array $filters): LengthAwarePaginator
    {
        $scope = $filters['scope'] ?? 'mine';
        $query = $this->baseQuery($user, $organization, $scope);

        if (in_array($scope, ['mine', 'archived', 'all'], true) && array_key_exists('folder_id', $filters)) {
            $filters['folder_id'] === 'root' || $filters['folder_id'] === null
                ? $query->whereNull('documents.folder_id')
                : $query->where('documents.folder_id', $filters['folder_id']);
        }

        if (! empty($filters['q'])) {
            $term = '%'.$this->escapeLike($filters['q']).'%';
            $query->where(fn (Builder $q) => $q->where('documents.title', 'like', $term)->orWhere('documents.original_filename', 'like', $term));
        }
        if (! empty($filters['tag'])) {
            $query->whereHas('tags', fn (Builder $q) => $q->where('tags.name', $filters['tag'])->orWhere('tags.id', $filters['tag']));
        }
        if (! empty($filters['kind'])) {
            $query->where('documents.kind', $filters['kind']);
        }

        $this->withViewerState($query, $user);

        if ($scope === 'recent') {
            $query->orderByDesc('viewer_last_opened_at');
        } else {
            $sort = self::SORTS[$filters['sort'] ?? 'updated_at'] ?? 'documents.updated_at';
            $query->orderBy($sort, ($filters['dir'] ?? 'desc') === 'asc' ? 'asc' : 'desc');
        }

        $paginator = $query
            ->with(['owner:id,name,email', 'folder:id,name', 'tags:id,name,color', 'currentVersion'])
            ->paginate(min(100, max(1, (int) ($filters['per_page'] ?? 24))));

        $permissions = $this->access->permissionsForMany($user, $paginator->getCollection());
        $paginator->getCollection()->each(fn (Document $d) => $d->viewerPermissions = $permissions[$d->id]);

        return $paginator;
    }

    private function baseQuery(User $user, Organization $organization, string $scope): Builder
    {
        return match ($scope) {
            'shared' => $this->access->sharedWithQuery($user)->select('documents.*'),
            'recent' => $this->access->viewableQuery($user)->select('documents.*')
                ->whereExists(fn ($q) => $q->from('document_user_states')
                    ->whereColumn('document_user_states.document_id', 'documents.id')
                    ->where('document_user_states.user_id', $user->getKey())
                    ->whereNotNull('document_user_states.last_opened_at')),
            'favorites' => $this->access->viewableQuery($user)->select('documents.*')
                ->whereExists(fn ($q) => $q->from('document_user_states')
                    ->whereColumn('document_user_states.document_id', 'documents.id')
                    ->where('document_user_states.user_id', $user->getKey())
                    ->where('document_user_states.is_favorite', true)),
            'trash' => $this->trashQuery($user, $organization),
            'archived' => Document::query()->select('documents.*')
                ->where('documents.organization_id', $organization->getKey())
                ->where('documents.owner_id', $user->getKey())
                ->whereNotNull('documents.archived_at'),
            'all' => $this->access->viewableQuery($user)->select('documents.*')
                ->where('documents.organization_id', $organization->getKey()),
            default => Document::query()->select('documents.*')
                ->where('documents.organization_id', $organization->getKey())
                ->where('documents.owner_id', $user->getKey())
                ->whereNull('documents.archived_at'),
        };
    }

    private function trashQuery(User $user, Organization $organization): Builder
    {
        $query = Document::onlyTrashed()->select('documents.*')
            ->where('documents.organization_id', $organization->getKey());

        // Org governors see the organization's whole trash; others only their own.
        if (! $user->organizationRole($organization)?->governsDocuments()) {
            $query->where('documents.owner_id', $user->getKey());
        }

        return $query;
    }

    private function withViewerState(Builder $query, User $user): void
    {
        $state = fn (string $column) => DB::table('document_user_states')
            ->select($column)
            ->whereColumn('document_user_states.document_id', 'documents.id')
            ->where('document_user_states.user_id', $user->getKey())
            ->limit(1);

        $query->addSelect([
            'viewer_is_favorite' => $state('is_favorite'),
            'viewer_last_opened_at' => $state('last_opened_at'),
        ]);
    }

    private function escapeLike(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], mb_substr($value, 0, 200));
    }
}
