<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\DocumentVersion */
class DocumentVersionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'number' => $this->version_number,
            'source' => $this->source->value,
            'change_summary' => $this->change_summary,
            'size_bytes' => $this->size_bytes,
            'page_count' => $this->page_count,
            'mime_type' => $this->mime_type,
            'created_by' => $this->whenLoaded('creator', fn () => $this->creator ? ['id' => $this->creator->id, 'name' => $this->creator->name] : null),
            'is_current' => $this->document?->current_version_id === $this->id,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
