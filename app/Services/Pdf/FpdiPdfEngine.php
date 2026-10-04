<?php

namespace App\Services\Pdf;

use App\Exceptions\CapabilityUnavailableException;
use App\Exceptions\DomainException;
use App\Services\Pdf\Fpdi\Canvas;
use App\Services\Processing\NativeTools;
use App\Services\Storage\TemporaryFiles;
use setasign\Fpdi\PdfParser\CrossReference\CrossReferenceException;
use setasign\Fpdi\PdfParser\PdfParser;
use setasign\Fpdi\PdfParser\PdfParserException;
use setasign\Fpdi\PdfParser\StreamReader;
use setasign\Fpdi\PdfReader\PageBoundaries;
use setasign\Fpdi\PdfReader\PdfReader;
use Smalot\PdfParser\Parser as TextParser;
use Throwable;

/**
 * Pure-PHP PDF engine (FPDI + FPDF + pdfparser) with optional native
 * accelerators: qpdf (normalisation, encryption, lossless compression),
 * Ghostscript / poppler (rasterising, lossy compression), pdftotext.
 *
 * FPDI's free parser cannot read PDF 1.5 compressed cross-reference
 * streams; such files are transparently normalised with qpdf when it is
 * installed, otherwise a CapabilityUnavailableException explains why.
 */
class FpdiPdfEngine implements PdfEngine
{
    public function __construct(
        private readonly NativeTools $tools,
        private readonly ObjectRenderer $renderer,
    ) {}

    public function inspect(string $path): PdfInfo
    {
        try {
            return $this->withReadable($path, function (string $readable) {
                $reader = new PdfReader(new PdfParser(StreamReader::createByFile($readable)));
                $pages = [];
                $count = $reader->getPageCount();
                for ($i = 1; $i <= $count; $i++) {
                    $page = $reader->getPage($i);
                    $box = $page->getBoundary(PageBoundaries::CROP_BOX) ?: $page->getBoundary(PageBoundaries::MEDIA_BOX);
                    $rotation = ((int) $page->getRotation() % 360 + 360) % 360;
                    [$w, $h] = [abs($box->getWidth()), abs($box->getHeight())];
                    if ($rotation === 90 || $rotation === 270) {
                        [$w, $h] = [$h, $w];
                    }
                    $pages[] = new PageInfo($i, round($w, 3), round($h, 3), $rotation);
                }

                return new PdfInfo($count, $pages);
            });
        } catch (CapabilityUnavailableException $e) {
            // No qpdf: fall back to pdfparser for geometry so uploads still work.
            return $this->inspectWithTextParser($path) ?? throw $e;
        }
    }

    public function extractText(string $path): array
    {
        if ($this->tools->available('pdftotext')) {
            $raw = $this->tools->run('pdftotext', ['-layout', '-enc', 'UTF-8', $path, '-']);
            $pages = explode("\f", $raw);
            if (end($pages) === '' || trim((string) end($pages)) === '') {
                array_pop($pages);
            }
            $out = [];
            foreach ($pages as $i => $text) {
                $out[$i + 1] = $this->cleanText($text);
            }

            return $out;
        }

        try {
            $document = (new TextParser)->parseFile($path);
            $out = [];
            foreach ($document->getPages() as $i => $page) {
                $out[$i + 1] = $this->cleanText($page->getText());
            }

            return $out;
        } catch (Throwable) {
            return [];
        }
    }

    public function merge(array $paths, string $output): void
    {
        $temp = new TemporaryFiles;
        try {
            $pdf = new Canvas;
            foreach ($paths as $path) {
                foreach ($pdf->importAll($this->readablePath($path, $temp)) as $template) {
                    $pdf->addTemplatePage($template);
                }
            }
            $pdf->Output('F', $output);
        } catch (CrossReferenceException|PdfParserException) {
            throw new DomainException(__('errors.pdf_unreadable'), 422);
        } finally {
            $temp->cleanup();
        }
    }

    public function extractPages(string $path, array $pages, string $output): void
    {
        $this->withReadable($path, function (string $readable) use ($pages, $output) {
            $pdf = new Canvas;
            $count = $pdf->setSourceFile($readable);
            foreach ($pages as $page) {
                $this->assertPage($page, $count);
                $pdf->addTemplatePage($pdf->importPage($page));
            }
            $pdf->Output('F', $output);
        });
    }

