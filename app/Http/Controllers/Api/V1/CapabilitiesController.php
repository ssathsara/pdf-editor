<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\Pdf\PdfEngine;
use App\Services\Processing\NativeTools;
use App\Services\Security\MalwareScanner;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

/**
 * Reports which engines/providers this deployment actually has, so the UI
 * can disable (and explain) features instead of faking them.
 */
class CapabilitiesController extends Controller
{
    public function __invoke(NativeTools $tools, PdfEngine $engine, MalwareScanner $scanner): JsonResponse
    {
        $native = $tools->report();

        return ApiResponse::success([
            'pdf' => [
                'inspect' => true, 'merge' => true, 'split' => true, 'extract' => true, 'rotate' => true, 'crop' => true,
                'edit' => true, 'watermark' => true, 'images_to_pdf' => true,
                'compress_lossy' => $native['ghostscript'],
                'compress_lossless' => $native['qpdf'],
                'protect' => $native['qpdf'],
                'modern_pdf_support' => $native['qpdf'], // PDF 1.5+ object streams for FPDI-based tools
                'server_rasterize' => $engine->canRasterize(),
                'redact' => true, // server raster when available, otherwise client-rendered pages
            ],
            'conversion' => [
                'office_to_pdf' => $native['libreoffice'],
                'pdf_to_office' => $native['libreoffice'],
                'pdf_to_images' => $engine->canRasterize(),
            ],
            'ocr' => ['available' => $native['tesseract'], 'engine' => config('docspace.ocr.driver')],
            'ai' => [
                'provider' => config('docspace.ai.provider'),
                'available' => config('docspace.ai.provider') !== 'null',
            ],
            'malware_scanning' => ['active' => $scanner->isActive(), 'engine' => $scanner->name()],
            'native_tools' => $native,
            'uploads' => [
                'max_size_mb' => config('docspace.uploads.max_size_mb'),
                'chunk_size_mb' => config('docspace.uploads.chunk_size_mb'),
                'types' => collect(config('docspace.uploads.types'))->map(fn ($exts) => array_keys($exts)),
            ],
        ]);
    }
}
