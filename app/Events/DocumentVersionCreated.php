<?php

namespace App\Events;

use App\Events\Contracts\WebhookEvent;
use App\Models\Document;
use App\Models\DocumentVersion;
use App\Models\User;
use Illuminate\Foundation\Events\Dispatchable;

class DocumentVersionCreated implements WebhookEvent
{
    use Dispatchable;

    public function __construct(public Document $document, public DocumentVersion $version, public ?User $user) {}

    public function webhookEventName(): string
    {
        return 'document.updated';
    }

    public function webhookOrganizationId(): ?string
    {
        return $this->document->organization_id;
    }

    public function webhookPayload(): array
    {
        return [
            'document' => ['id' => $this->document->id, 'title' => $this->document->title],
            'version' => [
                'id' => $this->version->id, 'number' => $this->version->version_number,
                'source' => $this->version->source->value, 'size_bytes' => $this->version->size_bytes,
            ],
            'actor' => $this->user ? ['id' => $this->user->id, 'email' => $this->user->email] : null,
        ];
    }
}
