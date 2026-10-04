<?php

namespace App\Events;

use App\Events\Contracts\WebhookEvent;
use App\Models\Document;
use App\Models\DocumentComment;
use App\Models\User;
use App\Services\Collaboration\CommentService;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Support\Str;

class CommentCreated implements WebhookEvent
{
    use Dispatchable;

    public function __construct(public Document $document, public DocumentComment $comment, public User $author) {}

    public function webhookEventName(): string
    {
        return 'comment.created';
    }

    public function webhookOrganizationId(): ?string
    {
        return $this->document->organization_id;
    }

    public function webhookPayload(): array
    {
        return [
            'document' => ['id' => $this->document->id, 'title' => $this->document->title],
            'comment' => ['id' => $this->comment->id, 'page' => $this->comment->page_number, 'excerpt' => Str::limit(CommentService::plain($this->comment->body), 140)],
            'actor' => ['id' => $this->author->id, 'email' => $this->author->email],
        ];
    }
}
