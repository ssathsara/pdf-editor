<?php

namespace App\Services\Sharing;

use App\Enums\ShareRole;
use App\Events\DocumentShared;
use App\Exceptions\DomainException;
use App\Models\Document;
use App\Models\DocumentShare;
use App\Models\Team;
use App\Models\User;
use App\Notifications\DocumentSharedNotification;
use App\Services\Activity\ActivityLogger;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;

/** Direct shares with people (by email) and teams. */
class ShareService
{
    public function __construct(private readonly ActivityLogger $activity) {}

    /**
     * @param  array{role: string, can_download?: bool, expires_at?: ?string, message?: ?string}  $options
     */
    public function shareWithEmail(Document $document, User $sharer, string $email, array $options): DocumentShare
    {
        $email = strtolower(trim($email));
        if ($email === strtolower($document->owner->email)) {
            throw new DomainException(__('sharing.already_owner'), 422, ['email' => [__('sharing.already_owner')]]);
        }

        $recipient = User::query()->where('email', $email)->first();
        $share = $recipient
            ? DocumentShare::query()->firstOrNew(['document_id' => $document->id, 'shared_with_user_id' => $recipient->id])
            : DocumentShare::query()->firstOrNew(['document_id' => $document->id, 'invited_email' => $email, 'shared_with_user_id' => null]);

        $share->fill([
            'role' => ShareRole::from($options['role']),
            'can_download' => (bool) ($options['can_download'] ?? true),
            'expires_at' => ! empty($options['expires_at']) ? Carbon::parse($options['expires_at']) : null,
            'shared_by' => $sharer->id,
        ])->save();

        $this->activity->document('document.shared', $document, $sharer, ['with' => $recipient ? 'user' : 'invite', 'role' => $share->role->value]);
        event(new DocumentShared($document, $share, $sharer));

        $notification = new DocumentSharedNotification($document, $sharer, $share->role, $options['message'] ?? null, registered: $recipient !== null);
        $recipient ? $recipient->notify($notification) : Notification::route('mail', $email)->notify($notification);

        return $share;
    }

    public function shareWithTeam(Document $document, User $sharer, Team $team, array $options): DocumentShare
    {
        if ($team->organization_id !== $document->organization_id) {
            throw new DomainException(__('sharing.team_other_workspace'), 422);
        }

        $share = DocumentShare::query()->updateOrCreate(
            ['document_id' => $document->id, 'shared_with_team_id' => $team->id],
            ['role' => ShareRole::from($options['role']), 'can_download' => (bool) ($options['can_download'] ?? true), 'expires_at' => $options['expires_at'] ?? null, 'shared_by' => $sharer->id],
        );

        $this->activity->document('document.shared', $document, $sharer, ['with' => 'team', 'team' => $team->name, 'role' => $share->role->value]);
        event(new DocumentShared($document, $share, $sharer));
        $team->members()->where('users.id', '!=', $sharer->id)->get()
            ->each(fn (User $member) => $member->notify(new DocumentSharedNotification($document, $sharer, $share->role, $options['message'] ?? null, registered: true)));

        return $share;
    }

    public function update(DocumentShare $share, User $user, array $data): DocumentShare
    {
        $share->fill(array_filter([
            'role' => isset($data['role']) ? ShareRole::from($data['role']) : null,
            'can_download' => $data['can_download'] ?? null,
        ], fn ($v) => $v !== null));
        if (array_key_exists('expires_at', $data)) {
            $share->expires_at = $data['expires_at'] ? Carbon::parse($data['expires_at']) : null;
        }
        $share->save();
        $this->activity->document('document.share_updated', $share->document, $user, ['role' => $share->role->value]);

        return $share;
    }

    public function revoke(DocumentShare $share, User $user): void
    {
        $this->activity->document('document.unshared', $share->document, $user, ['role' => $share->role->value]);
        $share->delete();
    }
}
