<?php

namespace App\Http\Controllers\Api\V1\Documents;

use App\Actions\Documents\MoveDocument;
use App\Exceptions\DomainException;
use App\Http\Controllers\Controller;
use App\Http\Resources\FolderResource;
use App\Models\Document;
use App\Models\Folder;
use App\Models\User;
use App\Services\Activity\ActivityLogger;
use App\Services\Tenancy\CurrentOrganization;
use App\Support\ApiResponse;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class FolderController extends Controller
{
    public function __construct(
        private readonly CurrentOrganization $currentOrganization,
        private readonly ActivityLogger $activity,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $organization = $this->currentOrganization->for($user);

        $query = $this->visibleFolders($user, $organization->id)
            ->with('team:id,name')
            ->withCount(['documents' => fn (Builder $q) => $q->whereNull('archived_at'), 'children'])
            ->orderBy('name');

        if (! $request->boolean('tree')) {
            $parent = $request->query('parent_id');
            $parent ? $query->where('parent_id', $parent) : $query->whereNull('parent_id');
        }

        return ApiResponse::success(FolderResource::collection($query->limit(1000)->get())->resolve($request));
    }

    public function show(Request $request, Folder $folder): JsonResponse
    {
        $this->authorize('view', $folder);

        return ApiResponse::success([
            'folder' => (new FolderResource($folder->load('team:id,name')))->resolve($request),
            'breadcrumbs' => array_map(fn (Folder $f) => ['id' => $f->id, 'name' => $f->name], $folder->breadcrumbs()),
        ]);
    }

    public function store(Request $request, MoveDocument $move): JsonResponse
    {
        $user = $request->user();
        $organization = $this->currentOrganization->for($user);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'parent_id' => ['sometimes', 'nullable', 'string'],
            'color' => ['sometimes', 'nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
        ]);

        $parent = null;
        if (! empty($data['parent_id'])) {
            $parent = Folder::query()->where('organization_id', $organization->id)->findOrFail($data['parent_id']);
            if (! $move->canUseFolder($user, $parent)) {
                throw new AuthorizationException;
            }
        }

        $folder = Folder::create([
            'organization_id' => $organization->id,
            'owner_id' => $user->id,
            'parent_id' => $parent?->id,
            // Sub-folders of team folders stay team folders (access is evaluated per direct folder).
            'team_id' => $parent?->team_id,
            'team_role' => $parent?->team_role,
            'name' => $data['name'],
            'color' => $data['color'] ?? null,
        ]);

        return ApiResponse::created((new FolderResource($folder))->resolve($request));
    }

    public function update(Request $request, Folder $folder, MoveDocument $move): JsonResponse
    {
        $this->authorize('update', $folder);
        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:120'],
            'color' => ['sometimes', 'nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'parent_id' => ['sometimes', 'nullable', 'string'],
        ]);

        DB::transaction(function () use ($data, $folder, $request, $move) {
            if (array_key_exists('parent_id', $data)) {
                $parent = $data['parent_id'] ? Folder::query()->where('organization_id', $folder->organization_id)->findOrFail($data['parent_id']) : null;
                if ($parent !== null) {
                    if ($folder->isSelfOrAncestorOf($parent)) {
                        throw new DomainException(__('errors.folder_cycle'));
                    }
                    if (! $move->canUseFolder($request->user(), $parent)) {
                        throw new AuthorizationException;
                    }
                }
                $folder->parent_id = $parent?->id;
                $this->applyTeam($folder, $parent?->team_id, $parent?->team_role?->value);
            }
            $folder->fill(collect($data)->only(['name', 'color'])->all())->save();
        });

        return ApiResponse::success((new FolderResource($folder->fresh('team')))->resolve($request), __('app.saved'));
    }

    public function destroy(Request $request, Folder $folder): JsonResponse
    {
        $this->authorize('delete', $folder);

        DB::transaction(function () use ($folder, $request) {
            $ids = $this->descendantIds($folder);
            Document::query()->whereIn('folder_id', $ids)->get()->each(function (Document $document) use ($request) {
                $document->delete();
                $this->activity->document('document.deleted', $document, $request->user(), ['via' => 'folder']);
            });
            Folder::query()->whereIn('id', $ids)->delete();
        });

        return ApiResponse::success(message: __('app.deleted'));
    }

    private function visibleFolders(User $user, string $organizationId): Builder
    {
        $query = Folder::query()->where('organization_id', $organizationId);
        if ($user->organizationRole($organizationId)?->governsDocuments()) {
            return $query;
        }

        $teamIds = $user->teams()->pluck('teams.id')->all();

        return $query->where(fn (Builder $q) => $q->where('owner_id', $user->id)->orWhereIn('team_id', $teamIds));
    }

    /** @return list<string> */
    private function descendantIds(Folder $folder): array
    {
        $ids = [$folder->id];
        $frontier = [$folder->id];
        while ($frontier !== []) {
            $frontier = Folder::query()->whereIn('parent_id', $frontier)->pluck('id')->all();
            $ids = [...$ids, ...$frontier];
        }

        return $ids;
    }

    private function applyTeam(Folder $folder, ?string $teamId, ?string $role): void
    {
        $folder->team_id = $teamId;
        $folder->team_role = $role;
        Folder::query()->whereIn('id', array_slice($this->descendantIds($folder), 1))
            ->update(['team_id' => $teamId, 'team_role' => $role]);
    }
}
