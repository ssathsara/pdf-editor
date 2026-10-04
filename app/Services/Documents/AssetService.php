<?php

namespace App\Services\Documents;

use App\Exceptions\DomainException;
use App\Models\Document;
use App\Models\DocumentAsset;
use App\Models\Signature;
use App\Models\User;
use App\Services\Storage\DocumentStorage;
use App\Services\Storage\TemporaryFiles;
use Illuminate\Support\Str;

/**
 * Images and signatures placed in the editor. Every upload is decoded and
 * re-encoded with GD: this strips metadata/polyglot payloads and yields a
 * format FPDF can embed (PNG with alpha or JPEG).
 */
class AssetService
{
    private const MAX_PIXELS = 40_000_000;

    public function __construct(private readonly DocumentStorage $storage) {}

    public function createFromUpload(Document $document, User $user, string $localPath, string $type = 'image'): DocumentAsset
    {
        $temp = new TemporaryFiles;
        try {
            [$normalised, $mime, $width, $height] = $this->normalise($localPath, $temp);

            return $this->store($document, $user, $normalised, $mime, $width, $height, $type);
        } finally {
            $temp->cleanup();
        }
    }

    public function createFromSignature(Document $document, User $user, Signature $signature): DocumentAsset
    {
        $temp = new TemporaryFiles;
        try {
            $local = $temp->write($this->storage->disk($signature->disk)->get($signature->storage_path), 'png');
            [$normalised, $mime, $width, $height] = $this->normalise($local, $temp);

            return $this->store($document, $user, $normalised, $mime, $width, $height, $signature->kind === 'initials' ? 'initials' : 'signature');
        } finally {
            $temp->cleanup();
        }
    }

    /** @return array{0: string, 1: string, 2: int, 3: int} path, mime, width, height */
    public function normalise(string $localPath, TemporaryFiles $temp): array
    {
        $info = @getimagesize($localPath);
        $allowed = config('docspace.uploads.editor_asset_mimes');
        if ($info === false || ! in_array($info['mime'], $allowed, true)) {
            throw new DomainException(__('errors.upload_type_not_allowed'), 422, ['file' => [__('errors.upload_type_not_allowed')]]);
        }
        if ($info[0] * $info[1] > self::MAX_PIXELS) {
            throw new DomainException(__('errors.image_too_large'), 422);
        }

        $image = match ($info['mime']) {
            'image/png' => @imagecreatefrompng($localPath),
            'image/jpeg' => @imagecreatefromjpeg($localPath),
            'image/webp' => @imagecreatefromwebp($localPath),
        };
        if (! $image) {
            throw new DomainException(__('errors.upload_type_not_allowed'), 422);
        }

        // JPEG stays JPEG (smaller); PNG/WebP become PNG preserving transparency.
        if ($info['mime'] === 'image/jpeg') {
            $out = $temp->path('jpg');
            imagejpeg($image, $out, 90);
            $mime = 'image/jpeg';
        } else {
            imagepalettetotruecolor($image);
            imagealphablending($image, false);
            imagesavealpha($image, true);
            $out = $temp->path('png');
            imageinterlace($image, false);
            imagepng($image, $out, 6);
            $mime = 'image/png';
        }
        imagedestroy($image);

        return [$out, $mime, $info[0], $info[1]];
    }

    private function store(Document $document, User $user, string $path, string $mime, int $width, int $height, string $type): DocumentAsset
    {
        $id = (string) Str::ulid();
        $storagePath = $this->storage->assetPath($document->organization_id, $id, $mime === 'image/jpeg' ? 'jpg' : 'png');
        $this->storage->putFile($storagePath, $path);

        $asset = new DocumentAsset([
            'organization_id' => $document->organization_id,
            'document_id' => $document->id,
            'owner_id' => $user->id,
            'type' => $type,
            'disk' => $this->storage->diskName(),
            'storage_path' => $storagePath,
            'mime_type' => $mime,
            'size_bytes' => filesize($path),
            'width' => $width,
            'height' => $height,
        ]);
        $asset->id = $id;
        $asset->save();

        return $asset;
    }
}
