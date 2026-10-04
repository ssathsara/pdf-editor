<?php

namespace Tests\Feature\Sharing;

use App\Mail\DocumentEmail;
use App\Models\Document;
use App\Models\DocumentShare;
use App\Models\EmailLog;
use App\Models\ShareLink;
use App\Models\User;
use App\Notifications\DocumentSharedNotification;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\Support\PdfFixtures;
use Tests\TestCase;

class SharingTest extends TestCase
{
    private User $owner;

    private string $documentId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = $this->createUser(plan: 'pro');
        $file = UploadedFile::fake()->createWithContent('nda.pdf', PdfFixtures::make(['Mutual NDA text']));
        $this->documentId = $this->actingAs($this->owner)->post('/api/v1/documents', ['file' => $file])->json('data.id');
    }

    private function createLink(array $options = []): array
    {
        return $this->actingAs($this->owner)->postJson("/api/v1/documents/{$this->documentId}/share-links", ['permission' => 'view', ...$options])
            ->assertCreated()->json('data');
    }

    private function token(array $link): string
    {
        return basename($link['url']);
    }

    /** Anonymous visitor with its own session (logs any user out first). */
    private function asGuest(): static
    {
        $this->app['auth']->forgetGuards();
        $this->flushSession();

        return $this;
    }

    public function test_share_with_registered_user_grants_role_and_notifies(): void
    {
        Notification::fake();
        $colleague = $this->createUser(['email' => 'colleague@example.com']);

        $this->actingAs($this->owner)->postJson("/api/v1/documents/{$this->documentId}/shares", [
            'emails' => ['Colleague@example.com'], 'role' => 'editor', 'can_download' => false, 'message' => 'Please review',
        ])->assertCreated()->assertJsonPath('data.0.type', 'user')->assertJsonPath('data.0.role', 'editor');

        Notification::assertSentTo($colleague, DocumentSharedNotification::class);
        $this->actingAs($colleague)->getJson("/api/v1/documents/{$this->documentId}")
            ->assertOk()->assertJsonPath('data.permissions', ['view', 'edit', 'comment']);
        $this->actingAs($colleague)->getJson('/api/v1/documents?scope=shared')->assertJsonCount(1, 'data');
    }

    public function test_share_with_unknown_email_becomes_invite_and_converts_on_signup(): void
    {
        Notification::fake();
        $this->actingAs($this->owner)->postJson("/api/v1/documents/{$this->documentId}/shares", ['emails' => ['new@example.com'], 'role' => 'viewer'])
            ->assertCreated()->assertJsonPath('data.0.type', 'invite');
        Notification::assertSentOnDemand(DocumentSharedNotification::class);

        $this->app['auth']->forgetGuards();
        $this->postJson('/api/v1/auth/register', ['name' => 'New Person', 'email' => 'new@example.com', 'password' => 'secret123', 'password_confirmation' => 'secret123'])->assertCreated();
        $newcomer = User::where('email', 'new@example.com')->first();
        $this->actingAs($newcomer)->getJson("/api/v1/documents/{$this->documentId}")->assertOk();
    }

    public function test_only_people_with_share_permission_can_manage_sharing(): void
    {
        $editor = $this->createUser();
        DocumentShare::create(['document_id' => $this->documentId, 'shared_with_user_id' => $editor->id, 'role' => 'editor', 'shared_by' => $this->owner->id]);

        $this->actingAs($editor)->getJson("/api/v1/documents/{$this->documentId}/shares")->assertForbidden();
        $this->actingAs($editor)->postJson("/api/v1/documents/{$this->documentId}/share-links", ['permission' => 'view'])->assertForbidden();

        $stranger = $this->createUser();
        $this->actingAs($stranger)->postJson("/api/v1/documents/{$this->documentId}/shares", ['emails' => ['x@example.com'], 'role' => 'viewer'])->assertNotFound();
    }

    public function test_update_and_revoke_share(): void
    {
        Notification::fake();
        $colleague = $this->createUser();
        $share = $this->actingAs($this->owner)->postJson("/api/v1/documents/{$this->documentId}/shares", ['emails' => [$colleague->email], 'role' => 'viewer'])->json('data.0');

        $this->actingAs($this->owner)->putJson("/api/v1/documents/{$this->documentId}/shares/{$share['id']}", ['role' => 'reviewer'])->assertJsonPath('data.role', 'reviewer');
        $this->actingAs($this->owner)->deleteJson("/api/v1/documents/{$this->documentId}/shares/{$share['id']}")->assertOk();
        $this->actingAs($colleague)->getJson("/api/v1/documents/{$this->documentId}")->assertNotFound();
    }

    public function test_share_link_token_is_random_and_hashed(): void
    {
        $link = $this->createLink();
        $token = $this->token($link);

        $this->assertGreaterThanOrEqual(43, strlen($token));
        $row = ShareLink::find($link['id']);
        $this->assertSame(hash('sha256', $token), $row->token_hash);
        $this->assertStringNotContainsString($this->documentId, $link['url']);
        $this->assertNotSame($token, $row->getRawOriginal('token_encrypted'));
    }

    public function test_anonymous_view_link_allows_viewing_but_not_downloading(): void
    {
        $token = $this->token($this->createLink(['allow_download' => false]));

        $this->asGuest()->getJson("/api/v1/public/links/{$token}")
            ->assertOk()->assertJsonPath('data.document.title', 'nda')->assertJsonPath('data.requires_password', false);
        $this->get("/api/v1/public/links/{$token}/file")->assertOk();
        $this->get("/api/v1/public/links/{$token}/file?disposition=attachment")->assertForbidden();

        // The link does not open the rest of the API.
        $this->getJson("/api/v1/documents/{$this->documentId}")->assertUnauthorized();
    }

    public function test_download_link(): void
    {
        $token = $this->token($this->createLink(['allow_download' => true]));
        $response = $this->asGuest()->get("/api/v1/public/links/{$token}/file?disposition=attachment");
        $response->assertOk();
        $this->assertStringStartsWith('%PDF', $response->streamedContent());
        $this->assertDatabaseHas('document_activity_logs', ['document_id' => $this->documentId, 'event' => 'document.downloaded']);
    }

    public function test_expired_link_fails(): void
    {
        $link = $this->createLink(['expires_at' => now()->addDay()->toIso8601String()]);
        ShareLink::whereKey($link['id'])->update(['expires_at' => now()->subMinute()]);

        $this->asGuest()->getJson('/api/v1/public/links/'.$this->token($link))->assertStatus(410)->assertJsonPath('errors.reason', 'expired');
        $this->get('/api/v1/public/links/'.$this->token($link).'/file')->assertStatus(410);
    }

    public function test_revoked_link_fails(): void
    {
        $link = $this->createLink();
        $this->actingAs($this->owner)->deleteJson("/api/v1/documents/{$this->documentId}/share-links/{$link['id']}")->assertOk();

        $this->asGuest()->getJson('/api/v1/public/links/'.$this->token($link))->assertStatus(410)->assertJsonPath('errors.reason', 'revoked');
    }

    public function test_trashing_a_document_revokes_its_links(): void
    {
        $link = $this->createLink();
        $this->actingAs($this->owner)->deleteJson("/api/v1/documents/{$this->documentId}")->assertOk();
        $this->asGuest()->getJson('/api/v1/public/links/'.$this->token($link))->assertStatus(410);
    }

    public function test_unknown_token_is_404(): void
    {
        $this->getJson('/api/v1/public/links/'.str_repeat('a', 43))->assertNotFound();
    }

    public function test_access_limit_counts_once_per_session(): void
    {
        $token = $this->token($this->createLink(['max_access_count' => 2]));

        $this->asGuest()->getJson("/api/v1/public/links/{$token}")->assertOk();
        $this->getJson("/api/v1/public/links/{$token}")->assertOk(); // same session: not counted again
        $this->asGuest()->getJson("/api/v1/public/links/{$token}")->assertOk(); // second visitor
        $this->asGuest()->getJson("/api/v1/public/links/{$token}")->assertStatus(410)->assertJsonPath('errors.reason', 'exhausted');
        $this->assertSame(2, ShareLink::first()->access_count);
    }

    public function test_password_protected_link(): void
    {
        $token = $this->token($this->createLink(['password' => 'open-sesame']));

        $this->asGuest()->getJson("/api/v1/public/links/{$token}")->assertOk()
            ->assertJsonPath('data.requires_password', true)->assertJsonMissingPath('data.document');
        $this->get("/api/v1/public/links/{$token}/file")->assertForbidden();

        $this->postJson("/api/v1/public/links/{$token}/unlock", ['password' => 'wrong'])->assertStatus(422);
        $this->postJson("/api/v1/public/links/{$token}/unlock", ['password' => 'open-sesame'])->assertOk();
        $this->get("/api/v1/public/links/{$token}/file")->assertOk();
    }

    public function test_edit_link_grants_editor_only_after_signed_in_claim(): void
    {
        $token = $this->token($this->createLink(['permission' => 'edit']));
        $visitor = $this->createUser();

        // Anonymous: view only, no editing API access.
        $this->asGuest()->postJson("/api/v1/public/links/{$token}/claim")->assertUnauthorized();

        // Public link routes use the session ("web") guard; earlier Sanctum calls in this
        // test switched the default guard, so authenticate on "web" explicitly.
        $this->actingAs($visitor, 'web')->postJson("/api/v1/public/links/{$token}/claim")->assertOk()->assertJsonPath('data.role', 'editor');
        $this->actingAs($visitor)->getJson("/api/v1/documents/{$this->documentId}")->assertOk()->assertJsonPath('data.permissions', ['view', 'edit', 'comment']);
    }

    public function test_email_sharing_is_queued_logged_and_sent(): void
    {
        Mail::fake();
        $this->actingAs($this->owner)->postJson("/api/v1/documents/{$this->documentId}/email", [
            'to' => ['a@example.com', 'b@example.com'], 'subject' => 'NDA for review', 'message' => 'Hi', 'attach_pdf' => true, 'include_link' => true,
        ])->assertStatus(202)->assertJsonCount(2, 'data');

        Mail::assertSent(DocumentEmail::class, 2);
        Mail::assertSent(DocumentEmail::class, fn (DocumentEmail $m) => $m->attachmentPath !== null && str_contains((string) $m->linkUrl, '/s/'));
        $this->assertSame(2, EmailLog::where('status', 'sent')->count());
        $this->actingAs($this->owner)->getJson("/api/v1/documents/{$this->documentId}/emails")->assertJsonCount(2, 'data');
    }

    public function test_notifications_inbox(): void
    {
        $colleague = $this->createUser();
        $this->actingAs($this->owner)->postJson("/api/v1/documents/{$this->documentId}/shares", ['emails' => [$colleague->email], 'role' => 'viewer']);

        $this->actingAs($colleague)->getJson('/api/v1/notifications')->assertOk()
            ->assertJsonPath('meta.unread', 1)->assertJsonPath('data.0.data.type', 'document_shared');
        $this->actingAs($colleague)->postJson('/api/v1/notifications/read')->assertOk();
        $this->actingAs($colleague)->getJson('/api/v1/notifications')->assertJsonPath('meta.unread', 0);

        // Opting out of email keeps in-app only.
        $this->actingAs($colleague)->putJson('/api/v1/me/notification-preferences', ['preferences' => ['document_shared' => ['email' => false, 'in_app' => true]]])
            ->assertOk()->assertJsonPath('data.document_shared.email', false);
    }
}
