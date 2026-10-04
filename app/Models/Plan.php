<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

class Plan extends Model
{
    use HasUlids;

    protected $fillable = [
        'code', 'name', 'price_monthly_cents', 'price_yearly_cents', 'currency',
        'entitlements', 'is_active', 'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'entitlements' => 'array',
            'is_active' => 'boolean',
        ];
    }
}
