<?php

namespace App\Services\Documents;

use App\Exceptions\DomainException;
use App\Models\Document;
use App\Models\DocumentAnnotation;
use App\Models\DocumentAsset;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Persists the editor's object list. One PUT replaces the whole state for
 * the document inside a transaction, guarded by an optimistic revision so
 * two tabs cannot silently overwrite each other (HTTP 409).
 */
class EditorStateService
{
    /** @return array{base_version_id: ?string, revision: int, objects: list<array>} */
    public function get(Document $document): array
    {
        $objects = DocumentAnnotation::query()
            ->where('document_id', $document->id)
            ->where('base_version_id', $document->current_version_id)
            ->orderBy('page_number')->orderBy('z_index')
            ->get()
            ->map(fn (DocumentAnnotation $a) => $this->serialize($a))
            ->values()
            ->all();

        return [
            'base_version_id' => $document->current_version_id,
            'revision' => $document->editor_revision,
            'objects' => $objects,
        ];
    }

    /**
     * @param  list<array>  $objects
     * @return array{revision: int, saved_at: string}
     */
    public function save(Document $document, User $user, int $revision, string $baseVersionId, array $objects): array
    {
        return DB::transaction(function () use ($document, $user, $revision, $baseVersionId, $objects) {
            $locked = Document::query()->whereKey($document->id)->lockForUpdate()->firstOrFail();

            if ($locked->current_version_id !== $baseVersionId || $locked->editor_revision !== $revision) {
                throw new DomainException(__('errors.editor_conflict'), 409, [
                    'revision' => $locked->editor_revision,
                    'base_version_id' => $locked->current_version_id,
                ]);
            }

            $pageCount = (int) $locked->page_count;
            $assetIds = collect($objects)->pluck('assetId')->filter()->unique()->values();
            $validAssets = DocumentAsset::query()->where('document_id', $locked->id)->whereIn('id', $assetIds)->pluck('id')->flip();

            $rows = [];
            foreach ($objects as $object) {
                if ($pageCount > 0 && $object['page'] > $pageCount) {
                    throw new DomainException(__('errors.page_out_of_range', ['page' => $object['page'], 'count' => $pageCount]), 422);
                }
                $assetId = $object['assetId'] ?? null;
                if ($assetId !== null && ! $validAssets->has($assetId)) {
                    throw new DomainException(__('errors.validation'), 422, ['assetId' => ['Unknown asset.']]);
                }
                $rows[] = [
                    'id' => $object['id'],
                    'document_id' => $locked->id,
                    'base_version_id' => $baseVersionId,
                    'page_number' => (int) $object['page'],
                    'type' => $object['type'],
                    'geometry' => json_encode([
                        'x' => (float) $object['geometry']['x'],
                        'y' => (float) $object['geometry']['y'],
                        'width' => (float) $object['geometry']['width'],
                        'height' => (float) $object['geometry']['height'],
                        'rotation' => (float) ($object['geometry']['rotation'] ?? 0),
                    ]),
                    'properties' => json_encode($object['properties'] ?? []),
                    'z_index' => (int) ($object['zIndex'] ?? 0),
                    'asset_id' => $assetId,
                    'updated_by' => $user->id,
                    'created_by' => $user->id,
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
            }

            $ids = array_column($rows, 'id');
            DocumentAnnotation::query()->where('document_id', $locked->id)->whereNotIn('id', $ids)->delete();
            foreach (array_chunk($rows, 200) as $chunk) {
                DocumentAnnotation::query()->upsert(
                    $chunk,
                    ['id'],
                    ['page_number', 'type', 'geometry', 'properties', 'z_index', 'asset_id', 'updated_by', 'updated_at'],
                );
            }

            $locked->forceFill(['editor_revision' => $revision + 1])->saveQuietly();

            return ['revision' => $revision + 1, 'saved_at' => now()->toIso8601String()];
        });
    }

    /** Objects grouped by page, in the shape PdfEngine::applyObjects expects. */
    public function objectsByPage(Document $document, string $baseVersionId): array
    {
        return DocumentAnnotation::query()
            ->where('document_id', $document->id)
            ->where('base_version_id', $baseVersionId)
            ->get()
            ->groupBy('page_number')
            ->map(fn ($items) => $items->map(fn (DocumentAnnotation $a) => [...$this->serialize($a), 'properties' => $a->properties ?? []])->values()->all())
            ->all();
    }

    public function hasObjects(Document $document): bool
    {
        return DocumentAnnotation::query()
            ->where('document_id', $document->id)
            ->where('base_version_id', $document->current_version_id)
            ->exists();
    }

    public function clear(Document $document): void
    {
        DocumentAnnotation::query()->where('document_id', $document->id)->delete();
        Document::query()->whereKey($document->id)->increment('editor_revision');
    }

    private function serialize(DocumentAnnotation $a): array
    {
        return [
            'id' => $a->id,
            'page' => $a->page_number,
            'type' => $a->type,
            'geometry' => $a->geometry,
            'properties' => $a->properties ?: (object) [],
            'assetId' => $a->asset_id,
            'zIndex' => $a->z_index,
        ];
    }
}
