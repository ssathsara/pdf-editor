<?php

namespace App\Models;

use App\Enums\DocumentStatus;
use Database\Factories\DocumentFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Document extends Model
{
    /** @use HasFactory<DocumentFactory> */
    use HasFactory, HasUlids, SoftDeletes;

    protected $fillable = [
        'organization_id', 'owner_id', 'folder_id', 'current_version_id', 'title',
        'original_filename', 'kind', 'mime_type', 'extension', 'size_bytes', 'page_count',
        'status', 'processing_error', 'checksum_sha256', 'needs_ocr', 'archived_at', 'metadata',
    ];

    /**
     * Permissions of the requesting user, pre-computed in bulk by listings
     * (not a database attribute).
     *
     * @var list<\App\Enums\DocumentPermission>|null
     */
    public ?array $viewerPermissions = null;

    protected function casts(): array
    {
        return [
            'status' => DocumentStatus::class,
            'metadata' => 'array',
            'needs_ocr' => 'boolean',
            'archived_at' => 'datetime',
            'size_bytes' => 'integer',
            'page_count' => 'integer',
            'editor_revision' => 'integer',
        ];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function folder(): BelongsTo
    {
        return $this->belongsTo(Folder::class);
    }

    public function currentVersion(): BelongsTo
    {
        return $this->belongsTo(DocumentVersion::class, 'current_version_id');
    }

    public function versions(): HasMany
    {
        return $this->hasMany(DocumentVersion::class)->orderByDesc('version_number');
    }

    public function pages(): HasMany
    {
        return $this->hasMany(DocumentPage::class);
    }

    public function annotations(): HasMany
    {
        return $this->hasMany(DocumentAnnotation::class);
    }

    public function assets(): HasMany
    {
        return $this->hasMany(DocumentAsset::class);
    }

    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class, 'document_tags');
    }

    public function shares(): HasMany
    {
        return $this->hasMany(DocumentShare::class);
    }

    public function shareLinks(): HasMany
    {
        return $this->hasMany(ShareLink::class);
    }

    public function userStates(): HasMany
    {
        return $this->hasMany(DocumentUserState::class);
    }

    public function comments(): HasMany
    {
        return $this->hasMany(DocumentComment::class);
    }

    public function activity(): HasMany
    {
        return $this->hasMany(DocumentActivityLog::class);
    }

    public function isPdf(): bool
    {
        return $this->kind === 'pdf';
    }

    public function isReady(): bool
    {
        return $this->status === DocumentStatus::Ready;
    }

    public function scopeNotArchived(Builder $query): void
    {
        $query->whereNull('archived_at');
    }
}
