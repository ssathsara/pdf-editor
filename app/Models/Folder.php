<?php

namespace App\Models;

use App\Enums\ShareRole;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Folder extends Model
{
    use HasUlids, SoftDeletes;

    protected $fillable = ['organization_id', 'owner_id', 'parent_id', 'team_id', 'team_role', 'name', 'color'];

    protected function casts(): array
    {
        return ['team_role' => ShareRole::class];
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(Document::class);
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /** @return list<self> root-first ancestry, including this folder */
    public function breadcrumbs(): array
    {
        $trail = [];
        $node = $this;
        $guard = 0;
        while ($node && $guard++ < 64) {
            array_unshift($trail, $node);
            $node = $node->parent_id ? self::find($node->parent_id) : null;
        }

        return $trail;
    }

    /** True if $candidate is this folder or one of its descendants. */
    public function isSelfOrAncestorOf(self $candidate): bool
    {
        foreach ($candidate->breadcrumbs() as $node) {
            if ($node->is($this)) {
                return true;
            }
        }

        return false;
    }
}
