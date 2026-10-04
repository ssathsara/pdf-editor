<?php

namespace App\Services\Tenancy;

use App\Exceptions\DomainException;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\User;

/**
 * Resolves the active workspace for a user. Falls back to the user's first
 * membership if current_organization_id is stale. Memoised per user so a
 * long-lived container (tests, Octane, queue workers) never leaks one
 * user's workspace to another.
 */
class CurrentOrganization
{
    /** @var array<string, Organization> */
    private array $resolved = [];

    public function for(User $user): Organization
    {
        $cached = $this->resolved[$user->getKey()] ?? null;
        if ($cached !== null && $cached->getKey() === $user->current_organization_id) {
            return $cached;
        }

        $organization = null;
        if ($user->current_organization_id && $user->belongsToOrganization($user->current_organization_id)) {
            $organization = Organization::find($user->current_organization_id);
        }

        if ($organization === null) {
            $membership = OrganizationMember::query()->where('user_id', $user->getKey())->orderBy('created_at')->first();
            $organization = $membership?->organization;
            if ($organization === null) {
                throw new DomainException(__('errors.no_workspace'), 409);
            }
            $user->forceFill(['current_organization_id' => $organization->getKey()])->saveQuietly();
        }

        return $this->resolved[$user->getKey()] = $organization;
    }

    public function forget(): void
    {
        $this->resolved = [];
    }
}
