<?php

namespace App\Events;

use App\Events\Contracts\WebhookEvent;
use App\Models\Document;
use App\Models\DocumentShare;
use App\Models\User;
use Illuminate\Foundation\Events\Dispatchable;

class DocumentShared implements WebhookEvent
{
    use Dispatchable;

    public function __construct(public Document $document, public DocumentShare $share, public User $sharer) {}

    public function webhookEventName(): string
    {
        return 'document.shared';
    }

    public function webhookOrganizationId(): ?string
    {
        return $this->document->organization_id;
    }

    public function webhookPayload(): array
    {
        return [
            'document' => ['id' => $this->document->id, 'title' => $this->document->title],
            'share' => ['id' => $this->share->id, 'role' => $this->share->role->value, 'target' => $this->share->shared_with_team_id ? 'team' : 'user'],
            'actor' => ['id' => $this->sharer->id, 'email' => $this->sharer->email],
        ];
    }
}
