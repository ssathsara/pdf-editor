<?php

namespace Tests\Feature\Documents;

use App\Enums\ShareRole;
use App\Jobs\ApplyPageOperations;
use App\Models\Document;
use App\Models\DocumentShare;
use App\Models\User;
use App\Services\Pdf\PdfEngine;
use App\Services\Storage\DocumentStorage;
use App\Services\Storage\TemporaryFiles;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Tests\Support\PdfFixtures;
use Tests\TestCase;

class EditorTest extends TestCase
{
    private User $user;

    private Document $document;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = $this->createUser(plan: 'pro');
        $file = UploadedFile::fake()->createWithContent('contract.pdf', PdfFixtures::make(['Page one body', 'Page two body', 'Page three body']));
        $id = $this->actingAs($this->user)->post('/api/v1/documents', ['file' => $file])->json('data.id');
        $this->document = Document::findOrFail($id);
    }

    private function textObject(string $text, int $page = 1): array
    {
        return [
            'id' => (string) Str::uuid(),
            'page' => $page,
            'type' => 'text',
            'geometry' => ['x' => 72, 'y' => 400, 'width' => 300, 'height' => 24, 'rotation' => 0],
            'properties' => ['text' => $text, 'fontSize' => 14, 'color' => '#111111'],
            'zIndex' => 1,
        ];
    }

    private function currentText(Document $document, int $page = 1): string
    {
        $temp = new TemporaryFiles;
        $local = app(DocumentStorage::class)->toLocalTemp($document->fresh()->currentVersion, $temp);
        $text = app(PdfEngine::class)->extractText($local)[$page] ?? '';
        $temp->cleanup();

        return $text;
    }

    public function test_full_edit_flow_creates_a_new_version_and_keeps_the_original(): void
    {
        $original = $this->document->current_version_id;

        $state = $this->actingAs($this->user)->getJson("/api/v1/documents/{$this->document->id}/editor-state")
            ->assertOk()->assertJsonPath('data.revision', 0)->json('data');

        // Upload an image asset for the editor.
        $asset = $this->actingAs($this->user)->post("/api/v1/documents/{$this->document->id}/assets", [
            'file' => UploadedFile::fake()->createWithContent('logo.png', PdfFixtures::png(60, 30)),
        ])->assertCreated()->json('data');

        $objects = [
            $this->textObject('Approved by legal'),
            ['id' => (string) Str::uuid(), 'page' => 1, 'type' => 'image', 'assetId' => $asset['id'],
                'geometry' => ['x' => 400, 'y' => 60, 'width' => 120, 'height' => 60, 'rotation' => 0], 'properties' => ['opacity' => 1]],
            ['id' => (string) Str::uuid(), 'page' => 2, 'type' => 'highlight',
                'geometry' => ['x' => 72, 'y' => 72, 'width' => 200, 'height' => 16], 'properties' => []],
        ];

        $this->actingAs($this->user)->putJson("/api/v1/documents/{$this->document->id}/editor-state", [
            'revision' => $state['revision'], 'base_version_id' => $state['base_version_id'], 'objects' => $objects,
        ])->assertOk()->assertJsonPath('data.revision', 1);

        $this->actingAs($this->user)->getJson("/api/v1/documents/{$this->document->id}/editor-state")
            ->assertJsonCount(3, 'data.objects')->assertJsonFragment(['text' => 'Approved by legal']);

        $job = $this->actingAs($this->user)->postJson("/api/v1/documents/{$this->document->id}/versions", [
            'from' => 'editor', 'base_version_id' => $state['base_version_id'],
        ])->assertStatus(202)->json('data');

        $this->actingAs($this->user)->getJson("/api/v1/jobs/{$job['id']}")->assertOk()->assertJsonPath('data.status', 'completed');

        $document = $this->document->fresh();
        $this->assertNotSame($original, $document->current_version_id);
        $this->assertStringContainsString('Approved by legal', $this->currentText($document));
        $this->assertStringContainsString('Page one body', $this->currentText($document));

        // Objects were baked in and cleared; history keeps both versions.
        $this->actingAs($this->user)->getJson("/api/v1/documents/{$document->id}/editor-state")->assertJsonCount(0, 'data.objects');
        $this->actingAs($this->user)->getJson("/api/v1/documents/{$document->id}/versions")
            ->assertOk()->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.source', 'edit')->assertJsonPath('data.0.is_current', true)
            ->assertJsonPath('data.1.source', 'upload');
    }

    public function test_stale_revision_returns_conflict(): void
    {
        $url = "/api/v1/documents/{$this->document->id}/editor-state";
        $base = $this->document->current_version_id;

        $this->actingAs($this->user)->putJson($url, ['revision' => 0, 'base_version_id' => $base, 'objects' => [$this->textObject('tab A')]])->assertOk();
        $this->actingAs($this->user)->putJson($url, ['revision' => 0, 'base_version_id' => $base, 'objects' => [$this->textObject('tab B')]])
            ->assertStatus(409)->assertJsonPath('errors.revision', 1);
    }

    public function test_editor_state_validation(): void
    {
        $url = "/api/v1/documents/{$this->document->id}/editor-state";
        $base = $this->document->current_version_id;

        $this->actingAs($this->user)->putJson($url, ['revision' => 0, 'base_version_id' => $base, 'objects' => [
            ['id' => 'not-a-uuid', 'page' => 1, 'type' => 'script', 'geometry' => ['x' => 'a'], 'properties' => []],
        ]])->assertStatus(422)->assertJsonValidationErrors(['objects.0.id', 'objects.0.type', 'objects.0.geometry.x']);

        $this->actingAs($this->user)->putJson($url, ['revision' => 0, 'base_version_id' => $base, 'objects' => [$this->textObject('x', 99)]])
            ->assertStatus(422);
    }

    public function test_foreign_asset_ids_are_rejected(): void
    {
        $other = $this->createUser(plan: 'pro');
        $file = UploadedFile::fake()->createWithContent('x.pdf', PdfFixtures::make(['x']));
        $otherDoc = $this->actingAs($other)->post('/api/v1/documents', ['file' => $file])->json('data.id');
        $asset = $this->actingAs($other)->post("/api/v1/documents/{$otherDoc}/assets", [
            'file' => UploadedFile::fake()->createWithContent('a.png', PdfFixtures::png()),
        ])->json('data.id');

        $object = [...$this->textObject('x'), 'type' => 'image', 'assetId' => $asset];
        $this->actingAs($this->user)->putJson("/api/v1/documents/{$this->document->id}/editor-state", [
            'revision' => 0, 'base_version_id' => $this->document->current_version_id, 'objects' => [$object],
        ])->assertStatus(422);

        // And the asset itself is not readable through someone else's document.
        $this->actingAs($this->user)->get("/api/v1/documents/{$this->document->id}/assets/{$asset}")->assertNotFound();
    }

    public function test_viewer_cannot_save_edits_or_upload_assets(): void
    {
        $viewer = $this->createUser();
        DocumentShare::create(['document_id' => $this->document->id, 'shared_with_user_id' => $viewer->id, 'role' => ShareRole::Viewer, 'shared_by' => $this->user->id]);

        $this->actingAs($viewer)->getJson("/api/v1/documents/{$this->document->id}/editor-state")->assertOk();
        $this->actingAs($viewer)->putJson("/api/v1/documents/{$this->document->id}/editor-state", [
            'revision' => 0, 'base_version_id' => $this->document->current_version_id, 'objects' => [],
        ])->assertForbidden();
        $this->actingAs($viewer)->post("/api/v1/documents/{$this->document->id}/assets", ['file' => UploadedFile::fake()->createWithContent('a.png', PdfFixtures::png())])
            ->assertForbidden();
    }

    public function test_asset_upload_rejects_non_images(): void
    {
        $this->actingAs($this->user)->post("/api/v1/documents/{$this->document->id}/assets", [
            'file' => UploadedFile::fake()->createWithContent('evil.png', '<svg onload="alert(1)"></svg>'),
        ])->assertStatus(422);
    }

    public function test_saved_signatures_can_be_placed_as_document_assets(): void
    {
        $signature = $this->actingAs($this->user)->post('/api/v1/me/signatures', [
            'file' => UploadedFile::fake()->createWithContent('sig.png', PdfFixtures::png(200, 60, [20, 20, 20])),
            'kind' => 'signature', 'method' => 'draw', 'is_default' => '1',
        ])->assertCreated()->json('data');

        $this->actingAs($this->user)->getJson('/api/v1/me/signatures')->assertJsonCount(1, 'data');
        $this->actingAs($this->user)->get("/api/v1/me/signatures/{$signature['id']}/image")->assertOk()->assertHeader('Content-Type', 'image/png');

        $this->actingAs($this->user)->postJson("/api/v1/documents/{$this->document->id}/assets", ['signature_id' => $signature['id']])
            ->assertCreated()->assertJsonPath('data.type', 'signature');

        // Another user's signature cannot be used.
        $other = $this->createUser();
        $this->actingAs($other)->get("/api/v1/me/signatures/{$signature['id']}/image")->assertNotFound();
    }

    public function test_page_operations_reorder_rotate_delete(): void
    {
        $job = $this->actingAs($this->user)->postJson("/api/v1/documents/{$this->document->id}/pages/operations", [
            'operations' => [
                ['type' => 'move', 'from' => 3, 'to' => 1],
                ['type' => 'delete', 'page' => 3],
                ['type' => 'rotate', 'page' => 1, 'angle' => 90],
            ],
        ])->assertStatus(202)->json('data');

        $this->actingAs($this->user)->getJson("/api/v1/jobs/{$job['id']}")->assertJsonPath('data.status', 'completed');
        $document = $this->document->fresh();
        $this->assertSame(2, $document->page_count);
        $this->assertStringContainsString('Page three', $this->currentText($document, 1));
        $this->assertStringContainsString('Page one', $this->currentText($document, 2));
    }

    public function test_page_operation_planner(): void
    {
        [$order, $rotations] = ApplyPageOperations::plan(4, [
            ['type' => 'move', 'from' => 4, 'to' => 1],
            ['type' => 'rotate', 'page' => 1, 'angle' => 90],
            ['type' => 'rotate', 'page' => 1, 'angle' => 270],
            ['type' => 'delete', 'page' => 2],
        ]);
        $this->assertSame([4, 2, 3], $order);
        $this->assertSame([4 => 0], $rotations);

        $this->expectException(\App\Exceptions\DomainException::class);
        ApplyPageOperations::plan(1, [['type' => 'delete', 'page' => 1]]);
    }

    public function test_restore_creates_new_version_from_old_bytes(): void
    {
        $firstVersion = $this->document->current_version_id;
        $this->actingAs($this->user)->putJson("/api/v1/documents/{$this->document->id}/editor-state", [
            'revision' => 0, 'base_version_id' => $firstVersion, 'objects' => [$this->textObject('Temporary edit')],
        ]);
        $this->actingAs($this->user)->postJson("/api/v1/documents/{$this->document->id}/versions", ['from' => 'editor', 'base_version_id' => $firstVersion]);
        $this->assertStringContainsString('Temporary edit', $this->currentText($this->document));

        $this->actingAs($this->user)->postJson("/api/v1/documents/{$this->document->id}/versions/{$firstVersion}/restore")
            ->assertCreated()->assertJsonPath('data.number', 3)->assertJsonPath('data.source', 'restore');

        $this->assertStringNotContainsString('Temporary edit', $this->currentText($this->document));
    }
}
