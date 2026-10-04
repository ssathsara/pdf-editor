<?php

namespace App\Models;

use App\Enums\ShareLinkPermission;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ShareLink extends Model
{
    use HasUlids;

    protected $fillable = [
        'document_id', 'token_hash', 'token_encrypted', 'permission', 'allow_download',
        'password_hash', 'expires_at', 'max_access_count', 'created_by',
    ];

    protected $hidden = ['token_hash', 'token_encrypted', 'password_hash'];

    protected function casts(): array
    {
        return [
            'permission' => ShareLinkPermission::class,
            'allow_download' => 'boolean',
            'token_encrypted' => 'encrypted',
            'expires_at' => 'datetime',
            'revoked_at' => 'datetime',
            'last_accessed_at' => 'datetime',
            'access_count' => 'integer',
            'max_access_count' => 'integer',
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

    public function isRevoked(): bool
    {
        return $this->revoked_at !== null;
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }

    public function isExhausted(): bool
    {
        return $this->max_access_count !== null && $this->access_count >= $this->max_access_count;
    }

    public function isUsable(): bool
    {
        return ! $this->isRevoked() && ! $this->isExpired() && ! $this->isExhausted();
    }

    public function requiresPassword(): bool
    {
        return $this->password_hash !== null;
    }

    public function url(): string
    {
        return url('/s/'.$this->token_encrypted);
    }
}
