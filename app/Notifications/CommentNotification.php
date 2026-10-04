<?php

namespace App\Notifications;

use App\Models\Document;
use App\Models\User;
use App\Services\Collaboration\CommentService;
use App\Services\Notifications\NotificationPreferences;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

/** comment_created | comment_replied | mention_received */
class CommentNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public Document $document,
        public User $author,
        public string $body,
        public string $type,
        public ?int $page = null,
    ) {
        $this->onQueue('mail');
    }

    public function via(object $notifiable): array
    {
        // Replies follow the comment preference.
        $event = $this->type === 'comment_replied' ? 'comment_created' : $this->type;

        return app(NotificationPreferences::class)->channels($notifiable, $event);
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__("collaboration.mail_subject_{$this->type}", ['name' => $this->author->name, 'title' => $this->document->title]))
            ->line(__("collaboration.mail_line_{$this->type}", ['name' => $this->author->name, 'title' => $this->document->title]))
            ->line('“'.Str::limit(CommentService::plain($this->body), 500).'”')
            ->action(__('collaboration.mail_open'), url($this->path()));
    }

    public function toArray(object $notifiable): array
    {
        return [
            'type' => $this->type,
            'document' => ['id' => $this->document->id, 'title' => $this->document->title],
            'actor' => ['id' => $this->author->id, 'name' => $this->author->name],
            'excerpt' => Str::limit(CommentService::plain($this->body), 140),
            'url' => $this->path(),
        ];
    }

    private function path(): string
    {
        return "/app/documents/{$this->document->id}?panel=comments".($this->page ? "&page={$this->page}" : '');
    }
}
