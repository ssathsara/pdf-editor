<?php

namespace App\Services\Pdf;

use App\Services\Pdf\Fpdi\Canvas;

/**
 * Draws editor objects (docs/PDF_EDITOR.md) onto a Canvas page. Geometry is
 * PDF points with a top-left origin, which is FPDF's native convention, so
 * no coordinate conversion happens here beyond rotation about the centre.
 */
class ObjectRenderer
{
    private const FONT_MAP = [
        'helvetica' => 'Helvetica', 'arial' => 'Helvetica', 'inter' => 'Helvetica', 'sans-serif' => 'Helvetica',
        'times' => 'Times', 'times new roman' => 'Times', 'georgia' => 'Times', 'serif' => 'Times',
        'courier' => 'Courier', 'courier new' => 'Courier', 'monospace' => 'Courier',
    ];

    /** Object types that are never flattened by the generic renderer. */
    public const SKIPPED_TYPES = ['redaction'];

    /**
     * @param  callable(string): ?string  $assetPath
     */
    public function render(Canvas $pdf, array $object, callable $assetPath): void
    {
        $type = $object['type'] ?? '';
        if (in_array($type, self::SKIPPED_TYPES, true)) {
            return;
        }

        $g = $this->geometry($object['geometry'] ?? []);
        $p = $object['properties'] ?? [];
        $opacity = isset($p['opacity']) ? (float) $p['opacity'] : 1.0;

        $pdf->saveState();
        try {
            if ($g['rotation'] != 0.0) {
                $pdf->rotateAround($g['rotation'], $g['x'] + $g['width'] / 2, $g['y'] + $g['height'] / 2);
            }
            if ($opacity < 1.0) {
                $pdf->setAlpha($opacity);
            }

            match ($type) {
                'text' => $this->text($pdf, $g, $p),
                'image', 'signature', 'initials' => $this->image($pdf, $g, $p, $object, $assetPath),
                'highlight' => $this->highlight($pdf, $g, $p),
                'underline', 'strike' => $this->textLine($pdf, $g, $p, $type),
                'ink' => $this->ink($pdf, $p),
                'rect' => $this->rect($pdf, $g, $p),
                'ellipse' => $this->ellipse($pdf, $g, $p),
                'line', 'arrow' => $this->line($pdf, $p, $type === 'arrow'),
                'note' => $this->note($pdf, $g, $p),
                'field' => $this->field($pdf, $g, $p),
                'whiteout' => $this->whiteout($pdf, $g, $p),
                default => null,
            };
        } finally {
            $pdf->restoreState();
        }
    }

    private function geometry(array $g): array
    {
        return [
            'x' => (float) ($g['x'] ?? 0), 'y' => (float) ($g['y'] ?? 0),
            'width' => max(0.0, (float) ($g['width'] ?? 0)), 'height' => max(0.0, (float) ($g['height'] ?? 0)),
            'rotation' => (float) ($g['rotation'] ?? 0),
        ];
    }

    private function text(Canvas $pdf, array $g, array $p): void
    {
        $family = self::FONT_MAP[strtolower((string) ($p['fontFamily'] ?? 'helvetica'))] ?? 'Helvetica';
        $style = (! empty($p['bold']) ? 'B' : '').(! empty($p['italic']) ? 'I' : '').(! empty($p['underline']) ? 'U' : '');
        $size = max(4.0, min(400.0, (float) ($p['fontSize'] ?? 12)));
        $lineHeight = $size * max(0.8, (float) ($p['lineHeight'] ?? 1.2));
        $align = ['left' => 'L', 'center' => 'C', 'right' => 'R', 'justify' => 'J'][$p['align'] ?? 'left'] ?? 'L';

        if (! empty($p['background'])) {
            $pdf->setHexFillColor($p['background']);
            $pdf->Rect($g['x'], $g['y'], $g['width'], $g['height'], 'F');
        }

        $pdf->SetFont($family, $style, $size);
        $pdf->setHexTextColor($p['color'] ?? '#000000');
        $letterSpacing = (float) ($p['letterSpacing'] ?? 0);
        if ($letterSpacing != 0.0) {
            $pdf->setLetterSpacing($letterSpacing);
        }

        // Cell padding 0 so the PDF matches the on-screen text box.
        $pdf->SetCellMargin(0);
        $pdf->SetXY($g['x'], $g['y']);
        $pdf->MultiCell(max($g['width'], 1), $lineHeight, Canvas::encodeText((string) ($p['text'] ?? '')), 0, $align);

        if ($letterSpacing != 0.0) {
            $pdf->setLetterSpacing(0);
        }
    }

    private function image(Canvas $pdf, array $g, array $p, array $object, callable $assetPath): void
    {
        $assetId = $object['assetId'] ?? $p['assetId'] ?? null;
        $file = $assetId ? $assetPath((string) $assetId) : null;
        if ($file === null || ! is_file($file) || $g['width'] <= 0 || $g['height'] <= 0) {
            return;
        }
        $pdf->Image($file, $g['x'], $g['y'], $g['width'], $g['height']);
    }

    private function highlight(Canvas $pdf, array $g, array $p): void
    {
        $pdf->setAlpha((float) ($p['opacity'] ?? 0.35), 'Multiply');
        $pdf->setHexFillColor($p['color'] ?? '#facc15');
        foreach ($this->rects($g, $p) as $r) {
            $pdf->Rect($r['x'], $r['y'], $r['width'], $r['height'], 'F');
        }
    }

