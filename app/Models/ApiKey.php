<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * API keys are Sanctum personal access tokens stored in `api_keys`.
 * Sanctum abilities are the key's scopes (e.g. "documents:read").
 */
class ApiKey extends PersonalAccessToken
{
    use HasUlids;

    protected $table = 'api_keys';

    protected $fillable = ['name', 'token', 'abilities', 'expires_at', 'organization_id', 'prefix'];

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }
}
