<?php

namespace App\Services\Pdf\Fpdi;

use setasign\Fpdi\Fpdi;

/**
 * FPDI/FPDF canvas with the extras the editor needs: transparency
 * (ExtGState), affine transforms, paths, ellipses and letter spacing.
 * Units are points; origin top-left (FPDF convention).
 */
class Canvas extends Fpdi
{
    /** @var array<int, array{parms: array<string, string>, n?: int}> */
    private array $extGStates = [];

    /** @var array<string, int> */
    private array $alphaCache = [];

    public function __construct()
    {
        parent::__construct('P', 'pt', 'A4');
        $this->SetAutoPageBreak(false);
        $this->SetMargins(0, 0, 0);
        $this->SetCreator('DocSpace', true);
        $this->SetCompression(true);
    }

    /** Import every page of $path and add it at its displayed size. Returns template ids by page. */
    public function importAll(string $path): array
    {
        $count = $this->setSourceFile($path);
        $templates = [];
        for ($i = 1; $i <= $count; $i++) {
            $templates[$i] = $this->importPage($i);
        }

        return $templates;
    }

    /** Add a page sized to a template and draw it. */
    public function addTemplatePage(string|int $template): array
    {
        $size = $this->getTemplateSize($template);
        $this->AddPage($size['orientation'], [$size['width'], $size['height']]);
        $this->useTemplate($template, 0, 0, $size['width'], $size['height']);

        return $size;
    }

    public function setAlpha(float $alpha, string $blendMode = 'Normal'): void
    {
        $alpha = max(0.0, min(1.0, $alpha));
        $key = sprintf('%.3F|%s', $alpha, $blendMode);
        if (! isset($this->alphaCache[$key])) {
            $n = count($this->extGStates) + 1;
            $this->extGStates[$n] = ['parms' => [
                'ca' => sprintf('%.3F', $alpha), 'CA' => sprintf('%.3F', $alpha), 'BM' => '/'.$blendMode,
            ]];
            $this->alphaCache[$key] = $n;
        }
        $this->_out(sprintf('/GS%d gs', $this->alphaCache[$key]));
    }

    public function saveState(): void
    {
        $this->_out('q');
    }

    public function restoreState(): void
    {
        $this->_out('Q');
    }

    /** Rotate subsequent drawing clockwise (as seen on screen) by $degrees around ($x, $y). */
    public function rotateAround(float $degrees, float $x, float $y): void
    {
        $a = deg2rad(-$degrees); // PDF space is y-up: clockwise on screen = negative angle
        $c = cos($a);
        $s = sin($a);
        $cx = $x * $this->k;
        $cy = ($this->h - $y) * $this->k;
        $this->_out(sprintf('%.5F %.5F %.5F %.5F %.3F %.3F cm', $c, $s, -$s, $c, $cx - $c * $cx + $s * $cy, $cy - $s * $cx - $c * $cy));
    }

    /** Raw transformation matrix in PDF (y-up) space. */
    public function transform(float $a, float $b, float $c, float $d, float $e, float $f): void
    {
        $this->_out(sprintf('%.5F %.5F %.5F %.5F %.3F %.3F cm', $a, $b, $c, $d, $e, $f));
    }

    public function SetCellMargin(float $margin): void
    {
        $this->cMargin = $margin;
    }

    public function pageHeight(): float
    {
        return $this->h;
    }

    public function setLetterSpacing(float $points): void
    {
        $this->_out(sprintf('%.3F Tc', $points));
    }

    /** @param list<array{0: float, 1: float}> $points */
    public function polyline(array $points, float $width, bool $round = true): void
    {
        if (count($points) < 2) {
            if (count($points) === 1) {
                [$x, $y] = $points[0];
                $this->ellipse($x, $y, $width / 2, $width / 2, 'F');
            }

            return;
        }
        $this->SetLineWidth($width);
        if ($round) {
            $this->_out('1 J 1 j');
        }
        $ops = [];
        foreach ($points as $i => [$x, $y]) {
            $ops[] = sprintf('%.3F %.3F %s', $x * $this->k, ($this->h - $y) * $this->k, $i === 0 ? 'm' : 'l');
        }
        $this->_out(implode(' ', $ops).' S');
        if ($round) {
            $this->_out('0 J 0 j');
        }
    }

