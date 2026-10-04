<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/** One viewing session (for unique viewers and time viewed). */
class DocumentView extends Model
{
    use HasUlids;

    public $timestamps = false;

    protected $fillable = ['document_id', 'user_id', 'share_link_id', 'viewer_key', 'started_at', 'last_seen_at', 'duration_seconds'];

    protected function casts(): array
    {
        return ['started_at' => 'datetime', 'last_seen_at' => 'datetime', 'duration_seconds' => 'integer'];
    }
}
