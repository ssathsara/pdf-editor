<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class CommentReply extends Model
{
    use HasUlids, SoftDeletes;

    protected $fillable = ['comment_id', 'user_id', 'body'];

    public function comment(): BelongsTo
    {
        return $this->belongsTo(DocumentComment::class, 'comment_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
