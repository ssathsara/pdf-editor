<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\ConversionJob */
class ConversionJobResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'operation' => $this->operation,
            'status' => $this->status->value,
            'progress' => $this->progress,
            'error' => $this->error,
            // Storage paths are stripped; exports are fetched through /jobs/{id}/download.
            'output' => $this->output === null ? null : [
                ...collect($this->output)->except('export')->all(),
                'export' => isset($this->output['export']) ? [
                    'filename' => $this->output['export']['filename'],
                    'size_bytes' => $this->output['export']['size_bytes'],
                    'expires_at' => $this->output['export']['expires_at'],
                    'url' => url("/api/v1/jobs/{$this->id}/download"),
                ] : null,
            ],
            'input' => collect($this->input)->only(['document_id', 'document_ids'])->all(),
            'created_at' => $this->created_at?->toIso8601String(),
            'completed_at' => $this->completed_at?->toIso8601String(),
        ];
    }
}
