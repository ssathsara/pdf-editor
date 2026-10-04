<?php

namespace App\Http\Resources;

use App\Enums\DocumentPermission;
use App\Models\Document;
use App\Models\DocumentUserState;
use App\Services\Access\DocumentAccessService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Never exposes storage paths. `permissions` tells the SPA which actions to
 * offer — the server still authorizes every action independently.
 *
 * @mixin Document
 */
class DocumentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        /** @var Document $document */
        $document = $this->resource;
        $user = $request->user();
        $attributes = $document->getAttributes();

        $permissions = $document->viewerPermissions
            ?? ($user ? app(DocumentAccessService::class)->permissionsFor($user, $document) : []);

        if (array_key_exists('viewer_is_favorite', $attributes)) {
            $isFavorite = (bool) $attributes['viewer_is_favorite'];
            $lastOpened = $attributes['viewer_last_opened_at'] ?? null;
        } else {
            $state = $user ? DocumentUserState::query()->where('document_id', $document->id)->where('user_id', $user->id)->first() : null;
            $isFavorite = (bool) $state?->is_favorite;
            $lastOpened = $state?->last_opened_at;
        }

        return [
            'id' => $document->id,
            'title' => $document->title,
            'original_filename' => $document->original_filename,
            'kind' => $document->kind,
            'mime_type' => $document->mime_type,
            'extension' => $document->extension,
            'size_bytes' => $document->size_bytes,
            'page_count' => $document->page_count,
            'status' => $document->status->value,
            'processing_error' => $document->processing_error,
            'needs_ocr' => $document->needs_ocr,
            'is_favorite' => $isFavorite,
            'last_opened_at' => $lastOpened ? \Illuminate\Support\Carbon::parse($lastOpened)->toIso8601String() : null,
            'archived_at' => $document->archived_at?->toIso8601String(),
            'deleted_at' => $document->deleted_at?->toIso8601String(),
            'owner' => $this->whenLoaded('owner', fn () => ['id' => $document->owner->id, 'name' => $document->owner->name, 'email' => $document->owner->email]),
            'folder' => $this->whenLoaded('folder', fn () => $document->folder ? ['id' => $document->folder->id, 'name' => $document->folder->name] : null),
            'tags' => $this->whenLoaded('tags', fn () => $document->tags->map(fn ($t) => ['id' => $t->id, 'name' => $t->name, 'color' => $t->color])->values()),
            'current_version' => $this->whenLoaded('currentVersion', fn () => $document->currentVersion ? [
                'id' => $document->currentVersion->id,
                'number' => $document->currentVersion->version_number,
                'source' => $document->currentVersion->source->value,
                'created_at' => $document->currentVersion->created_at?->toIso8601String(),
            ] : null),
            'metadata' => in_array(DocumentPermission::Edit, $permissions, true) ? ($document->metadata ?? (object) []) : null,
            'permissions' => array_map(fn (DocumentPermission $p) => $p->short(), $permissions),
            'created_at' => $document->created_at?->toIso8601String(),
            'updated_at' => $document->updated_at?->toIso8601String(),
        ];
    }
}
