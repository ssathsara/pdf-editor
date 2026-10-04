<?php

namespace App\Notifications;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class WorkspaceInvitationNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public Organization $organization, public User $inviter, public string $token)
    {
        $this->onQueue('mail');
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('collaboration.invite_subject', ['name' => $this->inviter->name, 'workspace' => $this->organization->name]))
            ->line(__('collaboration.invite_line', ['name' => $this->inviter->name, 'workspace' => $this->organization->name]))
            ->action(__('collaboration.invite_action'), url('/app/invitations/'.$this->token))
            ->line(__('collaboration.invite_expiry'));
    }
}
