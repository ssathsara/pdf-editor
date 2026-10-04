<?php

namespace App\Http\Controllers\Api\V1\Documents;

use App\Exceptions\DomainException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Documents\SaveEditorStateRequest;
use App\Models\Document;
use App\Models\DocumentAsset;
use App\Models\Signature;
use App\Services\Documents\AssetService;
use App\Services\Documents\EditorStateService;
use App\Services\Storage\DocumentStorage;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EditorController extends Controller
{
    public function __construct(private readonly EditorStateService $editor) {}

    public function show(Document $document): JsonResponse
    {
        $this->authorize('view', $document);

        return ApiResponse::success($this->editor->get($document));
    }

    public function update(SaveEditorStateRequest $request, Document $document): JsonResponse
    {
        $this->authorize('update', $document);
        $this->ensureEditable($document);
        $data = $request->validated();

        return ApiResponse::success($this->editor->save(
            $document, $request->user(), (int) $data['revision'], $data['base_version_id'], $data['objects'],
        ));
    }

    public function storeAsset(Request $request, Document $document, AssetService $assets): JsonResponse
    {
        $this->authorize('update', $document);
        $request->validate([
            'file' => ['required_without:signature_id', 'file', 'max:'.config('docspace.uploads.editor_asset_max_kb')],
            'signature_id' => ['required_without:file', 'string'],
            'type' => ['sometimes', 'in:image,signature,initials'],
        ]);

        if ($request->filled('signature_id')) {
            $signature = Signature::query()->where('user_id', $request->user()->id)->findOrFail($request->input('signature_id'));
            $asset = $assets->createFromSignature($document, $request->user(), $signature);
        } else {
            $asset = $assets->createFromUpload($document, $request->user(), $request->file('file')->getRealPath(), $request->input('type', 'image'));
        }

        return ApiResponse::created($this->assetPayload($asset));
    }

    public function showAsset(Document $document, DocumentAsset $asset, DocumentStorage $storage): Response
    {
        $this->authorize('view', $document);
        abort_unless($asset->document_id === $document->id, 404);

        return $storage->stream($asset, 'asset.'.($asset->mime_type === 'image/jpeg' ? 'jpg' : 'png'), false);
    }

    private function ensureEditable(Document $document): void
    {
        if (! $document->isPdf() || ! $document->isReady()) {
            throw new DomainException($document->isPdf() ? __('errors.document_not_ready') : __('errors.not_a_pdf'), 422);
        }
    }

    private function assetPayload(DocumentAsset $asset): array
    {
        return [
            'id' => $asset->id,
            'type' => $asset->type,
            'mime_type' => $asset->mime_type,
            'width' => $asset->width,
            'height' => $asset->height,
            'url' => url("/api/v1/documents/{$asset->document_id}/assets/{$asset->id}"),
        ];
    }
}