    private function textLine(Canvas $pdf, array $g, array $p, string $type): void
    {
        $pdf->setHexDrawColor($p['color'] ?? ($type === 'strike' ? '#dc2626' : '#2563eb'));
        foreach ($this->rects($g, $p) as $r) {
            $pdf->SetLineWidth(max(0.5, $r['height'] * 0.08));
            $y = $type === 'strike' ? $r['y'] + $r['height'] / 2 : $r['y'] + $r['height'] * 0.92;
            $pdf->Line($r['x'], $y, $r['x'] + $r['width'], $y);
        }
    }

    private function rects(array $g, array $p): array
    {
        $rects = $p['rects'] ?? null;
        if (! is_array($rects) || $rects === []) {
            return [$g];
        }

        return array_map(fn ($r) => $this->geometry($r), $rects);
    }

    private function ink(Canvas $pdf, array $p): void
    {
        $pdf->setHexDrawColor($p['color'] ?? '#111827');
        $width = max(0.25, (float) ($p['strokeWidth'] ?? 2));
        foreach ($p['paths'] ?? [] as $path) {
            $points = array_values(array_filter(array_map(
                fn ($pt) => is_array($pt) && count($pt) >= 2 ? [(float) $pt[0], (float) $pt[1]] : null,
                (array) $path,
            )));
            $pdf->polyline($points, $width);
        }
    }

    private function rect(Canvas $pdf, array $g, array $p): void
    {
        $style = $this->shapeStyle($pdf, $p);
        if ($style !== '') {
            $pdf->Rect($g['x'], $g['y'], $g['width'], $g['height'], $style);
        }
    }

    private function ellipse(Canvas $pdf, array $g, array $p): void
    {
        $style = $this->shapeStyle($pdf, $p);
        if ($style !== '') {
            $pdf->ellipse($g['x'] + $g['width'] / 2, $g['y'] + $g['height'] / 2, $g['width'] / 2, $g['height'] / 2, $style);
        }
    }

    private function shapeStyle(Canvas $pdf, array $p): string
    {
        $stroke = $p['stroke'] ?? '#111827';
        $fill = $p['fill'] ?? null;
        $style = '';
        if ($stroke) {
            $pdf->setHexDrawColor($stroke);
            $pdf->SetLineWidth(max(0.25, (float) ($p['strokeWidth'] ?? 2)));
            $style .= 'D';
        }
        if ($fill) {
            $pdf->setHexFillColor($fill);
            $style = 'F'.$style;
        }

        return $style;
    }

    private function line(Canvas $pdf, array $p, bool $arrow): void
    {
        [$x1, $y1, $x2, $y2] = array_map('floatval', array_pad($p['points'] ?? [0, 0, 0, 0], 4, 0));
        $width = max(0.25, (float) ($p['strokeWidth'] ?? 2));
        $color = $p['stroke'] ?? '#111827';
        $pdf->setHexDrawColor($color);
        $pdf->polyline([[$x1, $y1], [$x2, $y2]], $width);

        if ($arrow) {
            $angle = atan2($y2 - $y1, $x2 - $x1);
            $len = max(8.0, $width * 4);
            $spread = deg2rad(25);
            $pdf->setHexFillColor($color);
            $pdf->polygon([
                [$x2, $y2],
                [$x2 - $len * cos($angle - $spread), $y2 - $len * sin($angle - $spread)],
                [$x2 - $len * cos($angle + $spread), $y2 - $len * sin($angle + $spread)],
            ]);
        }
    }

    private function note(Canvas $pdf, array $g, array $p): void
    {
        $pdf->setHexFillColor($p['color'] ?? '#fef08a');
        $pdf->setHexDrawColor('#ca8a04');
        $pdf->SetLineWidth(0.75);
        $pdf->Rect($g['x'], $g['y'], max($g['width'], 24), max($g['height'], 24), 'DF');
        $pdf->SetFont('Helvetica', '', 8);
        $pdf->SetTextColor(66, 32, 6);
        $pdf->SetCellMargin(3);
        $pdf->SetXY($g['x'], $g['y'] + 2);
        $pdf->MultiCell(max($g['width'], 24), 10, Canvas::encodeText((string) ($p['text'] ?? '')), 0, 'L');
    }

    private function field(Canvas $pdf, array $g, array $p): void
    {
        $pdf->setHexDrawColor('#6366f1');
        $pdf->SetLineWidth(0.75);
        if (($p['fieldType'] ?? 'text') === 'checkbox') {
            $size = min($g['width'], $g['height']);
            $pdf->Rect($g['x'], $g['y'], $size, $size, 'D');
            if (! empty($p['value'])) {
                $pdf->polyline([[$g['x'] + $size * 0.2, $g['y'] + $size * 0.55], [$g['x'] + $size * 0.42, $g['y'] + $size * 0.78], [$g['x'] + $size * 0.8, $g['y'] + $size * 0.25]], max(1, $size * 0.1));
            }

            return;
        }
        $pdf->Rect($g['x'], $g['y'], $g['width'], $g['height'], 'D');
        $value = (string) ($p['value'] ?? '');
        $label = $value !== '' ? $value : (string) ($p['label'] ?? '');
        if ($label !== '') {
            $pdf->SetFont('Helvetica', $value !== '' ? '' : 'I', min(11, max(6, $g['height'] * 0.55)));
            $value !== '' ? $pdf->SetTextColor(17, 24, 39) : $pdf->SetTextColor(99, 102, 241);
            $pdf->SetCellMargin(3);
            $pdf->SetXY($g['x'], $g['y']);
            $pdf->Cell($g['width'], $g['height'], Canvas::encodeText($label), 0, 0, 'L');
        }
    }

    private function whiteout(Canvas $pdf, array $g, array $p): void
    {
        $pdf->setHexFillColor($p['color'] ?? '#ffffff');
        $pdf->Rect($g['x'], $g['y'], $g['width'], $g['height'], 'F');
    }
}
