<?php

namespace App\Listeners;

use App\Models\LoginEvent;
use App\Models\User;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;

class RecordLoginActivity
{
    public function login(Login $event): void
    {
        if (! $event->user instanceof User) {
            return;
        }
        $event->user->forceFill(['last_login_at' => now()])->saveQuietly();
        $this->record('login', $event->user->getKey(), $event->user->email);
    }

    public function logout(Logout $event): void
    {
        if ($event->user instanceof User) {
            $this->record('logout', $event->user->getKey(), $event->user->email);
        }
    }

    public function failed(Failed $event): void
    {
        $this->record('failed', $event->user?->getAuthIdentifier(), $event->credentials['email'] ?? null);
    }

    private function record(string $event, ?string $userId, ?string $email): void
    {
        LoginEvent::create([
            'user_id' => $userId,
            'email' => $email ? mb_substr($email, 0, 190) : null,
            'event' => $event,
            'ip_address' => request()->ip(),
            'user_agent' => mb_substr((string) request()->userAgent(), 0, 512),
        ]);
    }
}
