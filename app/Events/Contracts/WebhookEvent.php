<?php

namespace App\Events\Contracts;

/** Domain events implementing this are delivered to organization webhooks. */
interface WebhookEvent
{
    /** e.g. "document.created" */
    public function webhookEventName(): string;

    public function webhookOrganizationId(): ?string;

    /** JSON-safe payload. Never include storage paths, tokens or document content. */
    public function webhookPayload(): array;
}
