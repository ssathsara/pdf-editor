<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

class ChunkedUpload extends Model
{
    use HasUlids;

    protected $fillable = [
        'user_id', 'organization_id', 'folder_id', 'filename', 'total_bytes', 'total_chunks',
        'received_chunks', 'status', 'expires_at',
    ];

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'total_bytes' => 'integer',
            'total_chunks' => 'integer',
            'received_chunks' => 'integer',
        ];
    }

    public function temporaryDirectory(): string
    {
        return 'tmp/uploads/'.$this->getKey();
    }
}
