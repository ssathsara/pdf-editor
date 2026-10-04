<?php

namespace App\Http\Controllers\Api\V1\Documents;

use App\Enums\JobStatus;
use App\Exceptions\DomainException;
use App\Http\Controllers\Controller;
use App\Http\Resources\ConversionJobResource;
use App\Http\Resources\DocumentVersionResource;
use App\Jobs\ApplyPageOperations;
use App\Jobs\GenerateEditedPdf;
use App\Models\ConversionJob;
use App\Models\Document;
use App\Models\DocumentVersion;
use App\Services\Activity\ActivityLogger;
use App\Services\Documents\EditorStateService;
use App\Services\Documents\VersionManager;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class VersionController extends Controller
{
    public function index(Document $document): JsonResponse
    {
        $this->authorize('view', $document);

        $versions = DocumentVersion::query()
            ->where('document_id', $document->id)
            ->with('creator:id,name')
            ->orderByDesc('version_number')
            ->get()
            ->each(fn (DocumentVersion $v) => $v->setRelation('document', $document));

        return ApiResponse::success(DocumentVersionResource::collection($versions)->resolve());
    }

    /** Save the editor's objects as a new version (queued flatten). */
    public function store(Request $request, Document $document, EditorStateService $editor): JsonResponse
    {
        $this->authorize('update', $document);
        $data = $request->validate([
            'from' => ['required', Rule::in(['editor'])],
            'base_version_id' => ['required', 'string'],
            'change_summary' => ['sometimes', 'nullable', 'string', 'max:500'],
        ]);

        if (! $document->isPdf() || ! $document->isReady()) {
            throw new DomainException(__('errors.document_not_ready'), 422);
        }
        if ($data['base_version_id'] !== $document->current_version_id) {
            throw new DomainException(__('errors.editor_conflict'), 409);
        }
        if (! $editor->hasObjects($document)) {
            throw new DomainException(__('errors.nothing_to_save'), 422);
        }
        // Redaction marks are only applied by the redaction tool; flattening must not silently drop them.
        if (\App\Models\DocumentAnnotation::query()->where('document_id', $document->id)->where('type', 'redaction')->exists()) {
            throw new DomainException(__('errors.pending_redactions'), 409);
        }

        $job = ConversionJob::create([
            'organization_id' => $document->organization_id,
            'user_id' => $request->user()->id,
            'operation' => 'flatten',
            'input' => ['document_id' => $document->id, 'base_version_id' => $data['base_version_id'], 'change_summary' => $data['change_summary'] ?? null],
            'status' => JobStatus::Queued,
        ]);
        GenerateEditedPdf::dispatch($job->id, $document->id);

        return ApiResponse::accepted(new ConversionJobResource($job->fresh()), __('app.job_queued'));
    }

    public function restore(Request $request, Document $document, DocumentVersion $version, VersionManager $versions, ActivityLogger $activity): JsonResponse
    {
        $this->authorize('update', $document);
        abort_unless($version->document_id === $document->id, 404);

        $new = $versions->restore($document, $version, $request->user());
        $activity->document('document.version_restored', $document, $request->user(), ['from_version' => $version->version_number, 'new_version' => $new->version_number]);

        return ApiResponse::created((new DocumentVersionResource($new->setRelation('document', $document->fresh())))->resolve());
    }

    /** Page management: reorder / rotate / delete pages → one new version. */
    public function pageOperations(Request $request, Document $document): JsonResponse
    {
        $this->authorize('update', $document);
        $data = $request->validate([
            'operations' => ['required', 'array', 'min:1', 'max:500'],
            'operations.*.type' => ['required', Rule::in(['rotate', 'delete', 'move'])],
            'operations.*.page' => ['required_if:operations.*.type,rotate,delete', 'integer', 'min:1'],
            'operations.*.angle' => ['required_if:operations.*.type,rotate', 'integer', Rule::in([90, 180, 270, -90])],
            'operations.*.from' => ['required_if:operations.*.type,move', 'integer', 'min:1'],
            'operations.*.to' => ['required_if:operations.*.type,move', 'integer', 'min:1'],
        ]);
        if (! $document->isPdf() || ! $document->isReady()) {
            throw new DomainException(__('errors.document_not_ready'), 422);
        }
        // Validate the plan synchronously so obvious errors return 422 immediately.
        ApplyPageOperations::plan((int) $document->page_count, $data['operations']);

        $job = ConversionJob::create([
            'organization_id' => $document->organization_id,
            'user_id' => $request->user()->id,
            'operation' => 'page_operations',
            'input' => ['document_id' => $document->id, 'operations' => $data['operations']],
            'status' => JobStatus::Queued,
        ]);
        ApplyPageOperations::dispatch($job->id, $document->id);

        return ApiResponse::accepted(new ConversionJobResource($job->fresh()), __('app.job_queued'));
    }
}
