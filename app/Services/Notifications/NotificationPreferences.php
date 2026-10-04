<?php

namespace App\Services\Notifications;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Per-user channel preferences (notification_preferences table). Every
 * event defaults to email + in-app until the user changes it.
 */
class NotificationPreferences
{
    public const EVENTS = [
        'document_shared', 'comment_created', 'mention_received', 'signature_requested', 'signature_completed',
        'approval_requested', 'approval_completed', 'workflow_completed', 'share_link_expiring',
    ];

    /** @return list<string> Laravel notification channels */
    public function channels(User $user, string $event): array
    {
        $row = DB::table('notification_preferences')->where('user_id', $user->id)->where('event', $event)->first();
        $channels = [];
        if ($row === null || $row->in_app) {
            $channels[] = 'database';
        }
        if ($row === null || $row->email) {
            $channels[] = 'mail';
        }

        return $channels;
    }

    /** @return array<string, array{email: bool, in_app: bool}> */
    public function all(User $user): array
    {
        $rows = DB::table('notification_preferences')->where('user_id', $user->id)->get()->keyBy('event');

        return collect(self::EVENTS)->mapWithKeys(fn ($event) => [$event => [
            'email' => (bool) ($rows[$event]->email ?? true),
            'in_app' => (bool) ($rows[$event]->in_app ?? true),
        ]])->all();
    }

    public function update(User $user, array $preferences): void
    {
        foreach ($preferences as $event => $value) {
            if (! in_array($event, self::EVENTS, true)) {
                continue;
            }
            DB::table('notification_preferences')->updateOrInsert(
                ['user_id' => $user->id, 'event' => $event],
                ['email' => (bool) ($value['email'] ?? true), 'in_app' => (bool) ($value['in_app'] ?? true), 'updated_at' => now(), 'created_at' => now()],
            );
        }
    }
}
