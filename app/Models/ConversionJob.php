<?php

namespace App\Models;

use App\Enums\JobStatus;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Tracks an asynchronous PDF tool / conversion operation. */
class ConversionJob extends Model
{
    use HasUlids;

    protected $fillable = [
        'organization_id', 'user_id', 'operation', 'input', 'output', 'status', 'progress',
        'error', 'started_at', 'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'input' => 'array',
            'output' => 'array',
            'status' => JobStatus::class,
            'progress' => 'integer',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function markRunning(): void
    {
        $this->forceFill(['status' => JobStatus::Running, 'started_at' => now(), 'progress' => 5])->save();
    }

    public function markCompleted(array $output): void
    {
        $this->forceFill([
            'status' => JobStatus::Completed, 'output' => $output, 'progress' => 100, 'completed_at' => now(),
        ])->save();
    }

    public function markFailed(string $error): void
    {
        $this->forceFill([
            'status' => JobStatus::Failed, 'error' => mb_substr($error, 0, 500), 'completed_at' => now(),
        ])->save();
    }
}
