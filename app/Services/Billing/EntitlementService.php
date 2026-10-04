<?php

namespace App\Services\Billing;

use App\Exceptions\DomainException;
use App\Exceptions\QuotaExceededException;
use App\Models\Organization;
use App\Models\Plan;
use App\Models\UsageRecord;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * The only place that knows what a plan allows. Controllers/actions call
 * ensure()/ensureFeature(); nothing else reads plan entitlements.
 */
class EntitlementService
{
    public function plan(Organization $organization): Plan
    {
        return Cache::remember("org:{$organization->getKey()}:plan", 300, function () use ($organization) {
            $plan = $organization->activeSubscription?->plan ?? $organization->plan;

            return $plan ?? Plan::query()->where('code', config('docspace.billing.default_plan'))->firstOrFail();
        });
    }

    public function hasFeature(Organization $organization, Feature $feature): bool
    {
        return (bool) ($this->plan($organization)->entitlements['features'][$feature->value] ?? false);
    }

    public function ensureFeature(Organization $organization, Feature $feature): void
    {
        if (! $this->hasFeature($organization, $feature)) {
            throw new DomainException(
                __('errors.feature_not_in_plan', ['feature' => str_replace('_', ' ', $feature->value)]),
                402,
                ['feature' => $feature->value],
            );
        }
    }

    /** null = unlimited */
    public function limit(Organization $organization, Limit $limit): ?int
    {
        $limits = $this->plan($organization)->entitlements['limits'] ?? [];

        return array_key_exists($limit->entitlementKey(), $limits) ? $limits[$limit->entitlementKey()] : null;
    }

    public function used(Organization $organization, Limit $limit): int
    {
        if ($limit === Limit::Storage) {
            return (int) $organization->fresh()->storage_used_bytes;
        }

        return (int) UsageRecord::query()
            ->where('organization_id', $organization->getKey())
            ->where('metric', $limit->value)
            ->where('period', $this->period())
            ->value('quantity');
    }

    public function ensure(Organization $organization, Limit $limit, int $adding = 1): void
    {
        $allowed = $this->limit($organization, $limit);
        if ($allowed === null) {
            return;
        }
        $used = $this->used($organization, $limit);
        if ($used + $adding > $allowed) {
            throw new QuotaExceededException($limit->value, $used, $allowed);
        }
    }

    /** Record consumption of a monthly metric (storage is tracked on the organization). */
    public function record(Organization $organization, Limit $limit, int $quantity = 1): void
    {
        if ($limit === Limit::Storage) {
            $this->adjustStorage($organization, $quantity);

            return;
        }

        $attributes = ['organization_id' => $organization->getKey(), 'metric' => $limit->value, 'period' => $this->period()];
        try {
            UsageRecord::query()->firstOrCreate($attributes, ['quantity' => 0]);
        } catch (QueryException) {
            // Concurrent creation; the row exists now.
        }
        UsageRecord::query()->where($attributes)->increment('quantity', $quantity);
    }

    public function adjustStorage(Organization $organization, int $deltaBytes): void
    {
        if ($deltaBytes >= 0) {
            Organization::query()->whereKey($organization->getKey())->increment('storage_used_bytes', $deltaBytes);
        } else {
            Organization::query()->whereKey($organization->getKey())
                ->update(['storage_used_bytes' => DB::raw('CASE WHEN storage_used_bytes > '.abs($deltaBytes).' THEN storage_used_bytes - '.abs($deltaBytes).' ELSE 0 END')]);
        }
    }

    /** Usage summary for dashboards and settings. */
    public function summary(Organization $organization): array
    {
        $plan = $this->plan($organization);
        $limits = [];
        foreach (Limit::cases() as $limit) {
            $limits[$limit->value] = [
                'used' => $this->used($organization, $limit),
                'limit' => $this->limit($organization, $limit),
                'period' => $limit->isMonthly() ? $this->period() : null,
            ];
        }

        return [
            'plan' => ['code' => $plan->code, 'name' => $plan->name],
            'limits' => $limits,
            'features' => $plan->entitlements['features'] ?? [],
        ];
    }

    public function forgetPlan(Organization $organization): void
    {
        Cache::forget("org:{$organization->getKey()}:plan");
    }

    private function period(): string
    {
        return now()->format('Y-m');
    }
}
