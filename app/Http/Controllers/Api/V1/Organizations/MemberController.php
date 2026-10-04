<?php

namespace App\Http\Controllers\Api\V1\Organizations;

use App\Enums\OrganizationRole;
use App\Exceptions\DomainException;
use App\Http\Controllers\Controller;
use App\Models\Organization;
use App\Models\OrganizationInvitation;
use App\Models\OrganizationMember;
use App\Notifications\WorkspaceInvitationNotification;
use App\Services\Access\DocumentAccessService;
use App\Services\Activity\ActivityLogger;
use App\Services\Tenancy\CurrentOrganization;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Workspace membership: list, invite (email token), change role, remove. */
class MemberController extends Controller
{
    public function __construct(private readonly ActivityLogger $activity) {}

    public function index(Request $request, Organization $organization): JsonResponse
    {
        $this->authorize('view', $organization);

        $members = OrganizationMember::query()->where('organization_id', $organization->id)
            ->with('user:id,name,email,last_login_at')->orderBy('created_at')->get();
        $canManage = $request->user()->can('manageMembers', $organization);

        return ApiResponse::success([
            'members' => $members->map(fn (OrganizationMember $m) => [
                'id' => $m->id,
                'user' => $m->user?->only(['id', 'name', 'email']),
                'role' => $m->role->value,
                'joined_at' => $m->joined_at?->toIso8601String(),
                'last_login_at' => $m->user?->last_login_at?->toIso8601String(),
            ]),
            'invitations' => $canManage ? OrganizationInvitation::query()->where('organization_id', $organization->id)->whereNull('accepted_at')->where('expires_at', '>', now())
                ->get(['id', 'email', 'role', 'expires_at', 'created_at']) : [],
            'can_manage' => $canManage,
        ]);
    }

    public function invite(Request $request, Organization $organization): JsonResponse
    {
        $this->authorize('manageMembers', $organization);
        $data = $request->validate([
            'emails' => ['required', 'array', 'min:1', 'max:50'],
            'emails.*' => ['email:rfc', 'max:190'],
            'role' => ['required', Rule::in(['admin', 'team-manager', 'member'])],
        ]);

        $created = [];
        foreach (array_unique(array_map('strtolower', $data['emails'])) as $email) {
            $existing = $organization->members()->where('users.email', $email)->exists();
            if ($existing) {
                continue;
            }
            $token = Str::random(48);
            $invitation = OrganizationInvitation::query()->updateOrCreate(
                ['organization_id' => $organization->id, 'email' => $email, 'accepted_at' => null],
                ['role' => OrganizationRole::from($data['role']), 'token_hash' => hash('sha256', $token), 'invited_by' => $request->user()->id, 'expires_at' => now()->addDays(14)],
            );
            Notification::route('mail', $email)->notify(new WorkspaceInvitationNotification($organization, $request->user(), $token));
            $created[] = $invitation->only(['id', 'email', 'role', 'expires_at']);
        }
        $this->activity->audit('organization.members_invited', $request->user(), $organization, ['count' => count($created), 'role' => $data['role']], $organization->id);

        return ApiResponse::created($created, __('collaboration.invitations_sent', ['count' => count($created)]));
    }

    /** The signed-in user accepts an invitation addressed to their email. */
    public function accept(Request $request, string $token, CurrentOrganization $current, DocumentAccessService $access): JsonResponse
    {
        $invitation = OrganizationInvitation::query()->where('token_hash', hash('sha256', $token))->first();
        if ($invitation === null || ! $invitation->isPending()) {
            throw new DomainException(__('collaboration.invitation_invalid'), 410);
        }
        if (strtolower($request->user()->email) !== strtolower($invitation->email)) {
            throw new DomainException(__('collaboration.invitation_other_email', ['email' => $invitation->email]), 403);
        }

        DB::transaction(function () use ($invitation, $request) {
            OrganizationMember::query()->firstOrCreate(
                ['organization_id' => $invitation->organization_id, 'user_id' => $request->user()->id],
                ['role' => $invitation->role, 'invited_by' => $invitation->invited_by, 'joined_at' => now()],
            );
            $invitation->forceFill(['accepted_at' => now()])->save();
            $request->user()->forceFill(['current_organization_id' => $invitation->organization_id])->save();
        });
        $current->forget();
        $access->flushCache();
        $this->activity->audit('organization.member_joined', $request->user(), $invitation->organization, [], $invitation->organization_id);

        return ApiResponse::success(['organization_id' => $invitation->organization_id], __('collaboration.joined', ['name' => $invitation->organization->name]));
    }

    public function revokeInvitation(Request $request, Organization $organization, OrganizationInvitation $invitation): JsonResponse
    {
        $this->authorize('manageMembers', $organization);
        abort_unless($invitation->organization_id === $organization->id, 404);
        $invitation->delete();

        return ApiResponse::success(message: __('app.deleted'));
    }

    public function update(Request $request, Organization $organization, OrganizationMember $member): JsonResponse
    {
        $this->authorize('manageMembers', $organization);
        abort_unless($member->organization_id === $organization->id, 404);
        $data = $request->validate(['role' => ['required', Rule::in(['admin', 'team-manager', 'member'])]]);
        $this->guardOwner($member);

        $member->update(['role' => OrganizationRole::from($data['role'])]);
        $this->activity->audit('organization.member_role_changed', $request->user(), $organization, ['member' => $member->user_id, 'role' => $data['role']], $organization->id);

        return ApiResponse::success(['id' => $member->id, 'role' => $member->role->value], __('app.saved'));
    }

    public function destroy(Request $request, Organization $organization, OrganizationMember $member): JsonResponse
    {
        abort_unless($member->organization_id === $organization->id, 404);
        // Members may leave on their own; otherwise admins remove people.
        if ($member->user_id !== $request->user()->id) {
            $this->authorize('manageMembers', $organization);
        }
        $this->guardOwner($member);

        DB::transaction(function () use ($member, $organization) {
            DB::table('team_user')->where('user_id', $member->user_id)
                ->whereIn('team_id', DB::table('teams')->select('id')->where('organization_id', $organization->id))->delete();
            $member->delete();
        });
        $this->activity->audit('organization.member_removed', $request->user(), $organization, ['member' => $member->user_id], $organization->id);

        return ApiResponse::success(message: __('collaboration.member_removed'));
    }

    private function guardOwner(OrganizationMember $member): void
    {
        if ($member->role === OrganizationRole::Owner) {
            throw new DomainException(__('collaboration.owner_immutable'), 422);
        }
    }
}
