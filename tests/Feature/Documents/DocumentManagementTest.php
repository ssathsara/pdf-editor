<?php

namespace Tests\Feature\Documents;

use App\Models\Document;
use App\Models\DocumentPage;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Support\PdfFixtures;
use Tests\TestCase;

class DocumentManagementTest extends TestCase
{
    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = $this->createUser(plan: 'pro');
    }

    private function upload(User $user, array $pages = ['Hello contract'], string $name = 'contract.pdf', array $extra = []): array
    {
        $file = UploadedFile::fake()->createWithContent($name, PdfFixtures::make($pages));

        return $this->actingAs($user)->post('/api/v1/documents', ['file' => $file, ...$extra])->assertCreated()->json('data');
    }

    public function test_upload_stores_private_version_and_processes_pages(): void
    {
        $data = $this->upload($this->user, ['Page one text', 'Page two text']);

        $this->assertSame('contract', $data['title']);
        $this->assertSame('pdf', $data['kind']);
        $this->assertContains('edit', $data['permissions']);
        $this->assertArrayNotHasKey('storage_path', $data['current_version'] ?? []);

        $document = Document::findOrFail($data['id']);
        $this->assertSame('ready', $document->status->value); // queue is sync in tests
        $this->assertSame(2, $document->page_count);
        Storage::disk('documents')->assertExists($document->currentVersion->storage_path);
        $this->assertStringContainsString('Page two', DocumentPage::where('document_id', $document->id)->where('page_number', 2)->value('text'));
        $this->assertGreaterThan(0, $this->organizationOf($this->user)->fresh()->storage_used_bytes);

        $this->actingAs($this->user)->getJson("/api/v1/documents/{$document->id}/pages")
            ->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('data.0.width', 595.28);
    }

    public function test_upload_rejects_spoofed_mime_types(): void
    {
        // Claims to be a PDF but is actually a PHP script.
        $file = UploadedFile::fake()->createWithContent('invoice.pdf', '<?php echo "pwned";');

        $this->actingAs($this->user)->post('/api/v1/documents', ['file' => $file])
            ->assertStatus(422)->assertJsonPath('success', false);

        // Real PNG renamed to .pdf.
        $png = UploadedFile::fake()->createWithContent('image.pdf', PdfFixtures::png());
        $this->actingAs($this->user)->post('/api/v1/documents', ['file' => $png])->assertStatus(422);

        $this->assertSame(0, Document::count());
    }

    public function test_image_uploads_are_accepted(): void
    {
        $file = UploadedFile::fake()->createWithContent('scan.png', PdfFixtures::png(300, 400));
        $data = $this->actingAs($this->user)->post('/api/v1/documents', ['file' => $file])->assertCreated()->json('data');

        $this->assertSame('image', $data['kind']);
        $this->assertSame(1, Document::find($data['id'])->page_count);
    }

    public function test_duplicate_detection(): void
    {
        $this->upload($this->user, ['Same bytes']);
        $file = UploadedFile::fake()->createWithContent('again.pdf', PdfFixtures::make(['Same bytes']));

        // FPDF embeds a timestamp, so compare against a byte-identical file.
        $bytes = Storage::disk('documents')->get(Document::first()->currentVersion->storage_path);
        $again = UploadedFile::fake()->createWithContent('again.pdf', $bytes);
        $this->actingAs($this->user)->post('/api/v1/documents', ['file' => $again])
            ->assertStatus(409)->assertJsonStructure(['errors' => ['duplicate_of' => ['id', 'title']]]);

        $this->actingAs($this->user)->post('/api/v1/documents', ['file' => $again, 'allow_duplicate' => '1'])->assertCreated();
    }

    public function test_free_plan_document_quota_is_enforced(): void
    {
        $free = $this->createUser();
        for ($i = 0; $i < 5; $i++) {
            $this->upload($free, ["doc {$i}"], "doc{$i}.pdf");
        }

        $file = UploadedFile::fake()->createWithContent('sixth.pdf', PdfFixtures::make(['sixth']));
        $this->actingAs($free)->post('/api/v1/documents', ['file' => $file])
            ->assertStatus(402)->assertJsonPath('errors.limit', 'documents');
    }

    public function test_chunked_upload_assembles_file(): void
    {
        config(['docspace.uploads.chunk_size_mb' => 1]);
        $bytes = PdfFixtures::make(array_fill(0, 3, str_repeat('Lorem ipsum dolor sit amet. ', 40)));
        $chunkSize = 1024 * 1024;

        $init = $this->actingAs($this->user)->postJson('/api/v1/uploads', [
            'filename' => 'big.pdf', 'total_bytes' => strlen($bytes),
        ])->assertCreated()->json('data');

        foreach (str_split($bytes, $chunkSize) as $i => $part) {
            $this->actingAs($this->user)->post("/api/v1/uploads/{$init['id']}/chunks/{$i}", [
                'chunk' => UploadedFile::fake()->createWithContent("part{$i}", $part),
            ])->assertOk();
        }

        $this->actingAs($this->user)->postJson("/api/v1/uploads/{$init['id']}/complete")
            ->assertCreated()->assertJsonPath('data.title', 'big');
    }

    public function test_chunked_upload_reports_missing_chunks_and_is_owner_only(): void
    {
        config(['docspace.uploads.chunk_size_mb' => 1]);
        $init = $this->actingAs($this->user)->postJson('/api/v1/uploads', ['filename' => 'x.pdf', 'total_bytes' => 3 * 1024 * 1024])->json('data');

        $this->actingAs($this->user)->postJson("/api/v1/uploads/{$init['id']}/complete")
            ->assertStatus(422)->assertJsonPath('errors.missing_chunks', [0, 1, 2]);

        $other = $this->createUser();
        $this->actingAs($other)->post("/api/v1/uploads/{$init['id']}/chunks/0", ['chunk' => UploadedFile::fake()->create('p', 1)])
            ->assertNotFound();
    }

    public function test_rename_tag_favorite_archive(): void
    {
        $doc = $this->upload($this->user);

        $this->actingAs($this->user)->putJson("/api/v1/documents/{$doc['id']}", ['title' => 'Master Services Agreement'])
            ->assertOk()->assertJsonPath('data.title', 'Master Services Agreement');

        $this->actingAs($this->user)->putJson("/api/v1/documents/{$doc['id']}/tags", ['tags' => ['Legal', 'legal', ' 2026 ']])
            ->assertOk()->assertJsonCount(2, 'data');

        $this->actingAs($this->user)->postJson("/api/v1/documents/{$doc['id']}/favorite")->assertOk();
        $this->actingAs($this->user)->getJson('/api/v1/documents?scope=favorites')->assertOk()->assertJsonCount(1, 'data');
        $this->actingAs($this->user)->getJson('/api/v1/documents?tag=legal')->assertOk()->assertJsonCount(1, 'data');

        $this->actingAs($this->user)->postJson("/api/v1/documents/{$doc['id']}/archive")->assertOk();
        $this->actingAs($this->user)->getJson('/api/v1/documents')->assertJsonCount(0, 'data');
        $this->actingAs($this->user)->getJson('/api/v1/documents?scope=archived')->assertJsonCount(1, 'data');
    }

    public function test_folders_move_and_cycle_protection(): void
    {
        $doc = $this->upload($this->user);
        $parent = $this->actingAs($this->user)->postJson('/api/v1/folders', ['name' => 'Contracts'])->assertCreated()->json('data');
        $child = $this->actingAs($this->user)->postJson('/api/v1/folders', ['name' => '2026', 'parent_id' => $parent['id']])->assertCreated()->json('data');

        $this->actingAs($this->user)->putJson("/api/v1/documents/{$doc['id']}", ['folder_id' => $child['id']])->assertOk();
        $this->actingAs($this->user)->getJson("/api/v1/documents?folder_id={$child['id']}")->assertJsonCount(1, 'data');
        $this->actingAs($this->user)->getJson('/api/v1/documents?folder_id=root')->assertJsonCount(0, 'data');

        $this->actingAs($this->user)->putJson("/api/v1/folders/{$parent['id']}", ['parent_id' => $child['id']])->assertStatus(422);

        $this->actingAs($this->user)->getJson("/api/v1/folders/{$child['id']}")
            ->assertOk()->assertJsonPath('data.breadcrumbs.0.name', 'Contracts');

        // Deleting the parent trashes the documents inside.
        $this->actingAs($this->user)->deleteJson("/api/v1/folders/{$parent['id']}")->assertOk();
        $this->actingAs($this->user)->getJson('/api/v1/documents?scope=trash')->assertJsonCount(1, 'data');
    }

    public function test_trash_restore_and_purge_releases_storage(): void
    {
        $doc = $this->upload($this->user);
        $document = Document::findOrFail($doc['id']);
        $path = $document->currentVersion->storage_path;

        $this->actingAs($this->user)->deleteJson("/api/v1/documents/{$doc['id']}")->assertOk();
        $this->actingAs($this->user)->getJson("/api/v1/documents/{$doc['id']}")->assertNotFound();
        $this->actingAs($this->user)->getJson('/api/v1/documents?scope=trash')->assertJsonCount(1, 'data');

        $this->actingAs($this->user)->postJson("/api/v1/documents/{$doc['id']}/restore")->assertOk();
        $this->actingAs($this->user)->getJson("/api/v1/documents/{$doc['id']}")->assertOk();

        $this->actingAs($this->user)->deleteJson("/api/v1/documents/{$doc['id']}/force")->assertOk();
        $this->assertNull(Document::withTrashed()->find($doc['id']));
        Storage::disk('documents')->assertMissing($path);
        $this->assertSame(0, $this->organizationOf($this->user)->fresh()->storage_used_bytes);
    }

    public function test_duplicate_creates_independent_copy(): void
    {
        $doc = $this->upload($this->user);

        $copy = $this->actingAs($this->user)->postJson("/api/v1/documents/{$doc['id']}/duplicate")
            ->assertCreated()->json('data');

        $this->assertNotSame($doc['id'], $copy['id']);
        $this->assertSame('contract (copy)', $copy['title']);
    }

    public function test_download_streams_file_and_logs_activity(): void
    {
        $doc = $this->upload($this->user, ['Downloadable']);

        $response = $this->actingAs($this->user)->get("/api/v1/documents/{$doc['id']}/file?disposition=attachment");
        $response->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-', $response->streamedContent());
        $this->assertStringContainsString('attachment', $response->headers->get('Content-Disposition'));

        $this->actingAs($this->user)->getJson("/api/v1/documents/{$doc['id']}/activity")
            ->assertOk()->assertJsonFragment(['event' => 'document.downloaded']);
    }

    public function test_search_finds_page_text_title_and_tags(): void
    {
        $a = $this->upload($this->user, ['Intro', 'The termination clause requires 30 days notice.'], 'msa.pdf');
        $this->upload($this->user, ['Unrelated recipe'], 'cake.pdf');
        $this->actingAs($this->user)->putJson("/api/v1/documents/{$a['id']}/tags", ['tags' => ['vendor']]);

        $this->actingAs($this->user)->getJson('/api/v1/search?q=termination')
            ->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.document.id', $a['id'])
            ->assertJsonPath('data.0.match.pages', [2]);

        $this->actingAs($this->user)->getJson('/api/v1/search?q=vendor')->assertJsonCount(1, 'data');
        $this->actingAs($this->user)->getJson('/api/v1/search?q=cake')->assertJsonCount(1, 'data');
    }

    public function test_dashboard_aggregates(): void
    {
        $doc = $this->upload($this->user);
        $this->actingAs($this->user)->getJson("/api/v1/documents/{$doc['id']}");

        $this->actingAs($this->user)->getJson('/api/v1/dashboard')
            ->assertOk()
            ->assertJsonPath('data.stats.total_documents', 1)
            ->assertJsonPath('data.recent_documents.0.id', $doc['id'])
            ->assertJsonStructure(['data' => ['stats' => ['storage' => ['used', 'limit'], 'ai_usage'], 'pending_actions', 'recent_activity']]);
    }

    public function test_capabilities_report(): void
    {
        $this->actingAs($this->user)->getJson('/api/v1/capabilities')
            ->assertOk()
            ->assertJsonPath('data.pdf.merge', true)
            ->assertJsonStructure(['data' => ['native_tools', 'ocr', 'ai', 'malware_scanning']]);
    }
}
