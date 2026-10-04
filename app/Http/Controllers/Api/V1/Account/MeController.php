<?php

namespace App\Http\Controllers\Api\V1\Account;

use App\Http\Controllers\Controller;
use App\Http\Resources\CurrentUserResource;
use App\Http\Resources\UserResource;
use App\Models\LoginEvent;
use App\Services\Activity\ActivityLogger;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class MeController extends Controller
{
    public function __construct(private readonly ActivityLogger $activity) {}

    public function show(Request $request): JsonResponse
    {
        return ApiResponse::success(new CurrentUserResource($request->user()));
    }

    public function updateProfile(Request $request): JsonResponse
    {
        $user = $request->user();
        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:120'],
            'email' => ['sometimes', 'required', 'email:rfc', 'max:190', Rule::unique('users', 'email')->ignore($user->getKey())],
            'timezone' => ['sometimes', 'timezone:all'],
        ]);

        if (isset($data['email']) && strtolower($data['email']) !== $user->email) {
            $data['email'] = strtolower($data['email']);
            $user->forceFill(['email_verified_at' => null]);
        }
        $user->fill($data)->save();

        if ($user->wasChanged('email')) {
            $user->sendEmailVerificationNotification();
        }
        $this->activity->audit('account.profile_updated', $user, context: ['fields' => array_keys($data)]);

        return ApiResponse::success(new UserResource($user), __('app.saved'));
    }

    public function updatePreferences(Request $request): JsonResponse
    {
        $data = $request->validate([
            'locale' => ['sometimes', Rule::in(config('app.supported_locales'))],
            'theme' => ['sometimes', Rule::in(['light', 'dark', 'system'])],
        ]);
        $request->user()->fill($data)->save();

        return ApiResponse::success(new UserResource($request->user()), __('app.saved'));
    }

    public function updatePassword(Request $request): JsonResponse
    {
        $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'confirmed', Password::defaults()],
        ]);

        $user = $request->user();
        $user->forceFill(['password' => $request->string('password')->toString()])->save();

        // Sign out every other browser session (all of them for token-based calls).
        $currentSession = $request->hasSession() ? $request->session()->getId() : null;
        if ($currentSession !== null) {
            Auth::guard('web')->logoutOtherDevices($request->string('password')->toString());
        }
        DB::table('sessions')->where('user_id', $user->getKey())
            ->when($currentSession, fn ($q) => $q->where('id', '!=', $currentSession))->delete();

        $this->activity->audit('account.password_changed', $user);

        return ApiResponse::success(message: __('passwords.changed'));
    }

    public function onboarding(Request $request): JsonResponse
    {
        $data = $request->validate([
            'step' => ['required_without_all:complete,skip', Rule::in(['account_type', 'upload', 'editor', 'ai', 'signature', 'invite'])],
            'complete' => ['sometimes', 'boolean'],
            'skip' => ['sometimes', 'boolean'],
        ]);
        $user = $request->user();
        $onboarding = $user->onboarding ?? [];
        if (isset($data['step'])) {
            $onboarding['steps'][$data['step']] = now()->toIso8601String();
        }
        $user->onboarding = $onboarding;
        if (($data['complete'] ?? false) || ($data['skip'] ?? false)) {
            $user->onboarding_completed_at = now();
        }
        $user->save();

        return ApiResponse::success(new UserResource($user));
    }

    public function sessions(Request $request): JsonResponse
    {
        $current = $request->hasSession() ? $request->session()->getId() : null;
        $sessions = DB::table('sessions')
            ->where('user_id', $request->user()->getKey())
            ->orderByDesc('last_activity')
            ->limit(50)
            ->get(['id', 'ip_address', 'user_agent', 'last_activity'])
            ->map(fn ($s) => [
                'id' => hash('sha256', $s->id), // never expose raw session ids
                'ip_address' => $s->ip_address,
                'user_agent' => $s->user_agent,
                'last_active_at' => date(DATE_ATOM, $s->last_activity),
                'is_current' => $s->id === $current,
            ]);

        return ApiResponse::success($sessions);
    }

    public function destroySession(Request $request, string $sessionHash): JsonResponse
    {
        $current = $request->hasSession() ? $request->session()->getId() : null;
        $session = DB::table('sessions')->where('user_id', $request->user()->getKey())->get(['id'])
            ->first(fn ($s) => hash_equals(hash('sha256', $s->id), $sessionHash));

        abort_if($session === null, 404);
        if ($session->id === $current) {
            throw ValidationException::withMessages(['session' => __('auth.cannot_revoke_current_session')]);
        }
        DB::table('sessions')->where('id', $session->id)->delete();

        return ApiResponse::success(message: __('auth.session_revoked'));
    }

    public function loginHistory(Request $request): JsonResponse
    {
        $events = LoginEvent::query()
            ->where('user_id', $request->user()->getKey())
            ->latest('created_at')
            ->limit(100)
            ->get(['id', 'event', 'ip_address', 'user_agent', 'created_at']);

        return ApiResponse::success($events);
    }

    public function confirmPassword(Request $request): JsonResponse
    {
        $request->validate(['password' => ['required', 'string']]);
        if (! Hash::check($request->string('password'), $request->user()->password)) {
            throw ValidationException::withMessages(['password' => __('auth.password')]);
        }
        if ($request->hasSession()) {
            $request->session()->put('auth.password_confirmed_at', time());
        }

        return ApiResponse::success();
    }
}
