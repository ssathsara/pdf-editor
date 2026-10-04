<?php

namespace App\Http\Controllers\Api\V1\Organizations;

use App\Actions\Organizations\CreateOrganization;
use App\Http\Controllers\Controller;
use App\Http\Resources\CurrentUserResource;
use App\Http\Resources\OrganizationResource;
use App\Models\Organization;
use App\Services\Activity\ActivityLogger;
use App\Services\Tenancy\CurrentOrganization;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OrganizationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $organizations = $user->organizations()->orderBy('name')->get()
            ->map(fn (Organization $org) => (new OrganizationResource($org))
                ->withRole($org->pivot->role->value)
                ->resolve($request));

        return ApiResponse::success($organizations);
    }

    public function store(Request $request, CreateOrganization $create, CurrentOrganization $current): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'type' => ['sometimes', 'in:personal,business'],
        ]);
        $organization = $create->handle($request->user(), $data['name'], $data['type'] ?? 'business');
        $current->forget();

        return ApiResponse::created((new OrganizationResource($organization))->withRole('owner'), __('app.workspace_created'));
    }

    public function show(Request $request, Organization $organization): JsonResponse
    {
        $this->authorize('view', $organization);

        return ApiResponse::success((new OrganizationResource($organization))
            ->withRole($request->user()->organizationRole($organization)?->value));
    }

    public function update(Request $request, Organization $organization, ActivityLogger $activity): JsonResponse
    {
        $this->authorize('update', $organization);
        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:120'],
            'brand_color' => ['sometimes', 'nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'retention_days' => ['sometimes', 'nullable', 'integer', 'in:30,90,365'],
            'settings' => ['sometimes', 'array'],
            'settings.default_share_download' => ['sometimes', 'boolean'],
            'settings.require_signer_verification' => ['sometimes', 'boolean'],
        ]);
        $organization->fill($data)->save();
        $activity->audit('organization.updated', $request->user(), $organization, ['fields' => array_keys($data)], $organization->getKey());

        return ApiResponse::success((new OrganizationResource($organization))
            ->withRole($request->user()->organizationRole($organization)?->value), __('app.saved'));
    }

    public function switch(Request $request, Organization $organization, CurrentOrganization $current): JsonResponse
    {
        $this->authorize('view', $organization);
        $request->user()->forceFill(['current_organization_id' => $organization->getKey()])->save();
        $current->forget();

        return ApiResponse::success(new CurrentUserResource($request->user()));
    }
}
