<?php

namespace App\Services\Uploads;

use App\Exceptions\DomainException;
use ZipArchive;

/**
 * Server-side file identification. The client-declared MIME type is never
 * trusted: we sniff magic bytes with finfo, require the extension to agree
 * with the sniffed type, and verify OOXML containers structurally.
 */
class FileInspector
{
    public function inspect(string $localPath, string $originalName): InspectedFile
    {
        $size = filesize($localPath);
        $maxBytes = config('docspace.uploads.max_size_mb') * 1024 * 1024;

        if ($size === false || $size === 0) {
            throw new DomainException(__('errors.upload_empty'), 422, ['file' => [__('errors.upload_empty')]]);
        }
        if ($size > $maxBytes) {
            throw new DomainException(__('errors.upload_too_large', ['max' => config('docspace.uploads.max_size_mb')]), 422);
        }

        $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        $sniffed = (new \finfo(FILEINFO_MIME_TYPE))->file($localPath) ?: 'application/octet-stream';

        foreach (config('docspace.uploads.types') as $kind => $extensions) {
            if (! isset($extensions[$extension])) {
                continue;
            }
            if (! in_array($sniffed, $extensions[$extension], true)) {
                break;
            }
            if (in_array($kind, ['docx', 'xlsx', 'pptx'], true) && ! $this->isOfficeContainer($localPath, $kind)) {
                break;
            }
            if ($kind === 'pdf' && ! $this->hasPdfHeader($localPath)) {
                break;
            }

            return new InspectedFile(
                kind: $kind,
                mimeType: $this->canonicalMime($kind, $sniffed),
                extension: $extension === 'jpeg' ? 'jpg' : ($extension === 'tif' ? 'tiff' : $extension),
                sizeBytes: $size,
                checksum: hash_file('sha256', $localPath),
            );
        }

        throw new DomainException(__('errors.upload_type_not_allowed'), 422, ['file' => [__('errors.upload_type_not_allowed')]]);
    }

    private function hasPdfHeader(string $path): bool
    {
        $handle = fopen($path, 'rb');
        $head = fread($handle, 1024);
        fclose($handle);

        return str_contains($head, '%PDF-');
    }

    private function isOfficeContainer(string $path, string $kind): bool
    {
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            return false;
        }
        $marker = ['docx' => 'word/document.xml', 'xlsx' => 'xl/workbook.xml', 'pptx' => 'ppt/presentation.xml'][$kind];
        $ok = $zip->locateName('[Content_Types].xml') !== false && $zip->locateName($marker) !== false;
        $zip->close();

        return $ok;
    }

    private function canonicalMime(string $kind, string $sniffed): string
    {
        return match ($kind) {
            'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
            default => $sniffed,
        };
    }
}
