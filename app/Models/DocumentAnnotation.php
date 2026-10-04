<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A live editor object in PDF-point coordinates (see docs/PDF_EDITOR.md). */
class DocumentAnnotation extends Model
{
    use HasUuids;

    protected $fillable = [
        'id', 'document_id', 'base_version_id', 'page_number', 'type', 'geometry',
        'properties', 'z_index', 'asset_id', 'created_by', 'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'geometry' => 'array',
            'properties' => 'array',
            'page_number' => 'integer',
            'z_index' => 'integer',
        ];
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(DocumentAsset::class);
    }
}