    public function rotatePages(string $path, array $rotations, string $output): void
    {
        $this->withReadable($path, function (string $readable) use ($rotations, $output) {
            $pdf = new Canvas;
            foreach ($pdf->importAll($readable) as $page => $template) {
                $angle = ((int) ($rotations[$page] ?? 0) % 360 + 360) % 360;
                if ($angle === 0) {
                    $pdf->addTemplatePage($template);

                    continue;
                }
                $size = $pdf->getTemplateSize($template);
                [$w, $h] = [$size['width'], $size['height']];
                [$pw, $ph] = $angle === 180 ? [$w, $h] : [$h, $w];
                $pdf->AddPage($pw > $ph ? 'L' : 'P', [$pw, $ph]);
                $pdf->saveState();
                // Clockwise rotation matrices in PDF (y-up) space.
                match ($angle) {
                    90 => $pdf->transform(0, -1, 1, 0, 0, $w),
                    180 => $pdf->transform(-1, 0, 0, -1, $w, $h),
                    270 => $pdf->transform(0, 1, -1, 0, $h, 0),
                };
                // Draw the template at PDF origin (0,0) in the transformed space.
                $pdf->useTemplate($template, 0, $pdf->pageHeight() - $h, $w, $h);
                $pdf->restoreState();
            }
            $pdf->Output('F', $output);
        });
    }

    public function cropPages(string $path, array $boxes, string $output): void
    {
        $this->withReadable($path, function (string $readable) use ($boxes, $output) {
            $pdf = new Canvas;
            foreach ($pdf->importAll($readable) as $page => $template) {
                if (! isset($boxes[$page])) {
                    $pdf->addTemplatePage($template);

                    continue;
                }
                $size = $pdf->getTemplateSize($template);
                $box = $boxes[$page];
                $x = max(0.0, (float) $box['x']);
                $y = max(0.0, (float) $box['y']);
                $w = min((float) $box['width'], $size['width'] - $x);
                $h = min((float) $box['height'], $size['height'] - $y);
                if ($w < 10 || $h < 10) {
                    throw new DomainException(__('errors.crop_too_small'));
                }
                $pdf->AddPage($w > $h ? 'L' : 'P', [$w, $h]);
                $pdf->useTemplate($template, -$x, -$y, $size['width'], $size['height']);
            }
            $pdf->Output('F', $output);
        });
    }

    public function applyObjects(string $path, array $objectsByPage, callable $assetPath, string $output): void
    {
        $this->withReadable($path, function (string $readable) use ($objectsByPage, $assetPath, $output) {
            $pdf = new Canvas;
            foreach ($pdf->importAll($readable) as $page => $template) {
                $pdf->addTemplatePage($template);
                $objects = $objectsByPage[$page] ?? [];
                usort($objects, fn ($a, $b) => ($a['zIndex'] ?? 0) <=> ($b['zIndex'] ?? 0));
                foreach ($objects as $object) {
                    $this->renderer->render($pdf, $object, $assetPath);
                }
            }
            $pdf->Output('F', $output);
        });
    }

    public function watermark(string $path, array $options, string $output): void
    {
        $this->withReadable($path, function (string $readable) use ($options, $output) {
            $pdf = new Canvas;
            $pages = $options['pages'] ?? null;
            foreach ($pdf->importAll($readable) as $page => $template) {
                $size = $pdf->addTemplatePage($template);
                if ($pages !== null && ! in_array($page, $pages, true)) {
                    continue;
                }
                $this->drawWatermark($pdf, $size['width'], $size['height'], $options, $page);
            }
            $pdf->Output('F', $output);
        });
    }

    public function imagesToPdf(array $imagePaths, string $output): void
    {
        $pdf = new Canvas;
        $margin = 0.0;
        foreach ($imagePaths as $image) {
            $info = @getimagesize($image);
            if ($info === false) {
                throw new DomainException(__('errors.upload_type_not_allowed'));
            }
            [$iw, $ih] = [$info[0], $info[1]];
            // A4 page in the image's orientation; image scaled to fit.
            [$pw, $ph] = $iw > $ih ? [841.89, 595.28] : [595.28, 841.89];
            $scale = min(($pw - 2 * $margin) / $iw, ($ph - 2 * $margin) / $ih);
            $w = $iw * $scale;
            $h = $ih * $scale;
            $pdf->AddPage($pw > $ph ? 'L' : 'P', [$pw, $ph]);
            $pdf->Image($image, ($pw - $w) / 2, ($ph - $h) / 2, $w, $h);
        }
        $pdf->Output('F', $output);
    }

