<?php

namespace Tests\Unit\Pdf;

use App\Services\Pdf\PdfEngine;
use App\Services\Storage\TemporaryFiles;
use Tests\Support\PdfFixtures;
use Tests\TestCase;

class FpdiPdfEngineTest extends TestCase
{
    private PdfEngine $engine;

    private TemporaryFiles $temp;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->engine = app(PdfEngine::class);
        $this->temp = new TemporaryFiles;
        $this->dir = $this->temp->directory();
    }

    protected function tearDown(): void
    {
        $this->temp->cleanup();
        parent::tearDown();
    }

    public function test_inspect_reports_pages_and_sizes(): void
    {
        $path = PdfFixtures::write($this->dir, ['one', 'two', 'three'], [612, 792]);

        $info = $this->engine->inspect($path);

        $this->assertSame(3, $info->pageCount);
        $this->assertEqualsWithDelta(612, $info->pages[0]->width, 0.01);
        $this->assertEqualsWithDelta(792, $info->pages[0]->height, 0.01);
    }

    public function test_extract_text_per_page(): void
    {
        $path = PdfFixtures::write($this->dir, ['Alpha contract', 'Beta invoice']);

        $text = $this->engine->extractText($path);

        $this->assertStringContainsString('Alpha', $text[1]);
        $this->assertStringContainsString('Beta', $text[2]);
    }

    public function test_merge_and_extract_pages(): void
    {
        $a = PdfFixtures::write($this->dir, ['A1', 'A2']);
        $b = PdfFixtures::write($this->dir, ['B1']);
        $merged = $this->temp->path('pdf');

        $this->engine->merge([$a, $b], $merged);
        $this->assertSame(3, $this->engine->inspect($merged)->pageCount);

        $extracted = $this->temp->path('pdf');
        $this->engine->extractPages($merged, [3, 1], $extracted);
        $text = $this->engine->extractText($extracted);
        $this->assertSame(2, $this->engine->inspect($extracted)->pageCount);
        $this->assertStringContainsString('B1', $text[1]);
        $this->assertStringContainsString('A1', $text[2]);
    }

    public function test_rotate_swaps_page_dimensions(): void
    {
        $path = PdfFixtures::write($this->dir, ['x', 'y'], [600, 800]);
        $out = $this->temp->path('pdf');

        $this->engine->rotatePages($path, [1 => 90, 2 => 180], $out);
        $info = $this->engine->inspect($out);

        $this->assertEqualsWithDelta(800, $info->pages[0]->width, 0.01);
        $this->assertEqualsWithDelta(600, $info->pages[0]->height, 0.01);
        $this->assertEqualsWithDelta(600, $info->pages[1]->width, 0.01);
    }

    public function test_crop_changes_page_size(): void
    {
        $path = PdfFixtures::write($this->dir, ['x'], [600, 800]);
        $out = $this->temp->path('pdf');

        $this->engine->cropPages($path, [1 => ['x' => 50, 'y' => 50, 'width' => 300, 'height' => 400]], $out);

        $page = $this->engine->inspect($out)->pages[0];
        $this->assertEqualsWithDelta(300, $page->width, 0.01);
        $this->assertEqualsWithDelta(400, $page->height, 0.01);
    }

    public function test_apply_objects_flattens_text_image_and_shapes(): void
    {
        $path = PdfFixtures::write($this->dir, ['Original body']);
        $image = $this->temp->write(PdfFixtures::png(), 'png');
        $out = $this->temp->path('pdf');

        $this->engine->applyObjects($path, [1 => [
            ['type' => 'text', 'geometry' => ['x' => 100, 'y' => 300, 'width' => 300, 'height' => 30, 'rotation' => 0],
                'properties' => ['text' => 'Added by editor', 'fontSize' => 16, 'color' => '#ff0000', 'bold' => true]],
            ['type' => 'image', 'assetId' => 'asset-1', 'geometry' => ['x' => 100, 'y' => 400, 'width' => 80, 'height' => 40, 'rotation' => 15],
                'properties' => ['opacity' => 0.5]],
            ['type' => 'highlight', 'geometry' => ['x' => 70, 'y' => 70, 'width' => 120, 'height' => 18], 'properties' => []],
            ['type' => 'ink', 'geometry' => ['x' => 0, 'y' => 0, 'width' => 0, 'height' => 0],
                'properties' => ['paths' => [[[10, 10], [50, 60], [90, 20]]], 'strokeWidth' => 3]],
            ['type' => 'ellipse', 'geometry' => ['x' => 300, 'y' => 500, 'width' => 100, 'height' => 50], 'properties' => ['fill' => '#00ff00']],
            ['type' => 'arrow', 'geometry' => ['x' => 0, 'y' => 0, 'width' => 0, 'height' => 0], 'properties' => ['points' => [10, 700, 200, 650]]],
        ]], fn (string $id) => $id === 'asset-1' ? $image : null, $out);

        $text = $this->engine->extractText($out)[1];
        $this->assertStringContainsString('Original body', $text);
        $this->assertStringContainsString('Added by editor', $text);
        $this->assertStringContainsString('/ExtGState', file_get_contents($out));
    }

    public function test_watermark_is_drawn_on_selected_pages(): void
    {
        $path = PdfFixtures::write($this->dir, ['p1', 'p2']);
        $out = $this->temp->path('pdf');

        $this->engine->watermark($path, ['type' => 'text', 'text' => 'CONFIDENTIAL', 'opacity' => 0.2, 'rotation' => -45, 'position' => 'center', 'pages' => [2]], $out);

        $text = $this->engine->extractText($out);
        $this->assertStringNotContainsString('CONFIDENTIAL', $text[1]);
        $this->assertStringContainsString('CONFIDENTIAL', $text[2]);
    }

    public function test_images_to_pdf(): void
    {
        $a = $this->temp->write(PdfFixtures::png(200, 100), 'png');
        $b = $this->temp->write(PdfFixtures::png(100, 200), 'png');
        $out = $this->temp->path('pdf');

        $this->engine->imagesToPdf([$a, $b], $out);
        $info = $this->engine->inspect($out);

        $this->assertSame(2, $info->pageCount);
        $this->assertGreaterThan($info->pages[0]->height, $info->pages[0]->width);
        $this->assertLessThan($info->pages[1]->height, $info->pages[1]->width);
    }

    public function test_replacing_pages_with_images_removes_their_text(): void
    {
        $path = PdfFixtures::write($this->dir, ['SECRET-ACCOUNT 12345', 'Public page']);
        $raster = $this->temp->write(PdfFixtures::png(595, 842, [255, 255, 255]), 'png');
        $out = $this->temp->path('pdf');

        $this->engine->replacePagesWithImages($path, [1 => $raster], $out);

        $text = $this->engine->extractText($out);
        $this->assertStringNotContainsString('SECRET', $text[1] ?? '');
        $this->assertStringNotContainsString('SECRET', file_get_contents($out));
        $this->assertStringContainsString('Public page', $text[2]);
    }
}
