<?php

namespace App\Services\Tools;

use App\Actions\Documents\CreateDocumentFromFile;
use App\Enums\VersionSource;
use App\Exceptions\DomainException;
use App\Models\ConversionJob;
use App\Models\Document;
use App\Models\DocumentPage;
use App\Models\Organization;
use App\Models\User;
use App\Services\Activity\ActivityLogger;
use App\Services\Conversion\LibreOfficeConverter;
use App\Services\Documents\EditorStateService;
use App\Services\Documents\VersionManager;
use App\Services\Pdf\PdfEngine;
use App\Services\Pdf\RedactionService;
use App\Services\Storage\DocumentStorage;
use App\Services\Storage\TemporaryFiles;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;
use ZipArchive;

/**
 * Executes PDF tool operations for RunPdfTool. Each public method is one
 * tool; adding a tool = one method + its validation in ToolController.
 * Tools either create new documents (through the normal upload pipeline,
 * so quotas/scanning/processing apply) or add a version to the source.
 */
class ToolRunner
{
    public const OPERATIONS = ['merge', 'split', 'extract', 'rotate', 'crop', 'compress', 'watermark', 'protect', 'redact', 'images_to_pdf', 'convert'];

    private TemporaryFiles $temp;

    private ConversionJob $job;

    private User $user;

    public function __construct(
        private readonly PdfEngine $engine,
        private readonly DocumentStorage $storage,
        private readonly CreateDocumentFromFile $create,
        private readonly VersionManager $versions,
        private readonly RedactionService $redaction,
        private readonly LibreOfficeConverter $converter,
        private readonly EditorStateService $editor,
        private readonly ActivityLogger $activity,
    ) {}

    /** @return array output payload stored on the job */
    public function run(ConversionJob $job, User $user): array
    {
        $this->job = $job;
        $this->user = $user;
        $this->temp = new TemporaryFiles;

        try {
            $operation = Str::camel($job->operation);
            $output = $this->{$operation}($job->input);
            foreach ((array) ($job->input['document_ids'] ?? [$job->input['document_id'] ?? null]) as $id) {
                if ($id && ($doc = Document::find($id))) {
                    $this->activity->document("tool.{$job->operation}", $doc, $user, ['job_id' => $job->id]);
                }
            }

            return $output;
        } finally {
            $this->temp->cleanup();
            TemporaryFiles::remove(self::jobScratch($job->id));
        }
    }

    public static function jobScratch(string $jobId): string
    {
        return TemporaryFiles::root().DIRECTORY_SEPARATOR.'jobs'.DIRECTORY_SEPARATOR.$jobId;
    }

    // ------------------------------------------------------------------ tools

    private function merge(array $in): array
    {
        $paths = array_map(fn ($id) => $this->local($this->document($id)), $in['document_ids']);
        $out = $this->temp->path('pdf');
        $this->engine->merge($paths, $out);
        $this->progress(70);

        return $this->newDocuments([[$out, ($in['title'] ?? null) ?: __('tools.merged_title', ['count' => count($paths)])]]);
    }

    private function split(array $in): array
    {
        $source = $this->document($in['document_id']);
        $local = $this->local($source);
        $count = (int) $source->page_count;
        $groups = ($in['mode'] ?? 'every_page') === 'every_page'
            ? array_map(fn ($p) => [$p], range(1, $count))
            : PageRange::groups($in['ranges'] ?? '', $count);

        if (count($groups) > 200) {
            throw new DomainException(__('tools.too_many_outputs'));
        }

        $outputs = [];
        foreach ($groups as $i => $pages) {
            $out = $this->temp->path('pdf');
            $this->engine->extractPages($local, $pages, $out);
            $label = count($pages) === 1 ? (string) $pages[0] : $pages[0].'-'.end($pages);
            $outputs[] = [$out, __('tools.split_title', ['title' => $source->title, 'pages' => $label])];
            $this->progress(10 + (int) (60 * ($i + 1) / count($groups)));
        }

        return $this->newDocuments($outputs, $source->folder_id);
    }

    private function extract(array $in): array
    {
        $source = $this->document($in['document_id']);
        $pages = PageRange::parse($in['pages'], (int) $source->page_count);
        $out = $this->temp->path('pdf');
        $this->engine->extractPages($this->local($source), $pages, $out);

        return $this->newDocuments([[$out, __('tools.extract_title', ['title' => $source->title])]], $source->folder_id);
    }

    private function rotate(array $in): array
    {
        $source = $this->document($in['document_id'], edit: true);
        $pages = PageRange::parse($in['pages'] ?? 'all', (int) $source->page_count);
        $out = $this->temp->path('pdf');
        $this->engine->rotatePages($this->local($source), array_fill_keys($pages, (int) $in['angle']), $out);

        return $this->newVersion($source, $out, __('tools.rotated', ['angle' => $in['angle'], 'count' => count($pages)]));
    }