    public function compress(string $path, string $level, string $output): void
    {
        if ($level === 'lossless') {
            $this->tools->require('qpdf', 'Lossless compression uses qpdf.');
            $this->tools->run('qpdf', ['--object-streams=generate', '--compress-streams=y', '--recompress-flate', '--compression-level=9', $path, $output]);

            return;
        }

        $this->tools->require('ghostscript', 'Lossy compression uses Ghostscript.');
        $preset = ['maximum' => '/screen', 'recommended' => '/ebook', 'high_quality' => '/printer'][$level] ?? '/ebook';
        $this->tools->run('ghostscript', [
            '-sDEVICE=pdfwrite', '-dCompatibilityLevel=1.6', '-dPDFSETTINGS='.$preset,
            '-dNOPAUSE', '-dBATCH', '-dQUIET', '-dSAFER', '-dDetectDuplicateImages=true',
            '-sOutputFile='.$output, $path,
        ]);
    }

    public function encrypt(string $path, string $output, ?string $userPassword, string $ownerPassword, array $permissions): void
    {
        $this->tools->require('qpdf', 'Password protection uses qpdf (AES-256).');
        $this->tools->run('qpdf', [
            '--encrypt', (string) $userPassword, $ownerPassword, '256',
            '--print='.(($permissions['print'] ?? true) ? 'full' : 'none'),
            '--extract='.(($permissions['copy'] ?? true) ? 'y' : 'n'),
            '--modify='.(($permissions['modify'] ?? true) ? 'all' : 'none'),
            '--assemble='.(($permissions['extract'] ?? true) ? 'y' : 'n'),
            '--', $path, $output,
        ]);
    }

    public function canRasterize(): bool
    {
        return $this->tools->available('ghostscript') || $this->tools->available('pdftoppm');
    }

    public function rasterizePage(string $path, int $page, int $dpi, string $outputPng): void
    {
        if ($this->tools->available('pdftoppm')) {
            $prefix = substr($outputPng, 0, -4);
            $this->tools->run('pdftoppm', ['-png', '-r', (string) $dpi, '-f', (string) $page, '-l', (string) $page, '-singlefile', $path, $prefix]);

            return;
        }
        $this->tools->require('ghostscript', 'Rendering pages on the server requires Ghostscript or poppler-utils.');
        $this->tools->run('ghostscript', [
            '-sDEVICE=png16m', '-r'.$dpi, '-dFirstPage='.$page, '-dLastPage='.$page,
            '-dNOPAUSE', '-dBATCH', '-dQUIET', '-dSAFER', '-dTextAlphaBits=4', '-dGraphicsAlphaBits=4',
            '-sOutputFile='.$outputPng, $path,
        ]);
    }

    public function replacePagesWithImages(string $path, array $pageImages, string $output): void
    {
        $info = $this->inspect($path);
        $this->withReadable($path, function (string $readable) use ($pageImages, $output, $info) {
            $pdf = new Canvas;
            $pdf->setSourceFile($readable);
            foreach ($info->pages as $page) {
                if (! isset($pageImages[$page->number])) {
                    $pdf->addTemplatePage($pdf->importPage($page->number));

                    continue;
                }
                // Never importPage() a redacted page: FPDI writes every imported
                // template into the output, so its original content would survive.
                $pdf->AddPage($page->width > $page->height ? 'L' : 'P', [$page->width, $page->height]);
                $pdf->Image($pageImages[$page->number], 0, 0, $page->width, $page->height, 'PNG');
            }
            $pdf->Output('F', $output);
        });
    }

    // ------------------------------------------------------------------

    /**
     * Run $callback with a path FPDI can parse, normalising via qpdf if the
     * file uses features the free FPDI parser does not support.
     *
     * @template T
     *
     * @param  callable(string): T  $callback
     * @return T
     */
    private function withReadable(string $path, callable $callback): mixed
    {
        $temp = new TemporaryFiles;
        try {
            return $callback($this->readablePath($path, $temp));
        } catch (CrossReferenceException|PdfParserException) {
            throw new DomainException(__('errors.pdf_unreadable'), 422);
        } finally {
            $temp->cleanup();
        }
    }

