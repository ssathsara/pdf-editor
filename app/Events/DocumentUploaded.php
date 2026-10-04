<?php

namespace App\Events;

use App\Events\Contracts\WebhookEvent;
use App\Models\Document;
use App\Models\User;
use Illuminate\Foundation\Events\Dispatchable;

class DocumentUploaded implements WebhookEvent
{
    use Dispatchable;

    public function __construct(public Document $document, public ?User $user) {}

    public function webhookEventName(): string
    {
        return 'document.created';
    }

    public function webhookOrganizationId(): ?string
    {
        return $this->document->organization_id;
    }

    public function webhookPayload(): array
    {
        return [
            'document' => [
                'id' => $this->document->id, 'title' => $this->document->title, 'kind' => $this->document->kind,
                'size_bytes' => $this->document->size_bytes, 'created_at' => $this->document->created_at?->toIso8601String(),
            ],
            'actor' => $this->user ? ['id' => $this->user->id, 'email' => $this->user->email] : null,
        ];
    }
}
