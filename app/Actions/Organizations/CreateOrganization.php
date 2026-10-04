<?php

namespace App\Actions\Organizations;

use App\Enums\OrganizationRole;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\Plan;
use App\Models\User;
use App\Services\Activity\ActivityLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CreateOrganization
{
    public function __construct(private readonly ActivityLogger $activity) {}

    public function handle(User $owner, string $name, string $type = 'business', bool $makeCurrent = true): Organization
    {
        return DB::transaction(function () use ($owner, $name, $type, $makeCurrent) {
            $organization = Organization::create([
                'name' => $name,
                'slug' => $this->uniqueSlug($name),
                'type' => $type,
                'owner_id' => $owner->getKey(),
                'plan_id' => Plan::query()->where('code', config('docspace.billing.default_plan'))->value('id'),
                'inbound_email_token' => Str::lower(Str::random(24)),
            ]);

            OrganizationMember::create([
                'organization_id' => $organization->getKey(),
                'user_id' => $owner->getKey(),
                'role' => OrganizationRole::Owner,
                'joined_at' => now(),
            ]);

            if ($makeCurrent) {
                $owner->forceFill(['current_organization_id' => $organization->getKey()])->save();
            }

            $this->activity->audit('organization.created', $owner, $organization, ['type' => $type], $organization->getKey());

            return $organization;
        });
    }

    private function uniqueSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'workspace';
        do {
            $slug = Str::limit($base, 50, '').'-'.Str::lower(Str::random(6));
        } while (Organization::withTrashed()->where('slug', $slug)->exists());

        return $slug;
    }
}
