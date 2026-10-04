<?php

namespace Database\Seeders;

use App\Models\Plan;
use App\Services\Billing\Feature;
use Illuminate\Database\Seeder;

class PlansSeeder extends Seeder
{
    private const MB = 1024 * 1024;

    private const GB = 1024 * 1024 * 1024;

    public function run(): void
    {
        $all = array_map(fn (Feature $f) => $f->value, Feature::cases());
        $features = fn (array $on) => array_merge(array_fill_keys($all, false), array_fill_keys($on, true));

        $pro = ['advanced_editing', 'ai_assistant', 'ocr', 'esignatures', 'templates', 'version_history'];
        $business = [...$pro, 'team_workspaces', 'workflows', 'audit_logs', 'advanced_analytics', 'api_access'];
        $enterprise = [...$business, 'sso', 'white_label'];

        $plans = [
            ['code' => 'free', 'name' => 'Free', 'price_monthly_cents' => 0, 'price_yearly_cents' => 0, 'sort_order' => 1,
                'entitlements' => [
                    'limits' => [
                        'documents_per_month' => 5, 'storage_bytes' => 100 * self::MB, 'ai_requests_per_month' => 20,
                        'ocr_pages_per_month' => 0, 'signature_requests_per_month' => 3, 'api_requests_per_month' => 0,
                        'emails_per_month' => 20,
                    ],
                    // Basic signing is part of Free (limited by signature_requests_per_month).
                    'features' => $features(['esignatures', 'ai_assistant']),
                ]],
            ['code' => 'pro', 'name' => 'Pro', 'price_monthly_cents' => 1200, 'price_yearly_cents' => 12000, 'sort_order' => 2,
                'entitlements' => [
                    'limits' => [
                        'documents_per_month' => null, 'storage_bytes' => 10 * self::GB, 'ai_requests_per_month' => 1000,
                        'ocr_pages_per_month' => 500, 'signature_requests_per_month' => 100, 'api_requests_per_month' => 0,
                        'emails_per_month' => 1000,
                    ],
                    'features' => $features($pro),
                ]],
            ['code' => 'business', 'name' => 'Business', 'price_monthly_cents' => 3000, 'price_yearly_cents' => 30000, 'sort_order' => 3,
                'entitlements' => [
                    'limits' => [
                        'documents_per_month' => null, 'storage_bytes' => 100 * self::GB, 'ai_requests_per_month' => 5000,
                        'ocr_pages_per_month' => 5000, 'signature_requests_per_month' => 1000, 'api_requests_per_month' => 100000,
                        'emails_per_month' => 10000,
                    ],
                    'features' => $features($business),
                ]],
            ['code' => 'enterprise', 'name' => 'Enterprise', 'price_monthly_cents' => 0, 'price_yearly_cents' => 0, 'sort_order' => 4,
                'entitlements' => [
                    'limits' => [
                        'documents_per_month' => null, 'storage_bytes' => null, 'ai_requests_per_month' => null,
                        'ocr_pages_per_month' => null, 'signature_requests_per_month' => null, 'api_requests_per_month' => null,
                        'emails_per_month' => null,
                    ],
                    'features' => $features($enterprise),
                ]],
        ];

        foreach ($plans as $plan) {
            Plan::query()->updateOrCreate(['code' => $plan['code']], $plan + ['currency' => 'USD', 'is_active' => true]);
        }
    }
}
