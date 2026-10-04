<?php

namespace Tests\Feature\Tools;

use App\Enums\ShareRole;
use App\Models\ConversionJob;
use App\Models\Document;
use App\Models\DocumentShare;
use App\Models\User;
use App\Services\Pdf\PdfEngine;
use App\Services\Processing\NativeTools;
use App\Services\Storage\DocumentStorage;
use App\Services\Storage\TemporaryFiles;
use Illuminate\Http\UploadedFile;
use Tests\Support\PdfFixtures;
use Tests\TestCase;

class PdfToolsTest extends TestCase
{
    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        // Deterministic: behave like a server without qpdf/Ghostscript/LibreOffice.
        $this->app->instance(NativeTools::class, new class extends NativeTools
        {
            public function available(string $tool): bool
            {
                return false;
            }
        });
        $this->user = $this->createUser(plan: 'pro');
    }

    private function upload(array $pages, string $name = 'doc.pdf', ?User $user = null): string
    {
        $file = UploadedFile::fake()->createWithContent($name, PdfFixtures::make($pages));

        return $this->actingAs($user ?? $this->user)->post('/api/v1/documents', ['file' => $file])->assertCreated()->json('data.id');
    }

    private function tool(string $operation, array $body, int $status = 202): array
    {
        $response = $this->actingAs($this->user)->postJson("/api/v1/tools/{$operation}", $body)->assertStatus($status);

        return $status === 202 ? ConversionJob::findOrFail($response->json('data.id'))->fresh()->toArray() : $response->json();
    }

    private function text(string $documentId, int $page = 1): string
    {
        $temp = new TemporaryFiles;
        $local = app(DocumentStorage::class)->toLocalTemp(Document::findOrFail($documentId)->currentVersion, $temp);

        return app(PdfEngine::class)->extractText($local)[$page] ?? '';
    }

    public function test_merge_creates_new_document(): void
    {
        $a = $this->upload(['Alpha one', 'Alpha two']);
        $b = $this->upload(['Bravo one']);

        $job = $this->tool('merge', ['document_ids' => [$a, $b], 'title' => 'Combined']);

        $this->assertSame('completed', $job['status']);
        $merged = Document::findOrFail($job['output']['document_ids'][0]);
        $this->assertSame('Combined', $merged->title);
        $this->assertSame(3, $merged->page_count);
        $this->assertStringContainsString('Bravo', $this->text($merged->id, 3));
    }

    public function test_split_every_page_and_by_ranges(): void
    {
        $id = $this->upload(['P1', 'P2', 'P3', 'P4']);

        $every = $this->tool('split', ['document_id' => $id, 'mode' => 'every_page']);
        $this->assertCount(4, $every['output']['document_ids']);

        $ranges = $this->tool('split', ['document_id' => $id, 'mode' => 'ranges', 'ranges' => '1-2,3-']);
        $this->assertCount(2, $ranges['output']['document_ids']);
        $this->assertSame(2, Document::find($ranges['output']['document_ids'][1])->page_count);
    }

    public function test_extract_rotate_crop_watermark(): void
    {
        $id = $this->upload(['First page', 'Second page', 'Third page']);

        $extract = $this->tool('extract', ['document_id' => $id, 'pages' => '3,1']);
        $this->assertStringContainsString('Third', $this->text($extract['output']['document_ids'][0], 1));

        $this->tool('rotate', ['document_id' => $id, 'pages' => '1', 'angle' => 90]);
        $page = Document::find($id)->pages()->where('document_version_id', Document::find($id)->current_version_id)->where('page_number', 1)->first();
        $this->assertGreaterThan($page->height_pt, $page->width_pt);

        $this->tool('crop', ['document_id' => $id, 'pages' => '2', 'box' => ['x' => 0, 'y' => 0, 'width' => 300, 'height' => 300]]);
        $this->tool('watermark', ['document_id' => $id, 'text' => 'CONFIDENTIAL {{user_name}}', 'pages' => 'all']);
        $this->assertStringContainsString('CONFIDENTIAL '.$this->user->name, $this->text($id, 3));

        // Each in-place tool added a version; the original upload is kept.
        $this->assertSame(4, Document::find($id)->versions()->count());
        $this->assertSame('upload', Document::find($id)->versions()->reorder('version_number')->first()->source->value);
    }

    public function test_invalid_page_ranges_fail_the_job_with_a_clear_message(): void
    {
        $id = $this->upload(['only page']);
        $job = $this->tool('extract', ['document_id' => $id, 'pages' => '5-9']);
        $this->assertSame('failed', $job['status']);
        $this->assertStringContainsString('does not exist', $job['error']);
    }

    public function test_redaction_removes_text_permanently_using_client_raster(): void
    {
        $id = $this->upload(['Customer SSN 123-45-6789 is confidential', 'Public second page']);
        $raster = UploadedFile::fake()->createWithContent('p1.png', PdfFixtures::png(1240, 1754, [255, 255, 255]));

        $response = $this->actingAs($this->user)->post('/api/v1/tools/redact', [
            'document_id' => $id,
            'areas' => [['page' => 1, 'x' => 60, 'y' => 60, 'width' => 400, 'height' => 30]],
            'confirm' => '1',
            'rasters' => [1 => $raster],
        ])->assertStatus(202);

        $job = ConversionJob::find($response->json('data.id'));
        $this->assertSame('completed', $job->status->value, (string) $job->error);

        $document = Document::find($id);
        $bytes = app(DocumentStorage::class)->get($document->currentVersion);
        $this->assertStringNotContainsString('123-45-6789', $this->text($id, 1));
        $this->assertStringNotContainsString('123-45-6789', $bytes);
        $this->assertStringNotContainsString('SSN', $bytes);
        $this->assertStringContainsString('Public second page', $this->text($id, 2));
        $this->assertSame('redaction', $document->currentVersion->source->value);
    }

    public function test_redaction_requires_confirmation_and_matching_raster(): void
    {
        $id = $this->upload(['Secret']);
        $this->actingAs($this->user)->postJson('/api/v1/tools/redact', [
            'document_id' => $id, 'areas' => [['page' => 1, 'x' => 1, 'y' => 1, 'width' => 10, 'height' => 10]],
        ])->assertStatus(422)->assertJsonValidationErrors('confirm');

        // Without a server rasterizer and without client rasters the request is refused up front.
        $this->actingAs($this->user)->postJson('/api/v1/tools/redact', [
            'document_id' => $id, 'areas' => [['page' => 1, 'x' => 1, 'y' => 1, 'width' => 10, 'height' => 10]], 'confirm' => true,
        ])->assertStatus(422);

        // A raster that does not match the page shape is rejected by the worker.
        $response = $this->actingAs($this->user)->post('/api/v1/tools/redact', [
            'document_id' => $id, 'areas' => [['page' => 1, 'x' => 1, 'y' => 1, 'width' => 10, 'height' => 10]], 'confirm' => '1',
            'rasters' => [1 => UploadedFile::fake()->createWithContent('p.png', PdfFixtures::png(1000, 300))],
        ])->assertStatus(202);
        $this->assertSame('failed', ConversionJob::find($response->json('data.id'))->status->value);
        $this->assertStringContainsString('Secret', $this->text($id));
    }

    public function test_unavailable_engines_report_503_instead_of_pretending(): void
    {
        $id = $this->upload(['x']);
        $this->tool('compress', ['document_id' => $id, 'level' => 'recommended'], 503);
        $this->tool('protect', ['document_id' => $id, 'owner_password' => 'owner-secret'], 503);
        $this->tool('convert', ['document_id' => $id, 'to' => 'docx'], 503);
        $this->tool('convert', ['document_id' => $id, 'to' => 'png'], 503);
        $this->assertSame(0, ConversionJob::count());
    }

    public function test_tools_enforce_document_permissions(): void
    {
        $stranger = $this->createUser();
        $foreign = $this->upload(['Foreign'], 'foreign.pdf', $stranger);
        $mine = $this->upload(['Mine']);

        $this->tool('merge', ['document_ids' => [$mine, $foreign]], 404);

        // Viewer (no download) cannot extract; viewer cannot modify in place.
        DocumentShare::create(['document_id' => $foreign, 'shared_with_user_id' => $this->user->id, 'role' => ShareRole::Viewer, 'can_download' => false, 'shared_by' => $stranger->id]);
        $this->tool('extract', ['document_id' => $foreign, 'pages' => '1'], 403);
        $this->tool('rotate', ['document_id' => $foreign, 'angle' => 90], 403);

        // Jobs are private to their creator.
        $job = $this->tool('extract', ['document_id' => $mine, 'pages' => '1']);
        $this->actingAs($stranger)->getJson("/api/v1/jobs/{$job['id']}")->assertNotFound();
    }

    public function test_images_to_pdf(): void
    {
        $a = $this->actingAs($this->user)->post('/api/v1/documents', ['file' => UploadedFile::fake()->createWithContent('a.png', PdfFixtures::png(400, 300))])->json('data.id');
        $b = $this->actingAs($this->user)->post('/api/v1/documents', ['file' => UploadedFile::fake()->createWithContent('b.png', PdfFixtures::png(300, 400, [10, 200, 10]))])->json('data.id');

        $job = $this->tool('images_to_pdf', ['document_ids' => [$a, $b]]);
        $this->assertSame(2, Document::find($job['output']['document_ids'][0])->page_count);
    }
}
