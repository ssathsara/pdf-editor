<?php

namespace Tests\Feature\Auth;

use App\Models\LoginEvent;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    public function test_registration_creates_user_workspace_and_role(): void
    {
        Notification::fake();

        $response = $this->postJson('/api/v1/auth/register', [
            'name' => 'Ada Lovelace',
            'email' => 'Ada@Example.com',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
            'account_type' => 'business',
            'organization_name' => 'Analytical Engines Ltd',
        ]);

        $response->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.user.email', 'ada@example.com')
            ->assertJsonPath('data.current_organization.name', 'Analytical Engines Ltd')
            ->assertJsonPath('data.current_organization.role', 'owner')
            ->assertJsonPath('data.entitlements.plan.code', 'free');

        $user = User::where('email', 'ada@example.com')->firstOrFail();
        $this->assertTrue($user->hasRole('user'));
        $this->assertAuthenticatedAs($user, 'web');
        Notification::assertSentTo($user, VerifyEmail::class);
    }

    public function test_registration_validates_input_with_standard_envelope(): void
    {
        $this->postJson('/api/v1/auth/register', ['email' => 'not-an-email'])
            ->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonStructure(['success', 'message', 'errors' => ['name', 'email', 'password']]);
    }

    public function test_user_can_login_and_logout_and_history_is_recorded(): void
    {
        $user = $this->createUser(['email' => 'lin@example.com', 'password' => 'secret123']);

        $this->postJson('/api/v1/auth/login', ['email' => 'LIN@example.com', 'password' => 'secret123'])
            ->assertOk()
            ->assertJsonPath('data.user.id', $user->id);
        $this->assertAuthenticatedAs($user, 'web');

        $this->postJson('/api/v1/auth/logout')->assertOk();
        $this->assertGuest('web');

        $this->assertSame(['login', 'logout'], LoginEvent::where('user_id', $user->id)->orderBy('created_at')->pluck('event')->all());
    }

    public function test_login_fails_with_wrong_password_and_is_logged(): void
    {
        $this->createUser(['email' => 'lin@example.com', 'password' => 'secret123']);

        $this->postJson('/api/v1/auth/login', ['email' => 'lin@example.com', 'password' => 'nope'])
            ->assertStatus(422)
            ->assertJsonPath('errors.email.0', __('auth.failed'));

        $this->assertDatabaseHas('login_events', ['event' => 'failed', 'email' => 'lin@example.com']);
    }

    public function test_suspended_user_cannot_login_or_use_existing_session(): void
    {
        $user = $this->createUser(['password' => 'secret123']);
        $user->update(['status' => User::STATUS_SUSPENDED]);

        $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'secret123'])
            ->assertStatus(422);

        $this->actingAs($user)->getJson('/api/v1/me')->assertForbidden();
    }

    public function test_login_is_rate_limited(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/auth/login', ['email' => 'x@example.com', 'password' => 'wrong']);
        }
        $this->postJson('/api/v1/auth/login', ['email' => 'x@example.com', 'password' => 'wrong'])
            ->assertStatus(429)
            ->assertJsonPath('success', false);
    }

    public function test_forgot_password_does_not_reveal_accounts_and_reset_works(): void
    {
        Notification::fake();
        $user = $this->createUser();

        $this->postJson('/api/v1/auth/forgot-password', ['email' => 'nobody@example.com'])->assertOk();
        $this->postJson('/api/v1/auth/forgot-password', ['email' => $user->email])->assertOk();

        $token = null;
        Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $n) use (&$token, $user) {
            $token = $n->token;

            return str_contains($n->toMail($user)->actionUrl, '/app/reset-password?token=');
        });

        $this->postJson('/api/v1/auth/reset-password', [
            'token' => $token, 'email' => $user->email,
            'password' => 'brandnew1', 'password_confirmation' => 'brandnew1',
        ])->assertOk();

        $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'brandnew1'])->assertOk();
    }

    public function test_reset_with_invalid_token_fails(): void
    {
        $user = $this->createUser();
        Password::createToken($user);

        $this->postJson('/api/v1/auth/reset-password', [
            'token' => 'bogus', 'email' => $user->email,
            'password' => 'brandnew1', 'password_confirmation' => 'brandnew1',
        ])->assertStatus(422);
    }

    public function test_email_verification_via_signed_link(): void
    {
        $user = $this->createUser(['email_verified_at' => null]);
        $url = URL::temporarySignedRoute('verification.verify', now()->addHour(), [
            'id' => $user->id, 'hash' => sha1($user->email),
        ]);

        $this->get($url)->assertRedirect('/app/dashboard?verified=1');
        $this->assertNotNull($user->fresh()->email_verified_at);
    }

    public function test_verification_link_with_bad_signature_is_rejected(): void
    {
        $user = $this->createUser(['email_verified_at' => null]);

        $this->getJson("/api/v1/auth/verify-email/{$user->id}/".sha1($user->email).'?signature=forged')
            ->assertForbidden();
        $this->assertNull($user->fresh()->email_verified_at);
    }

    public function test_guest_gets_401_envelope(): void
    {
        $this->getJson('/api/v1/me')
            ->assertUnauthorized()
            ->assertExactJson(['success' => false, 'message' => __('auth.unauthenticated'), 'errors' => []]);
    }
}
