<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A user's saved signature or initials (drawn, typed or uploaded) stored as a PNG. */
class Signature extends Model
{
    use HasUlids;

    protected $fillable = ['user_id', 'kind', 'method', 'disk', 'storage_path', 'typed_text', 'font', 'is_default'];

    protected $hidden = ['disk', 'storage_path'];

    protected function casts(): array
    {
        return ['is_default' => 'boolean'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
