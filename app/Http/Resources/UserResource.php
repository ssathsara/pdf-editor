<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\User */
class UserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $isSelf = $request->user()?->getKey() === $this->id;

        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'avatar_url' => $this->avatar_path ? url('/api/v1/users/'.$this->id.'/avatar') : null,
            $this->mergeWhen($isSelf, fn () => [
                'email_verified' => $this->email_verified_at !== null,
                'locale' => $this->locale,
                'timezone' => $this->timezone,
                'theme' => $this->theme,
                'status' => $this->status,
                'onboarding' => $this->onboarding,
                'onboarding_completed' => $this->onboarding_completed_at !== null,
                'two_factor_enabled' => $this->two_factor_confirmed_at !== null,
                'last_login_at' => $this->last_login_at?->toIso8601String(),
                'created_at' => $this->created_at?->toIso8601String(),
            ]),
        ];
    }
}
