<?php

namespace App\Http\Controllers\Api\V1\Tools;

use App\Enums\JobStatus;
use App\Exceptions\CapabilityUnavailableException;
use App\Exceptions\DomainException;
use App\Http\Controllers\Controller;
use App\Http\Resources\ConversionJobResource;
use App\Jobs\RunPdfTool;
use App\Models\ConversionJob;
use App\Models\Document;
use App\Services\Conversion\LibreOfficeConverter;
use App\Services\Pdf\PdfEngine;
use App\Services\Processing\NativeTools;
use App\Services\Tenancy\CurrentOrganization;
use App\Services\Tools\ToolRunner;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Validation\Rule;

/**
 * POST /tools/{operation}: validates input, checks permissions and server
 * capabilities up front (so the user gets 403/422/503 immediately), then
 * queues RunPdfTool and returns 202 with the job to poll.
 */
class ToolController extends Controller
{
    /** Operations that write a new version of their source document. */
    private const IN_PLACE = ['rotate', 'crop', 'compress', 'watermark', 'redact'];

    public function __invoke(Request $request, string $operation, CurrentOrganization $current, NativeTools $tools, PdfEngine $engine, LibreOfficeConverter $converter): JsonResponse
    {
        abort_unless(in_array($operation, ToolRunner::OPERATIONS, true), 404);
        $data = $request->validate($this->rules($operation));

        // Authorize every referenced document now (download = read the bytes; edit for in-place tools).
        $ids = $data['document_ids'] ?? [$data['document_id']];
        $documents = Document::query()->whereIn('id', $ids)->get()->keyBy('id');
        foreach ($ids as $id) {
            $document = $documents->get($id) ?? abort(404);
            $this->authorize(in_array($operation, self::IN_PLACE, true) ? 'update' : 'download', $document);
            if (! $document->isReady()) {
                throw new DomainException(__('errors.document_not_ready'));
            }
        }

        $this->ensureCapabilities($operation, $data, $documents->first(), $tools, $engine, $converter);

        $job = ConversionJob::create([
            'organization_id' => $current->for($request->user())->id,
            'user_id' => $request->user()->id,
            'operation' => $operation,
            'input' => collect($data)->except(['rasters', 'user_password', 'owner_password'])->all() + array_filter([
                // Encrypted at rest; decrypted only by the worker and wiped when the job ends.
                'user_password' => isset($data['user_password']) ? Crypt::encryptString($data['user_password']) : null,
                'owner_password' => isset($data['owner_password']) ? Crypt::encryptString($data['owner_password']) : null,
            ]),
            'status' => JobStatus::Queued,
        ]);

        // Client-rendered page rasters for redaction (only used when the server cannot rasterize).
        if ($operation === 'redact' && $request->hasFile('rasters')) {
            $dir = ToolRunner::jobScratch($job->id);
            @mkdir($dir, 0770, true);
            foreach ($request->file('rasters') as $page => $file) {
                $file->move($dir, 'page-'.(int) $page.'.png');
            }
        }

        RunPdfTool::dispatch($job->id, in_array($operation, self::IN_PLACE, true) ? $data['document_id'] : null);

        return ApiResponse::accepted(new ConversionJobResource($job->fresh()), __('app.job_queued'));
    }

