<?php

namespace App\Http\Resources;

use App\Models\User;
use App\Services\Billing\EntitlementService;
use App\Services\Features\FeatureFlags;
use App\Services\Tenancy\CurrentOrganization;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Bootstrap payload for the SPA: the user, their workspaces, global
 * permissions, plan entitlements and feature flags.
 *
 * @mixin User
 */
class CurrentUserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        /** @var User $user */
        $user = $this->resource;
        $organization = app(CurrentOrganization::class)->for($user);
        $organizations = $user->organizations()->orderBy('name')->get();

        return [
            'user' => new UserResource($user),
            'current_organization' => (new OrganizationResource($organization))
                ->withRole($user->organizationRole($organization)?->value),
            'organizations' => $organizations->map(fn ($org) => [
                'id' => $org->id,
                'name' => $org->name,
                'type' => $org->type,
                'role' => $org->pivot->role instanceof \BackedEnum ? $org->pivot->role->value : $org->pivot->role,
            ])->values(),
            'roles' => $user->getRoleNames()->values(),
            'permissions' => $user->isSuperAdmin()
                ? ['*']
                : $user->getAllPermissions()->pluck('name')->values(),
            'entitlements' => app(EntitlementService::class)->summary($organization),
            'features' => app(FeatureFlags::class)->forOrganization($organization),
        ];
    }
}
