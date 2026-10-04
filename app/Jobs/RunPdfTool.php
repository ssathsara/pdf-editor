<?php

namespace App\Jobs;

use App\Exceptions\DomainException;
use App\Models\ConversionJob;
use App\Models\User;
use App\Services\Tools\ToolRunner;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Runs one PDF tool operation (merge, split, compress, redact, convert …). */
class RunPdfTool implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1; // tools are not idempotent (they create documents/versions)

    public int $timeout = 1200;

    /** @param string|null $lockDocumentId document receiving a new version, if any */
    public function __construct(public string $jobId, public ?string $lockDocumentId = null)
    {
        $this->onQueue('pdf');
    }

    public function middleware(): array
    {
        return $this->lockDocumentId
            ? [(new WithoutOverlapping('doc-write:'.$this->lockDocumentId))->releaseAfter(10)->expireAfter(1500)]
            : [];
    }

    public function handle(ToolRunner $runner): void
    {
        $job = ConversionJob::findOrFail($this->jobId);
        $user = User::findOrFail($job->user_id);
        $job->markRunning();

        try {
            $job->markCompleted($runner->run($job, $user));
        } catch (DomainException $e) {
            $job->markFailed($e->getMessage());
        } finally {
            self::forgetSecrets($job);
        }
    }

    private static function forgetSecrets(?ConversionJob $job): void
    {
        if ($job && (isset($job->input['user_password']) || isset($job->input['owner_password']))) {
            $job->forceFill(['input' => collect($job->input)->except(['user_password', 'owner_password'])->all()])->saveQuietly();
        }
    }

    public function failed(Throwable $e): void
    {
        Log::warning('PDF tool failed', ['job_id' => $this->jobId, 'error' => $e->getMessage()]);
        $job = ConversionJob::find($this->jobId);
        $job?->markFailed(__('errors.processing_failed'));
        self::forgetSecrets($job);
    }
}