    /** Filled polygon (used for arrow heads). */
    public function polygon(array $points, string $style = 'F'): void
    {
        $ops = [];
        foreach ($points as $i => [$x, $y]) {
            $ops[] = sprintf('%.3F %.3F %s', $x * $this->k, ($this->h - $y) * $this->k, $i === 0 ? 'm' : 'l');
        }
        $op = match ($style) {
            'F' => 'f', 'FD', 'DF' => 'b', default => 's',
        };
        $this->_out(implode(' ', $ops).' h '.$op);
    }

    public function ellipse(float $cx, float $cy, float $rx, float $ry, string $style = 'D'): void
    {
        $op = match ($style) {
            'F' => 'f', 'FD', 'DF' => 'B', default => 'S',
        };
        $lx = 4 / 3 * (M_SQRT2 - 1) * $rx;
        $ly = 4 / 3 * (M_SQRT2 - 1) * $ry;
        $k = $this->k;
        $h = $this->h;
        $this->_out(sprintf('%.3F %.3F m %.3F %.3F %.3F %.3F %.3F %.3F c',
            ($cx + $rx) * $k, ($h - $cy) * $k,
            ($cx + $rx) * $k, ($h - ($cy - $ly)) * $k, ($cx + $lx) * $k, ($h - ($cy - $ry)) * $k, $cx * $k, ($h - ($cy - $ry)) * $k));
        $this->_out(sprintf('%.3F %.3F %.3F %.3F %.3F %.3F c',
            ($cx - $lx) * $k, ($h - ($cy - $ry)) * $k, ($cx - $rx) * $k, ($h - ($cy - $ly)) * $k, ($cx - $rx) * $k, ($h - $cy) * $k));
        $this->_out(sprintf('%.3F %.3F %.3F %.3F %.3F %.3F c',
            ($cx - $rx) * $k, ($h - ($cy + $ly)) * $k, ($cx - $lx) * $k, ($h - ($cy + $ry)) * $k, $cx * $k, ($h - ($cy + $ry)) * $k));
        $this->_out(sprintf('%.3F %.3F %.3F %.3F %.3F %.3F c %s',
            ($cx + $lx) * $k, ($h - ($cy + $ry)) * $k, ($cx + $rx) * $k, ($h - ($cy + $ly)) * $k, ($cx + $rx) * $k, ($h - $cy) * $k, $op));
    }

    public function setHexDrawColor(string $hex): void
    {
        [$r, $g, $b] = self::hexToRgb($hex);
        $this->SetDrawColor($r, $g, $b);
    }

    public function setHexFillColor(string $hex): void
    {
        [$r, $g, $b] = self::hexToRgb($hex);
        $this->SetFillColor($r, $g, $b);
    }

    public function setHexTextColor(string $hex): void
    {
        [$r, $g, $b] = self::hexToRgb($hex);
        $this->SetTextColor($r, $g, $b);
    }

    /** @return array{0: int, 1: int, 2: int} */
    public static function hexToRgb(?string $hex): array
    {
        $hex = ltrim((string) $hex, '#');
        if (strlen($hex) === 3) {
            $hex = $hex[0].$hex[0].$hex[1].$hex[1].$hex[2].$hex[2];
        }
        if (! preg_match('/^[0-9a-fA-F]{6}/', $hex)) {
            return [0, 0, 0];
        }

        return [hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2))];
    }

    /** Core PDF fonts are WinAnsi; transliterate UTF-8 so text is never mangled into mojibake. */
    public static function encodeText(string $text): string
    {
        $converted = @iconv('UTF-8', 'windows-1252//TRANSLIT', $text);

        return $converted === false ? preg_replace('/[^\x20-\x7E\r\n\t]/', '?', $text) : $converted;
    }

    protected function _putextgstates(): void
    {
        foreach ($this->extGStates as $i => $state) {
            $this->_newobj();
            $this->extGStates[$i]['n'] = $this->n;
            $this->_put('<</Type /ExtGState');
            foreach ($state['parms'] as $k => $v) {
                $this->_put('/'.$k.' '.$v);
            }
            $this->_put('>>');
            $this->_put('endobj');
        }
    }

    protected function _putresourcedict(): void
    {
        parent::_putresourcedict();
        if ($this->extGStates !== []) {
            $this->_put('/ExtGState <<');
            foreach ($this->extGStates as $k => $state) {
                $this->_put('/GS'.$k.' '.$state['n'].' 0 R');
            }
            $this->_put('>>');
        }
    }

    protected function _putresources(): void
    {
        $this->_putextgstates();
        parent::_putresources();
    }

    protected function _enddoc(): void
    {
        if ($this->extGStates !== [] && $this->PDFVersion < '1.4') {
            $this->PDFVersion = '1.4';
        }
        parent::_enddoc();
    }
}
