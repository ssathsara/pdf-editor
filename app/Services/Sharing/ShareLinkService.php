<?php

namespace App\Services\Sharing;

use App\Enums\ShareLinkPermission;
use App\Enums\ShareRole;
use App\Events\DocumentAccessed;
use App\Exceptions\DomainException;
use App\Models\Document;
use App\Models\DocumentShare;
use App\Models\ShareLink;
use App\Models\User;
use App\Services\Activity\ActivityLogger;
use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Secure share links. Tokens are 256-bit random values (base64url); only a
 * SHA-256 hash is used for lookup, and an encrypted copy lets the owner copy
 * the link again. Sequential ids never appear in link URLs.
 */
class ShareLinkService
{
    private const SESSION_PREFIX = 'share_links.unlocked.';

    public function __construct(private readonly ActivityLogger $activity) {}

    /**
     * @param  array{permission: string, allow_download?: bool, password?: ?string, expires_at?: ?string, max_access_count?: ?int}  $options
     */
    public function create(Document $document, User $creator, array $options): ShareLink
    {
        $token = rtrim(strtr(base64_encode(random_bytes(config('docspace.share_links.token_bytes'))), '+/', '-_'), '=');

        $link = ShareLink::create([
            'document_id' => $document->id,
            'token_hash' => hash('sha256', $token),
            'token_encrypted' => $token,
            'permission' => ShareLinkPermission::from($options['permission']),
            'allow_download' => (bool) ($options['allow_download'] ?? false),
            'password_hash' => ! empty($options['password']) ? Hash::make($options['password']) : null,
            'expires_at' => ! empty($options['expires_at']) ? Carbon::parse($options['expires_at']) : null,
            'max_access_count' => $options['max_access_count'] ?? null,
            'created_by' => $creator->id,
        ]);

        $this->activity->document('share_link.created', $document, $creator, [
            'permission' => $link->permission->value, 'password' => $link->requiresPassword(), 'expires_at' => $link->expires_at?->toIso8601String(),
        ]);

        return $link;
    }

    public function revoke(ShareLink $link, User $user): void
    {
        $link->forceFill(['revoked_at' => now()])->save();
        $this->activity->document('share_link.revoked', $link->document, $user);
    }

    /** Finds a link by raw token. Returns null for unknown tokens (callers answer 404). */
    public function find(string $token): ?ShareLink
    {
        if (strlen($token) < 20 || strlen($token) > 100) {
            return null;
        }

        return ShareLink::query()->with('document')->where('token_hash', hash('sha256', $token))->first();
    }

    /** Throws 410 for links that exist but can no longer be used. */
    public function assertUsable(ShareLink $link): void
    {
        $reason = match (true) {
            $link->isRevoked() => 'revoked',
            $link->isExpired() => 'expired',
            $link->isExhausted() => 'exhausted',
            $link->document === null || $link->document->trashed() => 'unavailable',
            default => null,
        };
        if ($reason !== null) {
            throw new DomainException(__("sharing.link_{$reason}"), 410, ['reason' => $reason]);
        }
    }

    public function isUnlocked(ShareLink $link, Session $session): bool
    {
        return ! $link->requiresPassword() || $session->get(self::SESSION_PREFIX.$link->id) === true;
    }

    public function unlock(ShareLink $link, string $password, Session $session): bool
    {
        if (! $link->requiresPassword() || Hash::check($password, $link->password_hash)) {
            $session->put(self::SESSION_PREFIX.$link->id, true);

            return true;
        }

        return false;
    }

    /**
     * Records one access per browser session: counts toward the access limit,
     * logs activity and fires the viewed event (analytics/webhooks).
     */
    public function recordAccess(ShareLink $link, Session $session, ?User $user, string $ip): void
    {
        $key = 'share_links.counted.'.$link->id;
        if ($session->get($key)) {
            return;
        }
        $session->put($key, true);

        DB::transaction(function () use ($link) {
            ShareLink::query()->whereKey($link->id)->increment('access_count', 1, ['last_accessed_at' => now()]);
        });
        $link->refresh();

        $this->activity->document('share_link.accessed', $link->document, $user, ['permission' => $link->permission->value], $link);
        \App\Models\DocumentView::create([
            'document_id' => $link->document_id,
            'user_id' => $user?->id,
            'share_link_id' => $link->id,
            'viewer_key' => hash('sha256', $user?->id ?? ('anon|'.$ip.'|'.$session->getId())),
            'started_at' => now(),
            'last_seen_at' => now(),
        ]);
        event(new DocumentAccessed($link->document, 'viewed', $user, $link));
    }

    /**
     * Comment/edit links never grant anonymous write access: a signed-in user
     * opening such a link receives a personal share (reviewer/editor) instead.
     */
    public function claim(ShareLink $link, User $user): ?DocumentShare
    {
        $role = match ($link->permission) {
            ShareLinkPermission::Edit => ShareRole::Editor,
            ShareLinkPermission::Comment => ShareRole::Reviewer,
            default => null,
        };
        if ($role === null || $link->document->owner_id === $user->id) {
            return null;
        }

        $share = DocumentShare::query()->firstOrNew(['document_id' => $link->document_id, 'shared_with_user_id' => $user->id]);
        // Never downgrade an existing, stronger share.
        $rank = [ShareRole::Viewer->value => 0, ShareRole::Signer->value => 1, ShareRole::Reviewer->value => 2, ShareRole::Editor->value => 3];
        if ($share->exists && $rank[$share->role->value] >= $rank[$role->value]) {
            return $share;
        }
        $share->fill(['role' => $role, 'can_download' => $link->allow_download || ($share->can_download ?? false), 'shared_by' => $link->created_by, 'expires_at' => $link->expires_at])->save();
        $this->activity->document('share_link.claimed', $link->document, $user, ['role' => $role->value], $link);

        return $share;
    }
}
