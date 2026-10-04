<?php

namespace App\Services\Storage;

use App\Models\Document;
use App\Models\DocumentAsset;
use App\Models\DocumentVersion;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Disk-agnostic private storage for every document artefact. Business code
 * never builds paths or touches Storage directly — swapping local ⇄ S3 is a
 * configuration change (DOCUMENT_DISK).
 */
class DocumentStorage
{
    public function diskName(): string
    {
        return config('docspace.storage.disk');
    }

    public function disk(?string $name = null): Filesystem
    {
        return Storage::disk($name ?? $this->diskName());
    }

    public function versionPath(Document $document, string $versionId, string $extension): string
    {
        return sprintf('%s/documents/%s/versions/%s.%s', $document->organization_id, $document->getKey(), $versionId, $extension);
    }

    public function thumbnailPath(Document $document, string $versionId, int $page): string
    {
        return sprintf('%s/documents/%s/pages/%s/%d.jpg', $document->organization_id, $document->getKey(), $versionId, $page);
    }

    public function assetPath(string $organizationId, string $assetId, string $extension): string
    {
        return sprintf('%s/assets/%s.%s', $organizationId, $assetId, $extension);
    }

    public function signaturePath(string $userId, string $signatureId): string
    {
        return sprintf('signatures/%s/%s.png', $userId, $signatureId);
    }

    /** Store a local file (stream) at $path on the document disk. */
    public function putFile(string $path, string $localPath): void
    {
        $stream = fopen($localPath, 'rb');
        try {
            $this->disk()->writeStream($path, $stream);
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }
    }

    public function put(string $path, string $contents): void
    {
        $this->disk()->put($path, $contents);
    }

    public function get(DocumentVersion|DocumentAsset $item): string
    {
        return $this->disk($item->disk)->get($item->storage_path);
    }

    public function delete(string $disk, string $path): void
    {
        $this->disk($disk)->delete($path);
    }

    public function deleteDirectory(string $disk, string $path): void
    {
        $this->disk($disk)->deleteDirectory($path);
    }

    /**
     * Copy a stored file to a local temporary path for native tools / parsers.
     * Caller is responsible for unlinking via TemporaryFiles.
     */
    public function toLocalTemp(DocumentVersion|DocumentAsset $item, TemporaryFiles $temp): string
    {
        $extension = pathinfo($item->storage_path, PATHINFO_EXTENSION) ?: 'bin';
        $local = $temp->path($extension);
        $in = $this->disk($item->disk)->readStream($item->storage_path);
        $out = fopen($local, 'wb');
        stream_copy_to_stream($in, $out);
        fclose($out);
        if (is_resource($in)) {
            fclose($in);
        }

        return $local;
    }

    /** Stream a stored file to the client without loading it in memory. */
    public function stream(DocumentVersion|DocumentAsset $item, string $filename, bool $attachment): StreamedResponse
    {
        $disk = $this->disk($item->disk);
        $safeName = Str::of($filename)->replaceMatches('/[^\w\-. ()]+/u', '_')->limit(150, '')->toString() ?: 'document';

        return new StreamedResponse(function () use ($disk, $item) {
            $stream = $disk->readStream($item->storage_path);
            fpassthru($stream);
            if (is_resource($stream)) {
                fclose($stream);
            }
        }, 200, [
            'Content-Type' => $item->mime_type,
            'Content-Length' => (string) $item->size_bytes,
            'Content-Disposition' => ($attachment ? 'attachment' : 'inline').'; filename="'.$safeName.'"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
