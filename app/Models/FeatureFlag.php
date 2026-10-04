<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FeatureFlag extends Model
{
    protected $primaryKey = 'key';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['key', 'enabled', 'description', 'rules'];

    protected function casts(): array
    {
        return ['enabled' => 'boolean', 'rules' => 'array'];
    }
}
