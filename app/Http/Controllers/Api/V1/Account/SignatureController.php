<?php

namespace App\Http\Controllers\Api\V1\Account;

use App\Http\Controllers\Controller;
use App\Models\Signature;
use App\Services\Documents\AssetService;
use App\Services\Storage\DocumentStorage;
use App\Services\Storage\TemporaryFiles;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Saved personal signatures/initials. Drawn and typed signatures are
 * rendered to PNG in the browser (canvas) and uploaded like an image; the
 * method/text/font are kept as metadata.
 */
class SignatureController extends Controller
{
    public function __construct(private readonly DocumentStorage $storage) {}

    public function index(Request $request): JsonResponse
    {
        $signatures = Signature::query()->where('user_id', $request->user()->id)->latest()->get();

        return ApiResponse::success($signatures->map(fn (Signature $s) => $this->payload($s)));
    }

    public function store(Request $request, AssetService $assets): JsonResponse
    {
        $data = $request->validate([
            'file' => ['required', 'file', 'max:2048'],
            'kind' => ['required', 'in:signature,initials'],
            'method' => ['required', 'in:draw,type,upload'],
            'typed_text' => ['nullable', 'required_if:method,type', 'string', 'max:120'],
            'font' => ['nullable', 'string', 'max:60'],
            'is_default' => ['sometimes', 'boolean'],
        ]);

        $temp = new TemporaryFiles;
        try {
            [$path, $mime] = $assets->normalise($request->file('file')->getRealPath(), $temp);
            $id = (string) Str::ulid();
            $storagePath = $this->storage->signaturePath($request->user()->id, $id);
            $this->storage->putFile($storagePath, $path);
        } finally {
            $temp->cleanup();
        }

        if ($request->boolean('is_default')) {
            Signature::query()->where('user_id', $request->user()->id)->where('kind', $data['kind'])->update(['is_default' => false]);
        }

        $signature = new Signature([
            'user_id' => $request->user()->id,
            'kind' => $data['kind'],
            'method' => $data['method'],
            'disk' => $this->storage->diskName(),
            'storage_path' => $storagePath,
            'typed_text' => $data['typed_text'] ?? null,
            'font' => $data['font'] ?? null,
            'is_default' => $request->boolean('is_default'),
        ]);
        $signature->id = $id;
        $signature->save();

        return ApiResponse::created($this->payload($signature));
    }

    public function image(Request $request, string $signatureId): Response
    {
        $signature = Signature::query()->where('user_id', $request->user()->id)->findOrFail($signatureId);

        return response($this->storage->disk($signature->disk)->get($signature->storage_path), 200, [
            'Content-Type' => 'image/png',
            'Cache-Control' => 'private, max-age=3600',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function destroy(Request $request, string $signatureId): JsonResponse
    {
        $signature = Signature::query()->where('user_id', $request->user()->id)->findOrFail($signatureId);
        $this->storage->delete($signature->disk, $signature->storage_path);
        $signature->delete();

        return ApiResponse::success(message: __('app.deleted'));
    }

    private function payload(Signature $s): array
    {
        return [
            'id' => $s->id,
            'kind' => $s->kind,
            'method' => $s->method,
            'typed_text' => $s->typed_text,
            'font' => $s->font,
            'is_default' => $s->is_default,
            'image_url' => url("/api/v1/me/signatures/{$s->id}/image"),
            'created_at' => $s->created_at?->toIso8601String(),
        ];
    }
}
