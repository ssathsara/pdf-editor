<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

class UsageRecord extends Model
{
    use HasUlids;

    protected $fillable = ['organization_id', 'metric', 'period', 'quantity'];

    protected function casts(): array
    {
        return ['quantity' => 'integer'];
    }
}
