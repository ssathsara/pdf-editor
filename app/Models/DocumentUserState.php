<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Per-user document state: favorites and "recent". Composite key (document_id, user_id). */
class DocumentUserState extends Model
{
    protected $primaryKey = null;

    public $incrementing = false;

    protected $fillable = ['document_id', 'user_id', 'is_favorite', 'last_opened_at'];

    protected function casts(): array
    {
        return ['is_favorite' => 'boolean', 'last_opened_at' => 'datetime'];
    }
}
