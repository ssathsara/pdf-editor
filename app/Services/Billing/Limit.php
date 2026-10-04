<?php

namespace App\Services\Billing;

/** Metered limits. `metric` is the usage_records key; `key` the plan entitlement key. */
enum Limit: string
{
    case Documents = 'documents';
    case Storage = 'storage';
    case AiRequests = 'ai_requests';
    case OcrPages = 'ocr_pages';
    case SignatureRequests = 'signature_requests';
    case ApiRequests = 'api_requests';
    case Emails = 'emails';

    public function entitlementKey(): string
    {
        return match ($this) {
            self::Storage => 'storage_bytes',
            default => $this->value.'_per_month',
        };
    }

    public function isMonthly(): bool
    {
        return $this !== self::Storage;
    }
}
