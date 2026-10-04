<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DocumentAsset extends Model
{
    use HasUlids;

    protected $fillable = [
        'organization_id', 'document_id', 'owner_id', 'type', 'disk', 'storage_path',
        'mime_type', 'size_bytes', 'width', 'height',
    ];

    protected $hidden = ['disk', 'storage_path'];

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }
}
