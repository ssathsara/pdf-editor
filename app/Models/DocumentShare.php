<?php

namespace App\Models;

use App\Enums\ShareRole;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DocumentShare extends Model
{
    use HasUlids;

    protected $fillable = [
        'document_id', 'shared_with_user_id', 'shared_with_team_id', 'invited_email',
        'role', 'can_download', 'shared_by', 'expires_at',
    ];

    protected function casts(): array
    {
        return [
            'role' => ShareRole::class,
            'can_download' => 'boolean',
            'expires_at' => 'datetime',
        ];
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'shared_with_user_id');
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class, 'shared_with_team_id');
    }

    public function sharer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'shared_by');
    }

    public function scopeActive(Builder $query): void
    {
        $query->where(fn (Builder $q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()));
    }
}
