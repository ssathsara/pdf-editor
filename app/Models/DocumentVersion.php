<?php

namespace App\Models;

use App\Enums\VersionSource;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * An immutable file revision. Rows are never updated after creation except
 * for page_count, which is filled in by ProcessDocument.
 */
class DocumentVersion extends Model
{
    use HasUlids;

    protected $fillable = [
        'document_id', 'version_number', 'disk', 'storage_path', 'mime_type', 'size_bytes',
        'checksum_sha256', 'page_count', 'source', 'change_summary', 'created_by',
    ];

    protected $hidden = ['disk', 'storage_path'];

    protected function casts(): array
    {
        return [
            'source' => VersionSource::class,
            'size_bytes' => 'integer',
            'page_count' => 'integer',
            'version_number' => 'integer',
        ];
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function pages(): HasMany
    {
        return $this->hasMany(DocumentPage::class)->orderBy('page_number');
    }
}
