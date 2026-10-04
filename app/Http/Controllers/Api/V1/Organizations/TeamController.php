<?php

namespace App\Http\Controllers\Api\V1\Organizations;

use App\Enums\ShareRole;
use App\Http\Controllers\Controller;
use App\Models\DocumentActivityLog;
use App\Models\Folder;
use App\Models\Team;
use App\Models\User;
use App\Services\Access\DocumentAccessService;
use App\Services\Activity\ActivityLogger;
use App\Services\Billing\EntitlementService;
use App\Services\Billing\Feature;
use App\Services\Tenancy\CurrentOrganization;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Teams inside a workspace (Finance, HR …). Team managers manage their team;
 * workspace owners/admins/team-managers can create teams. Team folders give
 * every member access to the documents inside (see DocumentAccessService).
 */
class TeamController extends Controller
{
    public function __construct(
        private readonly CurrentOrganization $current,
        private readonly ActivityLogger $activity,
        private readonly EntitlementService $entitlements,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $organization = $this->current->for($request->user());
        $mine = DB::table('team_user')->where('user_id', $request->user()->id)->pluck('role', 'team_id');

        $teams = Team::query()->where('organization_id', $organization->id)->withCount(['members', 'folders'])->orderBy('name')->get();

        return ApiResponse::success($teams->map(fn (Team $t) => [
            'id' => $t->id, 'name' => $t->name, 'description' => $t->description,
            'members_count' => $t->members_count, 'folders_count' => $t->folders_count,
            'my_role' => $mine[$t->id] ?? null,
            'can_manage' => $this->canManage($request->user(), $t),
        ]), meta: [
            'can_create' => $request->user()->can('manageTeams', $organization) && $this->entitlements->hasFeature($organization, Feature::TeamWorkspaces),
            // Tell the UI why creation is unavailable instead of failing on click.
            'upgrade_required' => ! $this->entitlements->hasFeature($organization, Feature::TeamWorkspaces),
        ]);
    }

