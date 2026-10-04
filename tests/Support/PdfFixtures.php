<?php

namespace Tests\Support;

use FPDF;

/** Generates small, real PDFs for tests (no binary fixtures in the repo). */
final class PdfFixtures
{
    /**
     * @param  list<string>  $pageTexts  one entry per page
     * @param  array{0: float, 1: float}  $size  width, height in points
     */
    public static function make(array $pageTexts = ['Hello DocSpace'], array $size = [595.28, 841.89]): string
    {
        $pdf = new FPDF('P', 'pt', $size);
        $pdf->SetCompression(false);
        foreach ($pageTexts as $text) {
            $pdf->AddPage($size[0] > $size[1] ? 'L' : 'P', $size);
            $pdf->SetFont('Helvetica', '', 14);
            $pdf->SetXY(72, 72);
            $pdf->MultiCell(400, 18, $text);
        }

        return $pdf->Output('S');
    }

    public static function write(string $dir, array $pageTexts = ['Hello DocSpace'], array $size = [595.28, 841.89]): string
    {
        $path = rtrim($dir, '/\\').DIRECTORY_SEPARATOR.uniqid('fixture_', true).'.pdf';
        file_put_contents($path, self::make($pageTexts, $size));

        return $path;
    }

    public static function png(int $w = 40, int $h = 20, array $rgb = [37, 99, 235]): string
    {
        $img = imagecreatetruecolor($w, $h);
        imagefill($img, 0, 0, imagecolorallocate($img, ...$rgb));
        ob_start();
        imagepng($img);

        return (string) ob_get_clean();
    }
}
