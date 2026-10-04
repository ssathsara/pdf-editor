<?php

namespace App\Http\Controllers\Api\V1\Documents;

use App\Events\DocumentAccessed;
use App\Http\Controllers\Controller;
use App\Models\Document;
use App\Models\DocumentPage;
use App\Models\DocumentVersion;
use App\Services\Activity\ActivityLogger;
use App\Services\Storage\DocumentStorage;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

/**
 * Streams document bytes. Inline viewing requires `view`; saving a copy
 * (disposition=attachment) requires `download`. Storage paths are never exposed.
 */
class DocumentFileController extends Controller
{
    public function __construct(
        private readonly DocumentStorage $storage,
        private readonly ActivityLogger $activity,
    ) {}

    public function file(Request $request, Document $document): Response
    {
        $attachment = $request->query('disposition') === 'attachment';
        $this->authorize($attachment ? 'download' : 'view', $document);

        $version = $request->filled('version')
            ? DocumentVersion::query()->where('document_id', $document->id)->findOrFail($request->query('version'))
            : $document->currentVersion;
        abort_if($version === null, 404);

        $user = $request->user();
        if ($attachment) {
            $this->activity->document('document.downloaded', $document, $user, ['version' => $version->version_number]);
            event(new DocumentAccessed($document, 'downloaded', $user));
        } elseif (Cache::add("viewed:{$document->id}:{$user->id}", 1, 900)) {
            // Count a view at most once per 15 minutes per user.
            $this->activity->document('document.viewed', $document, $user);
            event(new DocumentAccessed($document, 'viewed', $user));
        }

        $extension = pathinfo($version->storage_path, PATHINFO_EXTENSION);

        return $this->storage->stream($version, $document->title.'.'.$extension, $attachment);
    }

    public function pages(Request $request, Document $document): JsonResponse
    {
        $this->authorize('view', $document);
        $versionId = $request->query('version', $document->current_version_id);

        $pages = DocumentPage::query()
            ->where('document_id', $document->id)
            ->where('document_version_id', $versionId)
            ->orderBy('page_number')
            ->get(['page_number', 'width_pt', 'height_pt', 'rotation', 'thumbnail_path', 'text_source']);

        return ApiResponse::success($pages->map(fn (DocumentPage $p) => [
            'number' => $p->page_number,
            'width' => $p->width_pt,
            'height' => $p->height_pt,
            'rotation' => $p->rotation,
            'has_text' => $p->text_source !== null,
            'text_source' => $p->text_source,
            'thumbnail_url' => $p->thumbnail_path ? url("/api/v1/documents/{$document->id}/pages/{$p->page_number}/thumbnail?version={$versionId}") : null,
        ]), meta: ['version_id' => $versionId]);
    }

    public function thumbnail(Request $request, Document $document, int $page): Response
    {
        $this->authorize('view', $document);
        $record = DocumentPage::query()
            ->where('document_id', $document->id)
            ->where('document_version_id', $request->query('version', $document->current_version_id))
            ->where('page_number', $page)
            ->whereNotNull('thumbnail_path')
            ->firstOrFail();

        $disk = $this->storage->disk();

        return response($disk->get($record->thumbnail_path), 200, [
            'Content-Type' => 'image/jpeg',
            'Cache-Control' => 'private, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
