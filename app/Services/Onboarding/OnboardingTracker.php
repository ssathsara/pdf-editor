<?php

namespace App\Services\Onboarding;

use App\Models\User;

/** Marks onboarding steps as users actually reach them (e.g. first upload). */
class OnboardingTracker
{
    public function mark(?User $user, string $step): void
    {
        if ($user === null || $user->onboarding_completed_at !== null) {
            return;
        }
        $onboarding = $user->onboarding ?? [];
        if (isset($onboarding['steps'][$step])) {
            return;
        }
        $onboarding['steps'][$step] = now()->toIso8601String();
        $user->forceFill(['onboarding' => $onboarding])->saveQuietly();
    }
}