    public function store(Request $request, EntitlementService $entitlements): JsonResponse
    {
        $organization = $this->current->for($request->user());
        $this->authorize('manageTeams', $organization);
        $entitlements->ensureFeature($organization, Feature::TeamWorkspaces);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80', Rule::unique('teams')->where('organization_id', $organization->id)->whereNull('deleted_at')],
            'description' => ['nullable', 'string', 'max:500'],
        ]);

        $team = DB::transaction(function () use ($organization, $data, $request) {
            $team = Team::create(['organization_id' => $organization->id, ...$data]);
            $team->members()->attach($request->user()->id, ['role' => 'manager']);

            return $team;
        });
        $this->activity->audit('team.created', $request->user(), $team, ['name' => $team->name], $organization->id);

        return ApiResponse::created(['id' => $team->id, 'name' => $team->name, 'description' => $team->description]);
    }

    public function show(Request $request, Team $team): JsonResponse
    {
        $this->ensureVisible($request->user(), $team);

        $folders = Folder::query()->where('team_id', $team->id)->whereNull('parent_id')->withCount('documents')->get(['id', 'name', 'team_role']);
        $activity = DocumentActivityLog::query()
            ->whereIn('document_id', DB::table('documents')->select('id')->whereIn('folder_id', Folder::query()->select('id')->where('team_id', $team->id)))
            ->with(['user:id,name', 'document:id,title'])->latest('created_at')->limit(20)->get();

        return ApiResponse::success([
            'id' => $team->id,
            'name' => $team->name,
            'description' => $team->description,
            'can_manage' => $this->canManage($request->user(), $team),
            'members' => $team->members()->orderBy('name')->get(['users.id', 'users.name', 'users.email'])
                ->map(fn (User $u) => ['id' => $u->id, 'name' => $u->name, 'email' => $u->email, 'role' => $u->pivot->role]),
            'folders' => $folders->map(fn (Folder $f) => ['id' => $f->id, 'name' => $f->name, 'team_role' => $f->team_role?->value, 'documents_count' => $f->documents_count]),
            'activity' => $activity->map(fn ($a) => [
                'id' => $a->id, 'event' => $a->event, 'user' => $a->user?->only(['id', 'name']),
                'document' => $a->document?->only(['id', 'title']), 'via_share_link' => $a->share_link_id !== null, 'created_at' => $a->created_at?->toIso8601String(),
            ]),
        ]);
    }

    public function update(Request $request, Team $team): JsonResponse
    {
        abort_unless($this->canManage($request->user(), $team), 403);
        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:80', Rule::unique('teams')->where('organization_id', $team->organization_id)->whereNull('deleted_at')->ignore($team->id)],
            'description' => ['sometimes', 'nullable', 'string', 'max:500'],
        ]);
        $team->update($data);

        return ApiResponse::success($team->only(['id', 'name', 'description']), __('app.saved'));
    }

    public function destroy(Request $request, Team $team): JsonResponse
    {
        abort_unless($request->user()->can('manageTeams', $team->organization) && $this->canManage($request->user(), $team), 403);
        // Folders stay (owned by their creators) but stop granting team access.
        Folder::query()->where('team_id', $team->id)->update(['team_id' => null, 'team_role' => null]);
        $team->delete();
        $this->activity->audit('team.deleted', $request->user(), $team, ['name' => $team->name], $team->organization_id);

        return ApiResponse::success(message: __('app.deleted'));
    }

    public function addMember(Request $request, Team $team): JsonResponse
    {
        abort_unless($this->canManage($request->user(), $team), 403);
        $data = $request->validate(['email' => ['required', 'email'], 'role' => ['sometimes', Rule::in(['manager', 'member'])]]);

        // Only existing workspace members can join a team (invite them to the workspace first).
        $user = $team->organization->members()->where('users.email', strtolower($data['email']))->first();
        if ($user === null) {
            return ApiResponse::error(__('collaboration.not_a_member'), 422, ['email' => [__('collaboration.not_a_member')]]);
        }
        $team->members()->syncWithoutDetaching([$user->id => ['role' => $data['role'] ?? 'member']]);
        app(DocumentAccessService::class)->flushCache();
        $this->activity->audit('team.member_added', $request->user(), $team, ['member' => $user->id], $team->organization_id);

        return ApiResponse::created(['id' => $user->id, 'name' => $user->name, 'email' => $user->email, 'role' => $data['role'] ?? 'member']);
    }

    public function updateMember(Request $request, Team $team, User $user): JsonResponse
    {
        abort_unless($this->canManage($request->user(), $team), 403);
        $data = $request->validate(['role' => ['required', Rule::in(['manager', 'member'])]]);
        abort_unless($team->members()->where('users.id', $user->id)->exists(), 404);
        $team->members()->updateExistingPivot($user->id, ['role' => $data['role']]);

        return ApiResponse::success(['id' => $user->id, 'role' => $data['role']]);
    }

    public function removeMember(Request $request, Team $team, User $user): JsonResponse
    {
        abort_unless($this->canManage($request->user(), $team) || $request->user()->id === $user->id, 403);
        $team->members()->detach($user->id);
        app(DocumentAccessService::class)->flushCache();

        return ApiResponse::success(message: __('collaboration.member_removed'));
    }

    /** Turn a folder into a team folder (or back into a private one). */
    public function assignFolder(Request $request, Team $team, Folder $folder): JsonResponse
    {
        abort_unless($this->canManage($request->user(), $team), 403);
        $this->authorize('update', $folder);
        abort_unless($folder->organization_id === $team->organization_id, 404);
        $data = $request->validate(['role' => ['nullable', Rule::enum(ShareRole::class)], 'detach' => ['sometimes', 'boolean']]);

        $teamId = $request->boolean('detach') ? null : $team->id;
        $role = $request->boolean('detach') ? null : ($data['role'] ?? ShareRole::Editor->value);
        $ids = [$folder->id];
        $frontier = [$folder->id];
        while ($frontier !== []) {
            $frontier = Folder::query()->whereIn('parent_id', $frontier)->pluck('id')->all();
            $ids = [...$ids, ...$frontier];
        }
        Folder::query()->whereIn('id', $ids)->update(['team_id' => $teamId, 'team_role' => $role]);
        app(DocumentAccessService::class)->flushCache();
        $this->activity->audit($teamId ? 'team.folder_assigned' : 'team.folder_detached', $request->user(), $team, ['folder' => $folder->id, 'role' => $role], $team->organization_id);

        return ApiResponse::success(['folder_id' => $folder->id, 'team_id' => $teamId, 'team_role' => $role]);
    }

    private function canManage(User $user, Team $team): bool
    {
        return (bool) $user->organizationRole($team->organization_id)?->governsDocuments()
            || $team->members()->where('users.id', $user->id)->wherePivot('role', 'manager')->exists();
    }

    private function ensureVisible(User $user, Team $team): void
    {
        abort_unless($user->belongsToOrganization($team->organization_id), 404);
    }
}
