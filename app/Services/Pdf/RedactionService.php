<?php

namespace App\Services\Pdf;

use App\Exceptions\DomainException;
use App\Services\Storage\TemporaryFiles;

/**
 * Permanent redaction by raster rebuild (docs/ARCHITECTURE.md §7.1).
 *
 * For every page that has redaction areas, a raster of the page is obtained
 * (server-side via Ghostscript/poppler, or supplied by the client when the
 * server has no rasterizer), the boxes are burned into the pixels HERE with
 * GD, and the page is rebuilt from that image alone. The original page's
 * content stream is never copied, so the redacted text is unrecoverable.
 */
class RedactionService
{
    public const DPI = 150;

    public function __construct(private readonly PdfEngine $engine) {}

    /**
     * @param  array<int, list<array{x: float, y: float, width: float, height: float}>>  $areasByPage  PDF points, top-left origin
     * @param  array<int, array{width: float, height: float}>  $pageSizes  displayed page size in points
     * @param  array<int, string>  $clientRasters  page => local PNG (only used when the server cannot rasterize)
     */
    public function redact(string $source, array $areasByPage, array $pageSizes, array $clientRasters, string $output, TemporaryFiles $temp): void
    {
        $pageImages = [];
        foreach ($areasByPage as $page => $areas) {
            if ($areas === []) {
                continue;
            }
            $size = $pageSizes[$page] ?? throw new DomainException(__('errors.page_out_of_range', ['page' => $page, 'count' => count($pageSizes)]));

            if ($this->engine->canRasterize()) {
                $raster = $temp->path('png');
                $this->engine->rasterizePage($source, $page, self::DPI, $raster);
            } elseif (isset($clientRasters[$page])) {
                $raster = $clientRasters[$page];
            } else {
                throw new DomainException(__('errors.redaction_raster_required'), 422, ['rasters' => [$page]]);
            }

            $pageImages[$page] = $this->burn($raster, $areas, $size, $temp);
        }

        if ($pageImages === []) {
            throw new DomainException(__('errors.nothing_to_redact'));
        }

        $this->engine->replacePagesWithImages($source, $pageImages, $output);
    }

    /** Draws opaque black boxes into the raster. Returns a new PNG path. */
    private function burn(string $raster, array $areas, array $size, TemporaryFiles $temp): string
    {
        $info = @getimagesize($raster);
        if ($info === false || $info['mime'] !== 'image/png') {
            throw new DomainException(__('errors.upload_type_not_allowed'), 422);
        }
        // A client raster must match the page's aspect ratio (±2 %) — it cannot substitute another page.
        $expected = $size['width'] / max(1, $size['height']);
        if (abs($info[0] / max(1, $info[1]) - $expected) / $expected > 0.02 || $info[0] < 200) {
            throw new DomainException(__('errors.redaction_raster_mismatch'), 422);
        }

        $image = imagecreatefrompng($raster);
        // Flatten any transparency onto white first.
        $canvas = imagecreatetruecolor($info[0], $info[1]);
        imagefill($canvas, 0, 0, imagecolorallocate($canvas, 255, 255, 255));
        imagecopy($canvas, $image, 0, 0, 0, 0, $info[0], $info[1]);
        imagedestroy($image);

        $sx = $info[0] / $size['width'];
        $sy = $info[1] / $size['height'];
        $black = imagecolorallocate($canvas, 0, 0, 0);
        foreach ($areas as $a) {
            // Pad by one pixel so anti-aliased glyph edges are covered too.
            imagefilledrectangle(
                $canvas,
                (int) floor($a['x'] * $sx) - 1,
                (int) floor($a['y'] * $sy) - 1,
                (int) ceil(($a['x'] + $a['width']) * $sx) + 1,
                (int) ceil(($a['y'] + $a['height']) * $sy) + 1,
                $black,
            );
        }

        $out = $temp->path('png');
        imagepng($canvas, $out, 6);
        imagedestroy($canvas);

        return $out;
    }
}
