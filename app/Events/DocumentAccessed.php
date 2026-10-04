<?php

namespace App\Events;

use App\Events\Contracts\WebhookEvent;
use App\Models\Document;
use App\Models\ShareLink;
use App\Models\User;
use Illuminate\Foundation\Events\Dispatchable;

/** A document was viewed or downloaded (by a user or through a share link). */
class DocumentAccessed implements WebhookEvent
{
    use Dispatchable;

    public function __construct(
        public Document $document,
        public string $action, // viewed|downloaded
        public ?User $user = null,
        public ?ShareLink $link = null,
    ) {}

    public function webhookEventName(): string
    {
        return 'document.'.$this->action;
    }

    public function webhookOrganizationId(): ?string
    {
        return $this->document->organization_id;
    }

    public function webhookPayload(): array
    {
        return [
            'document' => ['id' => $this->document->id, 'title' => $this->document->title],
            'actor' => $this->user ? ['id' => $this->user->id, 'email' => $this->user->email] : null,
            'via_share_link' => $this->link !== null,
        ];
    }
}
