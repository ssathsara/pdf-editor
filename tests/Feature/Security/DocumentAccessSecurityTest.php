<?php

namespace Tests\Feature\Security;

use App\Enums\ShareRole;
use App\Models\Document;
use App\Models\DocumentShare;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Tests\Support\PdfFixtures;
use Tests\TestCase;

/**
 * Cross-tenant isolation (IDOR) tests. Every document endpoint must refuse
 * a user with no grant, and must reveal nothing (404, not 403).
 */
class DocumentAccessSecurityTest extends TestCase
{
    private User $owner;

    private User $intruder;

    private string $documentId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = $this->createUser();
        $this->intruder = $this->createUser();
        $file = UploadedFile::fake()->createWithContent('secret.pdf', PdfFixtures::make(['Company B confidential contract']));
        $this->documentId = $this->actingAs($this->owner)->post('/api/v1/documents', ['file' => $file])->json('data.id');
    }

    public function test_user_a_cannot_access_user_b_document_on_any_endpoint(): void
    {
        $id = $this->documentId;
        $this->actingAs($this->intruder);

        $this->getJson("/api/v1/documents/{$id}")->assertNotFound();
        $this->get("/api/v1/documents/{$id}/file")->assertNotFound();
        $this->get("/api/v1/documents/{$id}/file?disposition=attachment")->assertNotFound();
        $this->getJson("/api/v1/documents/{$id}/pages")->assertNotFound();
        $this->getJson("/api/v1/documents/{$id}/activity")->assertNotFound();
        $this->putJson("/api/v1/documents/{$id}", ['title' => 'pwned'])->assertNotFound();
        $this->putJson("/api/v1/documents/{$id}/tags", ['tags' => ['x']])->assertNotFound();
        $this->deleteJson("/api/v1/documents/{$id}")->assertNotFound();
        $this->deleteJson("/api/v1/documents/{$id}/force")->assertNotFound();
        $this->postJson("/api/v1/documents/{$id}/duplicate")->assertNotFound();
        $this->postJson("/api/v1/documents/{$id}/favorite")->assertNotFound();

        $this->assertSame('secret', Document::find($id)->title);
    }

    public function test_foreign_documents_never_appear_in_listings_or_search(): void
    {
        $this->actingAs($this->intruder);

        foreach (['mine', 'shared', 'recent', 'favorites', 'trash', 'archived', 'all'] as $scope) {
            $this->getJson("/api/v1/documents?scope={$scope}")->assertOk()->assertJsonCount(0, 'data');
        }
        $this->getJson('/api/v1/search?q=confidential')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/search?q=secret')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_viewer_share_can_view_but_not_edit_delete_or_share(): void
    {
        DocumentShare::create([
            'document_id' => $this->documentId, 'shared_with_user_id' => $this->intruder->id,
            'role' => ShareRole::Viewer, 'can_download' => false, 'shared_by' => $this->owner->id,
        ]);
        $id = $this->documentId;
        $this->actingAs($this->intruder);

        $this->getJson("/api/v1/documents/{$id}")->assertOk()->assertJsonPath('data.permissions', ['view']);
        $this->get("/api/v1/documents/{$id}/file")->assertOk();
        $this->get("/api/v1/documents/{$id}/file?disposition=attachment")->assertForbidden();
        $this->putJson("/api/v1/documents/{$id}", ['title' => 'pwned'])->assertForbidden();
        $this->deleteJson("/api/v1/documents/{$id}")->assertForbidden();
        $this->getJson('/api/v1/documents?scope=shared')->assertJsonCount(1, 'data');
    }

    public function test_expired_share_grants_nothing(): void
    {
        DocumentShare::create([
            'document_id' => $this->documentId, 'shared_with_user_id' => $this->intruder->id,
            'role' => ShareRole::Editor, 'can_download' => true, 'shared_by' => $this->owner->id,
            'expires_at' => now()->subMinute(),
        ]);

        $this->actingAs($this->intruder)->getJson("/api/v1/documents/{$this->documentId}")->assertNotFound();
        $this->actingAs($this->intruder)->getJson('/api/v1/documents?scope=shared')->assertJsonCount(0, 'data');
    }

    public function test_intruder_cannot_move_document_into_their_folder_or_use_foreign_folder(): void
    {
        $folder = $this->actingAs($this->owner)->postJson('/api/v1/folders', ['name' => 'Private'])->json('data');

        $this->actingAs($this->intruder)->getJson("/api/v1/folders/{$folder['id']}")->assertNotFound();
        $this->actingAs($this->intruder)->deleteJson("/api/v1/folders/{$folder['id']}")->assertNotFound();

        $file = UploadedFile::fake()->createWithContent('x.pdf', PdfFixtures::make(['x']));
        $this->actingAs($this->intruder)->post('/api/v1/documents', ['file' => $file, 'folder_id' => $folder['id']])
            ->assertNotFound(); // folder is not in the intruder's workspace
    }

    public function test_organization_admin_governs_member_documents(): void
    {
        $organization = $this->organizationOf($this->owner);
        $admin = $this->createUser();
        $organization->memberships()->create(['user_id' => $admin->id, 'role' => 'admin', 'joined_at' => now()]);

        $this->actingAs($admin)->getJson("/api/v1/documents/{$this->documentId}")->assertOk();
    }
}