    private function crop(array $in): array
    {
        $source = $this->document($in['document_id'], edit: true);
        $pages = PageRange::parse($in['pages'] ?? 'all', (int) $source->page_count);
        $box = array_map('floatval', $in['box']);
        $out = $this->temp->path('pdf');
        $this->engine->cropPages($this->local($source), array_fill_keys($pages, $box), $out);

        return $this->newVersion($source, $out, __('tools.cropped', ['count' => count($pages)]));
    }

    private function compress(array $in): array
    {
        $source = $this->document($in['document_id'], edit: true);
        $out = $this->temp->path('pdf');
        $this->engine->compress($this->local($source), $in['level'], $out);
        $before = $source->currentVersion->size_bytes;
        $after = filesize($out);

        if ($after >= $before) {
            // Never replace a file with a bigger one.
            return ['document_ids' => [$source->id], 'version_ids' => [], 'message' => __('tools.already_optimal'), 'size_before' => $before, 'size_after' => $before];
        }

        return [...$this->newVersion($source, $out, __('tools.compressed', ['level' => $in['level']])), 'size_before' => $before, 'size_after' => $after];
    }

    private function watermark(array $in): array
    {
        $source = $this->document($in['document_id'], edit: true);
        $pages = PageRange::parse($in['pages'] ?? 'all', (int) $source->page_count);
        $text = strtr((string) ($in['text'] ?? ''), [
            '{{user_name}}' => $this->user->name,
            '{{user_email}}' => $this->user->email,
            '{{date}}' => now()->timezone($this->user->timezone ?: 'UTC')->toDateString(),
            '{{document_title}}' => $source->title,
        ]);
        $out = $this->temp->path('pdf');
        $this->engine->watermark($this->local($source), [
            'type' => 'text',
            'text' => $text,
            'opacity' => (float) ($in['opacity'] ?? 0.2),
            'rotation' => (float) ($in['rotation'] ?? -45),
            'position' => $in['position'] ?? 'center',
            'font_size' => (int) ($in['font_size'] ?? 48),
            'font' => $in['font'] ?? 'helvetica',
            'color' => $in['color'] ?? '#dc2626',
            'pages' => $pages,
        ], $out);

        return $this->newVersion($source, $out, __('tools.watermarked'));
    }

    private function protect(array $in): array
    {
        $source = $this->document($in['document_id']);
        $out = $this->temp->path('pdf');
        $this->engine->encrypt(
            $this->local($source),
            $out,
            isset($in['user_password']) ? Crypt::decryptString($in['user_password']) : null,
            Crypt::decryptString($in['owner_password']),
            $in['permissions'] ?? [],
        );

        // Encrypted output is delivered as a download, not stored as an editable document.
        return $this->export($out, Str::slug($source->title).'-protected.pdf', 'application/pdf');
    }

    private function redact(array $in): array
    {
        $source = $this->document($in['document_id'], edit: true);
        if ($this->editor->hasObjects($source)) {
            throw new DomainException(__('errors.save_edits_first'), 409);
        }

        $areas = [];
        foreach ($in['areas'] as $a) {
            $areas[(int) $a['page']][] = ['x' => (float) $a['x'], 'y' => (float) $a['y'], 'width' => (float) $a['width'], 'height' => (float) $a['height']];
        }
        $sizes = DocumentPage::query()
            ->where('document_version_id', $source->current_version_id)
            ->get(['page_number', 'width_pt', 'height_pt'])
            ->mapWithKeys(fn ($p) => [$p->page_number => ['width' => $p->width_pt, 'height' => $p->height_pt]])
            ->all();

        $rasters = [];
        foreach (glob(self::jobScratch($this->job->id).DIRECTORY_SEPARATOR.'page-*.png') ?: [] as $file) {
            $rasters[(int) preg_replace('/\D/', '', basename($file))] = $file;
        }

        $out = $this->temp->path('pdf');
        $this->redaction->redact($this->local($source), $areas, $sizes, $rasters, $out, $this->temp);

        return $this->newVersion($source, $out, __('tools.redacted', ['count' => count($in['areas'])]), VersionSource::Redaction);
    }

    private function imagesToPdf(array $in): array
    {
        $images = [];
        foreach ($in['document_ids'] as $id) {
            $doc = $this->document($id, kind: 'image');
            $images[] = $this->pdfCompatibleImage($this->local($doc));
        }
        $out = $this->temp->path('pdf');
        $this->engine->imagesToPdf($images, $out);

        return $this->newDocuments([[$out, ($in['title'] ?? null) ?: __('tools.images_title', ['count' => count($images)])]]);
    }

