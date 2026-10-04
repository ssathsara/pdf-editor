<?php

namespace App\Services\Activity;

use App\Models\AuditLog;
use App\Models\Document;
use App\Models\DocumentActivityLog;
use App\Models\ShareLink;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;

/**
 * Writes document activity and account/system audit entries. Context is
 * scrubbed of secrets; document content is never logged.
 */
class ActivityLogger
{
    private const FORBIDDEN_KEYS = ['password', 'password_confirmation', 'token', 'secret', 'api_key', 'access_token', 'refresh_token', 'content', 'text', 'code'];

    public function document(string $event, Document $document, ?User $user = null, array $context = [], ?ShareLink $link = null): DocumentActivityLog
    {
        $request = app()->runningInConsole() && ! app()->runningUnitTests() ? null : request();

        return DocumentActivityLog::create([
            'organization_id' => $document->organization_id,
            'document_id' => $document->getKey(),
            'user_id' => $user?->getKey(),
            'share_link_id' => $link?->getKey(),
            'event' => $event,
            'ip_address' => $request?->ip(),
            'user_agent' => $request ? mb_substr((string) $request->userAgent(), 0, 512) : null,
            'context' => $this->scrub($context) ?: null,
        ]);
    }

    public function audit(string $event, ?User $user = null, ?Model $subject = null, array $context = [], ?string $organizationId = null): AuditLog
    {
        $request = app()->runningInConsole() && ! app()->runningUnitTests() ? null : request();

        return AuditLog::create([
            'user_id' => $user?->getKey(),
            'organization_id' => $organizationId ?? $user?->current_organization_id,
            'event' => $event,
            'subject_type' => $subject?->getMorphClass(),
            'subject_id' => $subject?->getKey(),
            'context' => $this->scrub($context) ?: null,
            'ip_address' => $request?->ip(),
            'user_agent' => $request ? mb_substr((string) $request->userAgent(), 0, 512) : null,
        ]);
    }

    private function scrub(array $context): array
    {
        $clean = Arr::except($context, self::FORBIDDEN_KEYS);
        foreach ($clean as $key => $value) {
            if (is_array($value)) {
                $clean[$key] = $this->scrub($value);
            }
        }

        return $clean;
    }
}
