<?php

namespace App\Policies;

use App\Models\Organization;
use App\Models\User;

class OrganizationPolicy
{
    public function view(User $user, Organization $organization): bool
    {
        return $user->belongsToOrganization($organization);
    }

    public function update(User $user, Organization $organization): bool
    {
        return (bool) $user->organizationRole($organization)?->canManageMembers();
    }

    public function manageMembers(User $user, Organization $organization): bool
    {
        return (bool) $user->organizationRole($organization)?->canManageMembers();
    }

    public function manageTeams(User $user, Organization $organization): bool
    {
        return (bool) $user->organizationRole($organization)?->canManageTeams();
    }

    public function manageBilling(User $user, Organization $organization): bool
    {
        return $user->organizationRole($organization)?->value === 'owner'
            || ($user->organizationRole($organization)?->canManageMembers() && $user->can('billing.manage'));
    }
}
