<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\ConversionJobResource;
use App\Models\ConversionJob;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Poll the status of a queued operation. Only the user who started it can see it. */
class JobController extends Controller
{
    public function show(Request $request, string $jobId): JsonResponse
    {
        $job = ConversionJob::query()->where('user_id', $request->user()->id)->findOrFail($jobId);

        return ApiResponse::success(new ConversionJobResource($job));
    }

    /** Download a tool export (e.g. protected PDF, page images ZIP). */
    public function download(Request $request, string $jobId, \App\Services\Storage\DocumentStorage $storage): \Symfony\Component\HttpFoundation\Response
    {
        $job = ConversionJob::query()->where('user_id', $request->user()->id)->findOrFail($jobId);
        $export = $job->output['export'] ?? null;
        abort_if($export === null || now()->greaterThan($export['expires_at']), 404);

        $disk = $storage->disk($export['disk']);
        abort_unless($disk->exists($export['path']), 404);

        return response()->streamDownload(function () use ($disk, $export) {
            $stream = $disk->readStream($export['path']);
            fpassthru($stream);
            fclose($stream);
        }, $export['filename'], ['Content-Type' => $export['mime_type'], 'X-Content-Type-Options' => 'nosniff']);
    }
}
