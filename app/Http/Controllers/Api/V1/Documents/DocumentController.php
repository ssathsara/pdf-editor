<?php

namespace App\Http\Controllers\Api\V1\Documents;

use App\Actions\Documents\DeleteDocument;
use App\Actions\Documents\DuplicateDocument;
use App\Actions\Documents\MoveDocument;
use App\Http\Controllers\Controller;
use App\Http\Resources\DocumentResource;
use App\Models\Document;
use App\Models\DocumentActivityLog;
use App\Models\DocumentUserState;
use App\Models\Folder;
use App\Models\Tag;
use App\Repositories\DocumentRepository;
use App\Services\Activity\ActivityLogger;
use App\Services\Tenancy\CurrentOrganization;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class DocumentController extends Controller
{
    public function __construct(
        private readonly ActivityLogger $activity,
        private readonly CurrentOrganization $currentOrganization,
    ) {}

    public function index(Request $request, DocumentRepository $documents): JsonResponse
    {
        $filters = $request->validate([
            'scope' => ['sometimes', Rule::in(DocumentRepository::SCOPES)],
            'folder_id' => ['sometimes', 'nullable', 'string', 'max:26'],
            'q' => ['sometimes', 'nullable', 'string', 'max:200'],
            'tag' => ['sometimes', 'nullable', 'string', 'max:60'],
            'kind' => ['sometimes', 'nullable', Rule::in(['pdf', 'image', 'docx', 'xlsx', 'pptx'])],
            'sort' => ['sometimes', Rule::in(['title', 'created_at', 'updated_at', 'size'])],
            'dir' => ['sometimes', Rule::in(['asc', 'desc'])],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $organization = $this->currentOrganization->for($request->user());

        return ApiResponse::paginated($documents->list($request->user(), $organization, $filters), DocumentResource::class);
    }

    public function show(Request $request, Document $document): JsonResponse
    {
        $this->authorize('view', $document);

        DocumentUserState::query()->upsert(
            [['document_id' => $document->id, 'user_id' => $request->user()->id, 'last_opened_at' => now(), 'is_favorite' => false, 'created_at' => now(), 'updated_at' => now()]],
            ['document_id', 'user_id'],
            ['last_opened_at', 'updated_at'],
        );

        return ApiResponse::success(new DocumentResource($document->load(['owner:id,name,email', 'folder:id,name', 'tags:id,name,color', 'currentVersion'])));
    }

    public function update(Request $request, Document $document, MoveDocument $move): JsonResponse
    {
        $data = $request->validate([
            'title' => ['sometimes', 'required', 'string', 'max:200'],
            'folder_id' => ['sometimes', 'nullable', 'string'],
            'metadata' => ['sometimes', 'array', 'max:50'],
            'metadata.*' => ['nullable', 'max:2000'],
        ]);

        if (array_key_exists('title', $data) || array_key_exists('metadata', $data)) {
            $this->authorize('update', $document);
        }
        if (array_key_exists('folder_id', $data)) {
            $this->authorize('delete', $document); // moving is an owner-level action
            $folder = $data['folder_id'] ? Folder::query()->where('organization_id', $document->organization_id)->findOrFail($data['folder_id']) : null;
            $move->handle($request->user(), $document, $folder);
        }

        if (array_key_exists('title', $data) && $data['title'] !== $document->title) {
            $this->activity->document('document.renamed', $document, $request->user(), ['from' => $document->title, 'to' => $data['title']]);
            $document->title = $data['title'];
        }
        if (array_key_exists('metadata', $data)) {
            $document->metadata = [...($document->metadata ?? []), ...$data['metadata']];
        }
        $document->save();

        return ApiResponse::success(new DocumentResource($document->load(['owner:id,name,email', 'folder:id,name', 'tags:id,name,color', 'currentVersion'])), __('app.saved'));
    }

    public function destroy(Request $request, Document $document, DeleteDocument $delete): JsonResponse
    {
        $this->authorize('delete', $document);
        $delete->trash($request->user(), $document);

        return ApiResponse::success(message: __('app.deleted'));
    }

    public function restore(Request $request, string $documentId, DeleteDocument $delete): JsonResponse
    {
        $document = Document::onlyTrashed()->findOrFail($documentId);
        $this->authorize('restore', $document);
        $delete->restore($request->user(), $document);

        return ApiResponse::success(new DocumentResource($document->fresh()), __('app.restored'));
    }

    public function forceDestroy(Request $request, string $documentId, DeleteDocument $delete): JsonResponse
    {
        $document = Document::withTrashed()->findOrFail($documentId);
        $this->authorize('forceDelete', $document);
        $delete->purge($request->user(), $document);

        return ApiResponse::success(message: __('app.permanently_deleted'));
    }

    public function duplicate(Request $request, Document $document, DuplicateDocument $duplicate): JsonResponse
    {
        $this->authorize('download', $document); // duplicating = obtaining the bytes
        $data = $request->validate(['folder_id' => ['sometimes', 'nullable', 'string'], 'title' => ['sometimes', 'string', 'max:200']]);

        $organization = $this->currentOrganization->for($request->user());
        $folder = ! empty($data['folder_id']) ? Folder::query()->where('organization_id', $organization->id)->findOrFail($data['folder_id']) : null;
        $copy = $duplicate->handle($request->user(), $document, $organization, $folder, $data['title'] ?? null);

        return ApiResponse::created(new DocumentResource($copy->load(['owner:id,name,email', 'folder:id,name', 'tags:id,name,color', 'currentVersion'])));
    }

    public function favorite(Request $request, Document $document): JsonResponse
    {
        $this->authorize('view', $document);
        $on = $request->isMethod('post');
        DocumentUserState::query()->upsert(
            [['document_id' => $document->id, 'user_id' => $request->user()->id, 'is_favorite' => $on, 'created_at' => now(), 'updated_at' => now()]],
            ['document_id', 'user_id'],
            ['is_favorite', 'updated_at'],
        );

        return ApiResponse::success(['is_favorite' => $on]);
    }

    public function archive(Request $request, Document $document): JsonResponse
    {
        $this->authorize('delete', $document);
        $archive = $request->isMethod('post');
        $document->forceFill(['archived_at' => $archive ? now() : null])->save();
        $this->activity->document($archive ? 'document.archived' : 'document.unarchived', $document, $request->user());

        return ApiResponse::success(new DocumentResource($document));
    }

    public function syncTags(Request $request, Document $document): JsonResponse
    {
        $this->authorize('update', $document);
        $data = $request->validate([
            'tags' => ['present', 'array', 'max:20'],
            'tags.*' => ['string', 'min:1', 'max:40'],
        ]);

        $ids = collect($data['tags'])
            ->map(fn ($name) => trim(mb_strtolower($name)))
            ->filter()->unique()
            ->map(fn ($name) => Tag::query()->firstOrCreate(['organization_id' => $document->organization_id, 'name' => $name])->id);
        $document->tags()->sync($ids->all());
        $document->touch();

        return ApiResponse::success($document->tags()->get(['tags.id', 'tags.name', 'tags.color'])->map->only(['id', 'name', 'color']));
    }

    public function activity(Request $request, Document $document): JsonResponse
    {
        $this->authorize('view', $document);

        $logs = DocumentActivityLog::query()
            ->where('document_id', $document->id)
            ->with('user:id,name,email')
            ->latest('created_at')
            ->paginate(min(100, (int) $request->integer('per_page', 30)));

        return ApiResponse::success(
            $logs->getCollection()->map(fn (DocumentActivityLog $log) => [
                'id' => $log->id,
                'event' => $log->event,
                'user' => $log->user ? ['id' => $log->user->id, 'name' => $log->user->name] : null,
                'via_share_link' => $log->share_link_id !== null,
                'context' => $log->context,
                'created_at' => $log->created_at?->toIso8601String(),
            ]),
            meta: ['current_page' => $logs->currentPage(), 'last_page' => $logs->lastPage(), 'total' => $logs->total(), 'per_page' => $logs->perPage()],
        );
    }
}
