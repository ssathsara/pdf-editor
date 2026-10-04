<?php

namespace App\Http\Controllers\Api\V1\Documents;

use App\Actions\Documents\CreateDocumentFromFile;
use App\Actions\Documents\MoveDocument;
use App\Exceptions\DomainException;
use App\Http\Controllers\Controller;
use App\Http\Resources\DocumentResource;
use App\Models\ChunkedUpload;
use App\Models\Document;
use App\Models\Folder;
use App\Models\Organization;
use App\Models\User;
use App\Services\Storage\TemporaryFiles;
use App\Services\Tenancy\CurrentOrganization;
use App\Support\ApiResponse;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Direct uploads (≤ one chunk) and resumable chunked uploads. Chunks are
 * written to private temp storage and assembled server-side; the assembled
 * file then goes through the same CreateDocumentFromFile pipeline.
 */
class UploadController extends Controller
{
    public function __construct(
        private readonly CreateDocumentFromFile $create,
        private readonly CurrentOrganization $currentOrganization,
        private readonly MoveDocument $move,
    ) {}

    public function store(Request $request): JsonResponse
    {
        $this->authorize('create', Document::class);
        $maxKb = config('docspace.uploads.max_size_mb') * 1024;
        $request->validate([
            'file' => ['required', 'file', 'max:'.$maxKb],
            'folder_id' => ['sometimes', 'nullable', 'string'],
            'allow_duplicate' => ['sometimes', 'boolean'],
        ]);

        $user = $request->user();
        $organization = $this->currentOrganization->for($user);
        $folder = $this->folder($user, $organization, $request->input('folder_id'));
        $file = $request->file('file');

        $document = $this->create->handle(
            $user, $organization, $file->getRealPath(), $file->getClientOriginalName(), $folder,
            allowDuplicate: $request->boolean('allow_duplicate'),
        );

        return ApiResponse::created(new DocumentResource($document->load(['owner:id,name,email', 'folder:id,name', 'currentVersion'])), __('app.uploaded'));
    }

    public function initChunked(Request $request): JsonResponse
    {
        $this->authorize('create', Document::class);
        $maxBytes = config('docspace.uploads.max_size_mb') * 1024 * 1024;
        $chunkBytes = config('docspace.uploads.chunk_size_mb') * 1024 * 1024;
        $data = $request->validate([
            'filename' => ['required', 'string', 'max:255'],
            'total_bytes' => ['required', 'integer', 'min:1', 'max:'.$maxBytes],
            'folder_id' => ['sometimes', 'nullable', 'string'],
        ]);

        $user = $request->user();
        $organization = $this->currentOrganization->for($user);
        $folder = $this->folder($user, $organization, $data['folder_id'] ?? null);

        $upload = ChunkedUpload::create([
            'user_id' => $user->id,
            'organization_id' => $organization->id,
            'folder_id' => $folder?->id,
            'filename' => $data['filename'],
            'total_bytes' => $data['total_bytes'],
            'total_chunks' => (int) ceil($data['total_bytes'] / $chunkBytes),
            'status' => 'pending',
            'expires_at' => now()->addHours(config('docspace.uploads.chunk_session_hours')),
        ]);

        return ApiResponse::created([
            'id' => $upload->id,
            'chunk_size' => $chunkBytes,
            'total_chunks' => $upload->total_chunks,
            'expires_at' => $upload->expires_at->toIso8601String(),
        ]);
    }

    public function chunk(Request $request, string $uploadId, int $index): JsonResponse
    {
        $upload = $this->ownedPendingUpload($request, $uploadId);
        if ($index < 0 || $index >= $upload->total_chunks) {
            throw new DomainException(__('errors.validation'), 422, ['index' => ['Invalid chunk index.']]);
        }

        $chunkBytes = config('docspace.uploads.chunk_size_mb') * 1024 * 1024;
        $request->validate(['chunk' => ['required', 'file', 'max:'.($chunkBytes / 1024 + 1)]]);

        $dir = $this->chunkDirectory($upload);
        $request->file('chunk')->move($dir, sprintf('%06d.part', $index));
        $received = count(glob($dir.DIRECTORY_SEPARATOR.'*.part') ?: []);
        $upload->forceFill(['received_chunks' => $received])->save();

        return ApiResponse::success(['received_chunks' => $received, 'total_chunks' => $upload->total_chunks]);
    }

    public function complete(Request $request, string $uploadId): JsonResponse
    {
        $upload = $this->ownedPendingUpload($request, $uploadId);
        $dir = $this->chunkDirectory($upload);

        $missing = [];
        for ($i = 0; $i < $upload->total_chunks; $i++) {
            if (! is_file(sprintf('%s/%06d.part', $dir, $i))) {
                $missing[] = $i;
            }
        }
        if ($missing !== []) {
            throw new DomainException(__('errors.upload_incomplete', ['missing' => implode(', ', array_slice($missing, 0, 10))]), 422, ['missing_chunks' => $missing]);
        }

        $temp = new TemporaryFiles;
        try {
            $assembled = $temp->path(pathinfo($upload->filename, PATHINFO_EXTENSION) ?: 'bin');
            $out = fopen($assembled, 'wb');
            for ($i = 0; $i < $upload->total_chunks; $i++) {
                $in = fopen(sprintf('%s/%06d.part', $dir, $i), 'rb');
                stream_copy_to_stream($in, $out);
                fclose($in);
            }
            fclose($out);

            if (filesize($assembled) !== $upload->total_bytes) {
                $upload->forceFill(['status' => 'failed'])->save();
                throw new DomainException(__('errors.upload_incomplete', ['missing' => 'size mismatch']), 422);
            }

            $user = $request->user();
            $document = $this->create->handle(
                $user,
                Organization::findOrFail($upload->organization_id),
                $assembled,
                $upload->filename,
                $upload->folder_id ? Folder::find($upload->folder_id) : null,
                allowDuplicate: $request->boolean('allow_duplicate'),
            );
            $upload->forceFill(['status' => 'completed'])->save();

            return ApiResponse::created(new DocumentResource($document->load(['owner:id,name,email', 'folder:id,name', 'currentVersion'])), __('app.uploaded'));
        } finally {
            $temp->cleanup();
            TemporaryFiles::remove($dir);
        }
    }

    private function ownedPendingUpload(Request $request, string $uploadId): ChunkedUpload
    {
        $upload = ChunkedUpload::query()
            ->whereKey($uploadId)
            ->where('user_id', $request->user()->id)
            ->where('status', 'pending')
            ->where('expires_at', '>', now())
            ->firstOrFail();

        return $upload;
    }

    private function chunkDirectory(ChunkedUpload $upload): string
    {
        $dir = TemporaryFiles::root().DIRECTORY_SEPARATOR.'uploads'.DIRECTORY_SEPARATOR.$upload->id;
        if (! is_dir($dir)) {
            mkdir($dir, 0770, true);
        }

        return $dir;
    }

    private function folder(User $user, Organization $organization, ?string $folderId): ?Folder
    {
        if (! $folderId) {
            return null;
        }
        $folder = Folder::query()->where('organization_id', $organization->id)->findOrFail($folderId);
        if (! $this->move->canUseFolder($user, $folder)) {
            throw new AuthorizationException;
        }

        return $folder;
    }
}
