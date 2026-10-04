<?php

namespace Tests;

use App\Actions\Organizations\CreateOrganization;
use App\Models\Organization;
use App\Models\User;
use Database\Seeders\FeatureFlagsSeeder;
use Database\Seeders\PlansSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Storage;

abstract class TestCase extends BaseTestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([RolesAndPermissionsSeeder::class, PlansSeeder::class, FeatureFlagsSeeder::class]);
        Storage::fake('documents');
        $this->withHeader('Accept', 'application/json');
    }

    /** A verified user with the "user" role and their own workspace. */
    protected function createUser(array $attributes = [], string $plan = 'free'): User
    {
        $user = User::factory()->create($attributes);
        $user->assignRole('user');
        $organization = app(CreateOrganization::class)->handle($user, $user->name."'s workspace", 'personal');
        if ($plan !== 'free') {
            $organization->update(['plan_id' => \App\Models\Plan::where('code', $plan)->value('id')]);
        }

        return $user->fresh();
    }

    protected function organizationOf(User $user): Organization
    {
        return Organization::findOrFail($user->current_organization_id);
    }
}