    /** Returns $path itself, or a qpdf-normalised copy in $temp if FPDI cannot parse it. */
    private function readablePath(string $path, TemporaryFiles $temp): string
    {
        try {
            (new PdfReader(new PdfParser(StreamReader::createByFile($path))))->getPageCount();

            return $path;
        } catch (CrossReferenceException|PdfParserException $e) {
            if ($this->isEncrypted($e)) {
                throw new DomainException(__('errors.pdf_encrypted'), 422);
            }
            if (! $this->tools->available('qpdf')) {
                throw new CapabilityUnavailableException('qpdf', 'This PDF uses compressed object streams (PDF 1.5+). Install qpdf so it can be processed.');
            }
            $normalised = $temp->path('pdf');
            try {
                $this->tools->run('qpdf', ['--object-streams=disable', '--decrypt', $path, $normalised]);
            } catch (Throwable) {
                throw new DomainException(__('errors.pdf_unreadable'), 422);
            }

            return $normalised;
        }
    }

    private function isEncrypted(Throwable $e): bool
    {
        return $e instanceof CrossReferenceException && $e->getCode() === CrossReferenceException::ENCRYPTED;
    }

    private function inspectWithTextParser(string $path): ?PdfInfo
    {
        try {
            $document = (new TextParser)->parseFile($path);
            $pages = [];
            foreach ($document->getPages() as $i => $page) {
                $details = $page->getDetails();
                $box = $details['CropBox'] ?? $details['MediaBox'] ?? [0, 0, 612, 792];
                $rotation = (((int) ($details['Rotate'] ?? 0)) % 360 + 360) % 360;
                $w = abs((float) $box[2] - (float) $box[0]);
                $h = abs((float) $box[3] - (float) $box[1]);
                if ($rotation === 90 || $rotation === 270) {
                    [$w, $h] = [$h, $w];
                }
                $pages[] = new PageInfo($i + 1, round($w, 3), round($h, 3), $rotation);
            }

            return $pages === [] ? null : new PdfInfo(count($pages), $pages);
        } catch (Throwable) {
            return null;
        }
    }

    private function drawWatermark(Canvas $pdf, float $pageW, float $pageH, array $o, int $page): void
    {
        $opacity = (float) ($o['opacity'] ?? 0.2);
        $rotation = (float) ($o['rotation'] ?? -45);
        $position = $o['position'] ?? 'center';

        $pdf->saveState();
        $pdf->setAlpha($opacity);

        if (($o['type'] ?? 'text') === 'image' && ! empty($o['image'])) {
            $info = getimagesize($o['image']);
            $w = min($pageW * (float) ($o['scale'] ?? 0.5), $info[0]);
            $h = $w * $info[1] / max(1, $info[0]);
            [$x, $y] = $this->anchor($position, $pageW, $pageH, $w, $h);
            $pdf->rotateAround($rotation, $x + $w / 2, $y + $h / 2);
            $pdf->Image($o['image'], $x, $y, $w, $h);
        } else {
            $size = (float) ($o['font_size'] ?? 48);
            $pdf->SetFont(['times' => 'Times', 'courier' => 'Courier'][$o['font'] ?? ''] ?? 'Helvetica', 'B', $size);
            $pdf->setHexTextColor($o['color'] ?? '#dc2626');
            $text = Canvas::encodeText((string) ($o['text'] ?? ''));
            $w = $pdf->GetStringWidth($text);
            $h = $size;
            [$x, $y] = $this->anchor($position, $pageW, $pageH, $w, $h);
            $pdf->rotateAround($rotation, $x + $w / 2, $y + $h / 2);
            $pdf->Text($x, $y + $h * 0.8, $text);
        }
        $pdf->restoreState();
    }

    /** @return array{0: float, 1: float} top-left of a box of size w×h anchored at $position */
    private function anchor(string $position, float $pw, float $ph, float $w, float $h): array
    {
        $m = 36.0;

        return match ($position) {
            'top-left' => [$m, $m],
            'top-right' => [$pw - $w - $m, $m],
            'bottom-left' => [$m, $ph - $h - $m],
            'bottom-right' => [$pw - $w - $m, $ph - $h - $m],
            'top' => [($pw - $w) / 2, $m],
            'bottom' => [($pw - $w) / 2, $ph - $h - $m],
            default => [($pw - $w) / 2, ($ph - $h) / 2],
        };
    }

    private function assertPage(int $page, int $count): void
    {
        if ($page < 1 || $page > $count) {
            throw new DomainException(__('errors.page_out_of_range', ['page' => $page, 'count' => $count]));
        }
    }

    private function cleanText(string $text): string
    {
        $text = preg_replace('/[^\P{C}\n\t]+/u', '', $text) ?? $text;

        return trim(preg_replace("/[ \t]+\n/", "\n", $text) ?? $text);
    }
}
