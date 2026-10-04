<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Organization */
class OrganizationResource extends JsonResource
{
    private ?string $role = null;

    public function withRole(?string $role): static
    {
        $this->role = $role;

        return $this;
    }

    public function toArray(Request $request): array
    {
        $governs = in_array($this->role, ['owner', 'admin'], true);

        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'type' => $this->type,
            'brand_color' => $this->brand_color,
            'logo_url' => $this->logo_path ? url('/api/v1/organizations/'.$this->id.'/logo') : null,
            'role' => $this->role,
            'storage_used_bytes' => $this->storage_used_bytes,
            $this->mergeWhen($governs, fn () => [
                'retention_days' => $this->retention_days,
                'inbound_email' => $this->inboundEmailAddress(),
                'settings' => $this->settings ?? (object) [],
            ]),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