    private function convert(array $in): array
    {
        $source = $this->document($in['document_id'], kind: null);
        $to = $in['to'];
        $local = $this->local($source);

        if ($source->kind === 'pdf' && in_array($to, ['jpg', 'png'], true)) {
            $pages = PageRange::parse($in['pages'] ?? 'all', (int) $source->page_count);
            $zip = $this->temp->path('zip');
            $archive = new ZipArchive;
            $archive->open($zip, ZipArchive::CREATE);
            foreach ($pages as $i => $page) {
                $png = $this->temp->path('png');
                $this->engine->rasterizePage($local, $page, (int) ($in['dpi'] ?? 150), $png);
                if ($to === 'jpg') {
                    $jpg = $this->temp->path('jpg');
                    imagejpeg(imagecreatefrompng($png), $jpg, 88);
                    $png = $jpg;
                }
                $archive->addFile($png, sprintf('%s-page-%03d.%s', Str::slug($source->title), $page, $to));
                $this->progress(10 + (int) (80 * ($i + 1) / count($pages)));
            }
            $archive->close();

            return $this->export($zip, Str::slug($source->title)."-{$to}.zip", 'application/zip');
        }

        $converted = $this->converter->convert($local, $source->kind, $to, $this->temp);

        return $this->newDocuments([[$converted, $source->title.'.'.$to]], $source->folder_id);
    }

    // ------------------------------------------------------------- helpers

    private function document(string $id, bool $edit = false, ?string $kind = 'pdf'): Document
    {
        $document = Document::query()->findOrFail($id);
        // Authorization was checked at request time; re-check here in case access changed while queued.
        $permission = $edit ? 'update' : 'download';
        if (! $this->user->can($permission, $document)) {
            throw new DomainException(__('errors.forbidden'), 403);
        }
        if (! $document->isReady()) {
            throw new DomainException(__('errors.document_not_ready'));
        }
        if ($kind !== null && $document->kind !== $kind) {
            throw new DomainException($kind === 'pdf' ? __('errors.not_a_pdf') : __('errors.upload_type_not_allowed'));
        }

        return $document;
    }

    private function local(Document $document): string
    {
        return $this->storage->toLocalTemp($document->currentVersion, $this->temp);
    }

    /** @param list<array{0: string, 1: string}> $files [path, title] */
    private function newDocuments(array $files, ?string $folderId = null): array
    {
        $organization = Organization::findOrFail($this->job->organization_id);
        $folder = $folderId ? \App\Models\Folder::query()->where('organization_id', $organization->id)->where('owner_id', $this->user->id)->find($folderId) : null;
        $ids = [];
        foreach ($files as [$path, $title]) {
            $extension = pathinfo($path, PATHINFO_EXTENSION);
            $name = str_ends_with(strtolower($title), '.'.$extension) ? $title : $title.'.'.$extension;
            $ids[] = $this->create->handle($this->user, $organization, $path, $name, $folder, pathinfo($name, PATHINFO_FILENAME), VersionSource::Tool, allowDuplicate: true)->id;
        }

        return ['document_ids' => $ids];
    }

    private function newVersion(Document $document, string $path, string $summary, VersionSource $source = VersionSource::Tool): array
    {
        $version = $this->versions->createFromLocalFile($document, $path, $source, $this->user, $summary, 'application/pdf', 'pdf');

        return ['document_ids' => [$document->id], 'version_ids' => [$version->id]];
    }

    private function export(string $path, string $filename, string $mime): array
    {
        $storagePath = sprintf('%s/exports/%s/%s', $this->job->organization_id, $this->job->id, basename($filename));
        $this->storage->putFile($storagePath, $path);

        return ['export' => [
            'disk' => $this->storage->diskName(), 'path' => $storagePath, 'filename' => $filename,
            'mime_type' => $mime, 'size_bytes' => filesize($path), 'expires_at' => now()->addDays(config('docspace.retention.conversion_output_days'))->toIso8601String(),
        ]];
    }

    /** FPDF embeds JPEG/PNG only: convert WebP; TIFF needs Imagick. */
    private function pdfCompatibleImage(string $path): string
    {
        $info = getimagesize($path);
        return match ($info['mime'] ?? '') {
            'image/jpeg', 'image/png' => $path,
            'image/webp' => (function () use ($path) {
                $png = $this->temp->path('png');
                imagepng(imagecreatefromwebp($path), $png);

                return $png;
            })(),
            'image/tiff' => extension_loaded('imagick')
                ? (function () use ($path) {
                    $png = $this->temp->path('png');
                    $im = new \Imagick($path);
                    $im->setImageFormat('png');
                    $im->writeImage($png);

                    return $png;
                })()
                : throw new \App\Exceptions\CapabilityUnavailableException('TIFF → PDF', 'Install the imagick PHP extension.'),
            default => throw new DomainException(__('errors.upload_type_not_allowed')),
        };
    }

    private function progress(int $percent): void
    {
        $this->job->forceFill(['progress' => min(95, $percent)])->saveQuietly();
    }
}
