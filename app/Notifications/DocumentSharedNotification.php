<?php

namespace App\Notifications;

use App\Enums\ShareRole;
use App\Models\Document;
use App\Models\User;
use App\Services\Notifications\NotificationPreferences;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class DocumentSharedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public Document $document,
        public User $sharer,
        public ShareRole $role,
        public ?string $message = null,
        public bool $registered = true,
    ) {
        $this->onQueue('mail');
    }

    public function via(object $notifiable): array
    {
        if (! $notifiable instanceof User) {
            return ['mail']; // invitation to a not-yet-registered address
        }

        return app(NotificationPreferences::class)->channels($notifiable, 'document_shared');
    }

    public function toMail(object $notifiable): MailMessage
    {
        $url = $this->registered
            ? url("/app/documents/{$this->document->id}")
            : url('/app/register?email='.urlencode((string) ($notifiable->routes['mail'] ?? '')));

        $mail = (new MailMessage)
            ->subject(__('sharing.mail_subject', ['name' => $this->sharer->name, 'title' => $this->document->title]))
            ->greeting(__('sharing.mail_greeting'))
            ->line(__('sharing.mail_line', ['name' => $this->sharer->name, 'title' => $this->document->title, 'role' => __("sharing.role_{$this->role->value}")]));

        if ($this->message) {
            $mail->line('“'.mb_substr($this->message, 0, 1000).'”');
        }

        return $mail
            ->action($this->registered ? __('sharing.mail_open') : __('sharing.mail_signup'), $url)
            ->line($this->registered ? '' : __('sharing.mail_signup_hint'));
    }

    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'document_shared',
            'document' => ['id' => $this->document->id, 'title' => $this->document->title],
            'actor' => ['id' => $this->sharer->id, 'name' => $this->sharer->name],
            'role' => $this->role->value,
            'url' => "/app/documents/{$this->document->id}",
        ];
    }
}
