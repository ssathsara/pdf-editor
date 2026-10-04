<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DocumentPage extends Model
{
    use HasUlids;

    protected $fillable = [
        'document_id', 'document_version_id', 'page_number', 'width_pt', 'height_pt',
        'rotation', 'text', 'text_source', 'thumbnail_path',
    ];

    protected $hidden = ['thumbnail_path', 'text'];

    protected function casts(): array
    {
        return [
            'page_number' => 'integer',
            'width_pt' => 'float',
            'height_pt' => 'float',
            'rotation' => 'integer',
        ];
    }

    public function version(): BelongsTo
    {
        return $this->belongsTo(DocumentVersion::class, 'document_version_id');
    }
}
