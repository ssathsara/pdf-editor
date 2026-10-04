<?php

namespace Tests\Feature\Account;

use App\Models\Organization;
use Tests\TestCase;

class AccountTest extends TestCase
{
    public function test_me_returns_bootstrap_payload(): void
    {
        $user = $this->createUser();

        $this->actingAs($user)->getJson('/api/v1/me')
            ->assertOk()
            ->assertJsonStructure(['data' => [
                'user' => ['id', 'name', 'email', 'locale', 'onboarding_completed'],
                'current_organization' => ['id', 'name', 'role'],
                'organizations', 'roles', 'permissions',
                'entitlements' => ['plan', 'limits' => ['storage' => ['used', 'limit']], 'features'],
                'features',
            ]])
            ->assertJsonMissingPath('data.user.password')
            ->assertJsonPath('data.roles.0', 'user');
    }

    public function test_profile_and_preferences_update(): void
    {
        $user = $this->createUser();

        $this->actingAs($user)->putJson('/api/v1/me/profile', ['name' => 'New Name', 'timezone' => 'Asia/Colombo'])
            ->assertOk()->assertJsonPath('data.name', 'New Name');

        $this->actingAs($user)->putJson('/api/v1/me/preferences', ['locale' => 'si', 'theme' => 'dark'])
            ->assertOk()->assertJsonPath('data.locale', 'si');

        $this->actingAs($user)->putJson('/api/v1/me/preferences', ['locale' => 'xx'])->assertStatus(422);
    }

    public function test_password_change_requires_current_password(): void
    {
        $user = $this->createUser(['password' => 'secret123']);

        $this->actingAs($user)->putJson('/api/v1/me/password', [
            'current_password' => 'wrong', 'password' => 'newpass123', 'password_confirmation' => 'newpass123',
        ])->assertStatus(422)->assertJsonValidationErrors('current_password');

        $this->actingAs($user)->putJson('/api/v1/me/password', [
            'current_password' => 'secret123', 'password' => 'newpass123', 'password_confirmation' => 'newpass123',
        ])->assertOk();

        $this->assertDatabaseHas('audit_logs', ['user_id' => $user->id, 'event' => 'account.password_changed']);
    }

    public function test_onboarding_steps_and_skip(): void
    {
        $user = $this->createUser();

        $this->actingAs($user)->postJson('/api/v1/me/onboarding', ['step' => 'upload'])
            ->assertOk()->assertJsonPath('data.onboarding_completed', false);
        $this->actingAs($user)->postJson('/api/v1/me/onboarding', ['skip' => true])
            ->assertOk()->assertJsonPath('data.onboarding_completed', true);
    }

    public function test_user_can_create_and_switch_workspaces(): void
    {
        $user = $this->createUser();

        $created = $this->actingAs($user)->postJson('/api/v1/organizations', ['name' => 'Acme Inc'])
            ->assertCreated()->json('data');

        $this->actingAs($user)->getJson('/api/v1/organizations')->assertOk()->assertJsonCount(2, 'data');

        $personal = Organization::where('name', 'like', "%workspace")->where('owner_id', $user->id)->firstOrFail();
        $this->actingAs($user)->postJson("/api/v1/organizations/{$personal->id}/switch")
            ->assertOk()->assertJsonPath('data.current_organization.id', $personal->id);

        $this->assertNotSame($created['id'], $user->fresh()->current_organization_id);
    }

    public function test_user_cannot_view_or_switch_to_foreign_workspace(): void
    {
        $user = $this->createUser();
        $other = $this->createUser();
        $foreign = $this->organizationOf($other);

        $this->actingAs($user)->getJson("/api/v1/organizations/{$foreign->id}")->assertForbidden();
        $this->actingAs($user)->postJson("/api/v1/organizations/{$foreign->id}/switch")->assertForbidden();
        $this->actingAs($user)->putJson("/api/v1/organizations/{$foreign->id}", ['name' => 'pwned'])->assertForbidden();
    }

    public function test_login_history_is_scoped_to_user(): void
    {
        $user = $this->createUser(['password' => 'secret123']);
        $other = $this->createUser(['password' => 'secret123']);
        $this->postJson('/api/v1/auth/login', ['email' => $other->email, 'password' => 'secret123']);
        $this->postJson('/api/v1/auth/logout');

        $this->actingAs($user)->getJson('/api/v1/me/login-history')->assertOk()->assertJsonCount(0, 'data');
    }
}
