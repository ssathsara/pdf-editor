<?php

namespace Tests\Feature\Collaboration;

use App\Models\DocumentShare;
use App\Models\Organization;
use App\Models\OrganizationInvitation;
use App\Models\User;
use App\Notifications\CommentNotification;
use App\Notifications\WorkspaceInvitationNotification;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Tests\Support\PdfFixtures;
use Tests\TestCase;

class CollaborationTest extends TestCase
{
    private User $owner;

    private string $documentId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = $this->createUser(plan: 'business');
        $file = UploadedFile::fake()->createWithContent('plan.pdf', PdfFixtures::make(['Page one', 'Page two']));
        $this->documentId = $this->actingAs($this->owner)->post('/api/v1/documents', ['file' => $file])->json('data.id');
    }

    private function reviewer(): User
    {
        $user = $this->createUser();
        DocumentShare::create(['document_id' => $this->documentId, 'shared_with_user_id' => $user->id, 'role' => 'reviewer', 'shared_by' => $this->owner->id]);

        return $user;
    }

    public function test_comment_thread_with_reply_resolve_and_reopen(): void
    {
        Notification::fake();
        $reviewer = $this->reviewer();

        $comment = $this->actingAs($reviewer)->postJson("/api/v1/documents/{$this->documentId}/comments", [
            'body' => 'Please update this section.', 'page_number' => 2, 'x' => 120.5, 'y' => 300,
        ])->assertCreated()->assertJsonPath('data.page_number', 2)->json('data');

        Notification::assertSentTo($this->owner, CommentNotification::class, fn ($n) => $n->type === 'comment_created');

        $this->actingAs($this->owner)->postJson("/api/v1/comments/{$comment['id']}/replies", ['body' => 'Done.'])
            ->assertCreated()->assertJsonCount(1, 'data.replies');
        Notification::assertSentTo($reviewer, CommentNotification::class, fn ($n) => $n->type === 'comment_replied');

        $this->actingAs($this->owner)->postJson("/api/v1/comments/{$comment['id']}/resolve")->assertOk()->assertJsonPath('data.resolved', true);
        $this->actingAs($reviewer)->getJson("/api/v1/documents/{$this->documentId}/comments")->assertJsonCount(0, 'data')->assertJsonPath('meta.resolved', 1);
        $this->actingAs($reviewer)->getJson("/api/v1/documents/{$this->documentId}/comments?status=resolved")->assertJsonCount(1, 'data');

        $this->actingAs($reviewer)->deleteJson("/api/v1/comments/{$comment['id']}/resolve")->assertOk()->assertJsonPath('data.resolved', false);
    }

    public function test_mentions_notify_only_people_with_access(): void
    {
        Notification::fake();
        $reviewer = $this->reviewer();
        $outsider = $this->createUser();

        $body = "@[{$reviewer->name}]({$reviewer->id}) and @[{$outsider->name}]({$outsider->id}) please check";
        $this->actingAs($this->owner)->postJson("/api/v1/documents/{$this->documentId}/comments", ['body' => $body])->assertCreated();

        Notification::assertSentTo($reviewer, CommentNotification::class, fn ($n) => $n->type === 'mention_received');
        Notification::assertNotSentTo($outsider, CommentNotification::class);
        // Mentioning someone never grants access.
        $this->actingAs($outsider)->getJson("/api/v1/documents/{$this->documentId}")->assertNotFound();

        $people = $this->actingAs($this->owner)->getJson("/api/v1/documents/{$this->documentId}/people")->assertOk()->json('data');
        $this->assertEqualsCanonicalizing([$this->owner->id, $reviewer->id], array_column($people, 'id'));
    }

    public function test_viewers_cannot_comment_and_strangers_cannot_read(): void
    {
        $viewer = $this->createUser();
        DocumentShare::create(['document_id' => $this->documentId, 'shared_with_user_id' => $viewer->id, 'role' => 'viewer', 'shared_by' => $this->owner->id]);
        $this->actingAs($viewer)->postJson("/api/v1/documents/{$this->documentId}/comments", ['body' => 'x'])->assertForbidden();
        $this->actingAs($viewer)->getJson("/api/v1/documents/{$this->documentId}/comments")->assertOk();

        $stranger = $this->createUser();
        $this->actingAs($stranger)->getJson("/api/v1/documents/{$this->documentId}/comments")->assertNotFound();
        $comment = $this->actingAs($this->owner)->postJson("/api/v1/documents/{$this->documentId}/comments", ['body' => 'secret note'])->json('data');
        $this->actingAs($stranger)->postJson("/api/v1/comments/{$comment['id']}/replies", ['body' => 'hi'])->assertNotFound();
        $this->actingAs($stranger)->deleteJson("/api/v1/comments/{$comment['id']}")->assertNotFound();
    }

    public function test_only_author_edits_and_owner_can_moderate(): void
    {
        $reviewer = $this->reviewer();
        $comment = $this->actingAs($reviewer)->postJson("/api/v1/documents/{$this->documentId}/comments", ['body' => 'first'])->json('data');

        $this->actingAs($this->owner)->putJson("/api/v1/comments/{$comment['id']}", ['body' => 'hijack'])->assertForbidden();
        $this->actingAs($reviewer)->putJson("/api/v1/comments/{$comment['id']}", ['body' => 'edited'])->assertOk()->assertJsonPath('data.body', 'edited');
        $this->actingAs($this->owner)->deleteJson("/api/v1/comments/{$comment['id']}")->assertOk();
    }

    public function test_comment_page_must_exist(): void
    {
        $this->actingAs($this->owner)->postJson("/api/v1/documents/{$this->documentId}/comments", ['body' => 'x', 'page_number' => 9])->assertStatus(422);
    }

    public function test_workspace_invitation_flow(): void
    {
        Notification::fake();
        $organization = $this->organizationOf($this->owner);

        $this->actingAs($this->owner)->postJson("/api/v1/organizations/{$organization->id}/invitations", ['emails' => ['newbie@example.com'], 'role' => 'member'])
            ->assertCreated()->assertJsonCount(1, 'data');

        $token = null;
        Notification::assertSentOnDemand(WorkspaceInvitationNotification::class, function ($n) use (&$token) {
            $token = $n->token;

            return true;
        });

        $wrong = $this->createUser(['email' => 'someone@example.com']);
        $this->actingAs($wrong)->postJson("/api/v1/invitations/{$token}/accept")->assertForbidden();

        $newbie = $this->createUser(['email' => 'newbie@example.com']);
        $this->actingAs($newbie)->postJson("/api/v1/invitations/{$token}/accept")->assertOk();
        $this->assertSame('member', $newbie->organizationRole($organization)?->value);
        $this->actingAs($newbie)->postJson("/api/v1/invitations/{$token}/accept")->assertStatus(410);
        $this->assertNotNull(OrganizationInvitation::first()->accepted_at);
    }

    public function test_members_cannot_manage_members_and_owner_is_protected(): void
    {
        $organization = $this->organizationOf($this->owner);
        $member = $this->createUser();
        $membership = $organization->memberships()->create(['user_id' => $member->id, 'role' => 'member', 'joined_at' => now()]);
        $ownerMembership = $organization->memberships()->where('user_id', $this->owner->id)->first();

        $this->actingAs($member)->postJson("/api/v1/organizations/{$organization->id}/invitations", ['emails' => ['x@example.com'], 'role' => 'admin'])->assertForbidden();
        $this->actingAs($member)->putJson("/api/v1/organizations/{$organization->id}/members/{$ownerMembership->id}", ['role' => 'member'])->assertForbidden();
        $this->actingAs($this->owner)->deleteJson("/api/v1/organizations/{$organization->id}/members/{$ownerMembership->id}")->assertStatus(422);

        $this->actingAs($this->owner)->putJson("/api/v1/organizations/{$organization->id}/members/{$membership->id}", ['role' => 'team-manager'])->assertOk();
        // Members may leave on their own.
        $this->actingAs($member)->deleteJson("/api/v1/organizations/{$organization->id}/members/{$membership->id}")->assertOk();
    }

    public function test_team_folder_grants_members_access_with_the_team_role(): void
    {
        $organization = $this->organizationOf($this->owner);
        $colleague = $this->createUser();
        $organization->memberships()->create(['user_id' => $colleague->id, 'role' => 'member', 'joined_at' => now()]);

        $team = $this->actingAs($this->owner)->postJson('/api/v1/teams', ['name' => 'Finance'])->assertCreated()->json('data');
        $this->actingAs($this->owner)->postJson("/api/v1/teams/{$team['id']}/members", ['email' => $colleague->email])->assertCreated();

        $folder = $this->actingAs($this->owner)->postJson('/api/v1/folders', ['name' => 'Budgets'])->json('data');
        $this->actingAs($this->owner)->putJson("/api/v1/documents/{$this->documentId}", ['folder_id' => $folder['id']])->assertOk();

        // Before the folder is a team folder: no access.
        $this->actingAs($colleague)->getJson("/api/v1/documents/{$this->documentId}")->assertNotFound();

        $this->actingAs($this->owner)->putJson("/api/v1/teams/{$team['id']}/folders/{$folder['id']}", ['role' => 'reviewer'])->assertOk();
        $this->actingAs($colleague)->getJson("/api/v1/documents/{$this->documentId}")->assertOk()->assertJsonPath('data.permissions', ['view', 'comment', 'download']);
        $this->actingAs($colleague)->getJson('/api/v1/documents?scope=shared')->assertJsonCount(1, 'data');

        // People outside the workspace can never be added to a team.
        $outsider = $this->createUser();
        $this->actingAs($this->owner)->postJson("/api/v1/teams/{$team['id']}/members", ['email' => $outsider->email])->assertStatus(422);

        // Removing the member removes access.
        $this->actingAs($this->owner)->deleteJson("/api/v1/teams/{$team['id']}/members/{$colleague->id}")->assertOk();
        $this->actingAs($colleague)->getJson("/api/v1/documents/{$this->documentId}")->assertNotFound();
    }

    public function test_teams_require_business_plan(): void
    {
        $free = $this->createUser();
        $this->actingAs($free)->postJson('/api/v1/teams', ['name' => 'Sales'])->assertStatus(402)->assertJsonPath('errors.feature', 'team_workspaces');
    }

    public function test_teams_are_invisible_outside_the_workspace(): void
    {
        $team = $this->actingAs($this->owner)->postJson('/api/v1/teams', ['name' => 'HR'])->json('data');
        $stranger = $this->createUser();
        $this->actingAs($stranger)->getJson("/api/v1/teams/{$team['id']}")->assertNotFound();
        $this->actingAs($stranger)->postJson("/api/v1/teams/{$team['id']}/members", ['email' => $stranger->email])->assertForbidden();
        $this->assertNotNull(Organization::find($this->organizationOf($this->owner)->id));
    }
}
