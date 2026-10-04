<?php

namespace App\Services\Features;

use App\Models\FeatureFlag;
use App\Models\Organization;
use Illuminate\Support\Facades\Cache;

/**
 * Operational kill-switches (ai_enabled, ocr_enabled, …) editable by super
 * admins at runtime. Rules can narrow a flag to plans or organizations.
 */
class FeatureFlags
{
    private const CACHE_KEY = 'feature_flags:all';

    public function enabled(string $key, ?Organization $organization = null): bool
    {
        $flag = $this->all()[$key] ?? null;
        if ($flag === null || ! $flag['enabled']) {
            return false;
        }

        $rules = $flag['rules'] ?? [];
        if ($organization !== null) {
            if (! empty($rules['organizations']) && ! in_array($organization->getKey(), $rules['organizations'], true)) {
                return false;
            }
            if (! empty($rules['plans'])) {
                $plan = app(\App\Services\Billing\EntitlementService::class)->plan($organization)->code;
                if (! in_array($plan, $rules['plans'], true)) {
                    return false;
                }
            }
        }

        return true;
    }

    /** @return array<string, array{enabled: bool, rules: ?array}> */
    public function all(): array
    {
        return Cache::remember(self::CACHE_KEY, 60, fn () => FeatureFlag::query()
            ->get()
            ->mapWithKeys(fn (FeatureFlag $f) => [$f->key => ['enabled' => $f->enabled, 'rules' => $f->rules]])
            ->all());
    }

    /** @return array<string, bool> */
    public function forOrganization(?Organization $organization): array
    {
        return collect($this->all())->keys()->mapWithKeys(fn ($key) => [$key => $this->enabled($key, $organization)])->all();
    }

    public function flush(): void
    {
        Cache::forget(self::CACHE_KEY);
    }
}