    private function rules(string $operation): array
    {
        $single = ['document_id' => ['required', 'string', 'size:26']];
        $pages = ['pages' => ['sometimes', 'string', 'max:500']];

        return match ($operation) {
            'merge' => ['document_ids' => ['required', 'array', 'min:2', 'max:50'], 'document_ids.*' => ['string', 'size:26', 'distinct'], 'title' => ['sometimes', 'nullable', 'string', 'max:200']],
            'images_to_pdf' => ['document_ids' => ['required', 'array', 'min:1', 'max:100'], 'document_ids.*' => ['string', 'size:26', 'distinct'], 'title' => ['sometimes', 'nullable', 'string', 'max:200']],
            'split' => $single + ['mode' => ['required', Rule::in(['every_page', 'ranges'])], 'ranges' => ['required_if:mode,ranges', 'nullable', 'string', 'max:500']],
            'extract' => $single + ['pages' => ['required', 'string', 'max:500']],
            'rotate' => $single + $pages + ['angle' => ['required', Rule::in([90, 180, 270])]],
            'crop' => $single + $pages + [
                'box' => ['required', 'array'], 'box.x' => ['required', 'numeric', 'min:0'], 'box.y' => ['required', 'numeric', 'min:0'],
                'box.width' => ['required', 'numeric', 'min:10'], 'box.height' => ['required', 'numeric', 'min:10'],
            ],
            'compress' => $single + ['level' => ['required', Rule::in(['maximum', 'recommended', 'high_quality', 'lossless'])]],
            'watermark' => $single + $pages + [
                'text' => ['required', 'string', 'max:120'], 'opacity' => ['sometimes', 'numeric', 'between:0.05,1'],
                'rotation' => ['sometimes', 'numeric', 'between:-180,180'], 'font_size' => ['sometimes', 'integer', 'between:8,200'],
                'position' => ['sometimes', Rule::in(['center', 'top', 'bottom', 'top-left', 'top-right', 'bottom-left', 'bottom-right'])],
                'color' => ['sometimes', 'regex:/^#[0-9a-fA-F]{6}$/'], 'font' => ['sometimes', Rule::in(['helvetica', 'times', 'courier'])],
            ],
            'protect' => $single + [
                'user_password' => ['nullable', 'string', 'min:4', 'max:100'], 'owner_password' => ['required', 'string', 'min:6', 'max:100', 'different:user_password'],
                'permissions' => ['sometimes', 'array'], 'permissions.print' => ['boolean'], 'permissions.copy' => ['boolean'], 'permissions.modify' => ['boolean'], 'permissions.extract' => ['boolean'],
            ],
            'redact' => $single + [
                'areas' => ['required', 'array', 'min:1', 'max:1000'], 'areas.*.page' => ['required', 'integer', 'min:1'],
                'areas.*.x' => ['required', 'numeric', 'min:0'], 'areas.*.y' => ['required', 'numeric', 'min:0'],
                'areas.*.width' => ['required', 'numeric', 'min:1'], 'areas.*.height' => ['required', 'numeric', 'min:1'],
                'confirm' => ['accepted'],
                'rasters' => ['sometimes', 'array', 'max:200'], 'rasters.*' => ['file', 'mimes:png', 'max:20480'],
            ],
            'convert' => $single + $pages + ['to' => ['required', Rule::in(['pdf', 'docx', 'xlsx', 'pptx', 'jpg', 'png'])], 'dpi' => ['sometimes', 'integer', Rule::in([72, 150, 300])]],
        };
    }

    private function ensureCapabilities(string $operation, array $data, ?Document $document, NativeTools $tools, PdfEngine $engine, LibreOfficeConverter $converter): void
    {
        match (true) {
            $operation === 'compress' && $data['level'] === 'lossless' => $tools->require('qpdf', 'Lossless compression uses qpdf.'),
            $operation === 'compress' => $tools->require('ghostscript', 'Lossy compression uses Ghostscript.'),
            $operation === 'protect' => $tools->require('qpdf', 'Password protection uses qpdf (AES-256).'),
            $operation === 'redact' && ! $engine->canRasterize() && ! request()->hasFile('rasters') => throw new DomainException(__('errors.redaction_raster_required'), 422),
            $operation === 'convert' && in_array($data['to'], ['jpg', 'png'], true) => $engine->canRasterize() ?: throw new CapabilityUnavailableException('PDF → image', 'Install Ghostscript or poppler-utils.'),
            $operation === 'convert' => $converter->supports($document->kind, $data['to'])
                ? $tools->require('libreoffice')
                : throw new CapabilityUnavailableException("{$document->kind} → {$data['to']}"),
            default => null,
        };
    }
}
