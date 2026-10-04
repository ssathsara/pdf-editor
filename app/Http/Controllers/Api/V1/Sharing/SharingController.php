<?php

namespace App\Http\Controllers\Api\V1\Sharing;

use App\Enums\ShareLinkPermission;
use App\Enums\ShareRole;
use App\Http\Controllers\Controller;
use App\Jobs\SendDocumentEmail;
use App\Models\Document;
use App\Models\DocumentShare;
use App\Models\EmailLog;
use App\Models\ShareLink;
use App\Models\Team;
use App\Services\Activity\ActivityLogger;
use App\Services\Billing\EntitlementService;
use App\Services\Billing\Limit;
use App\Services\Sharing\ShareLinkService;
use App\Services\Sharing\ShareService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SharingController extends Controller
{
    public function __construct(
        private readonly ShareService $shares,
        private readonly ShareLinkService $links,
    ) {}

    /** People, teams and links with access (for the share dialog). */
    public function index(Document $document): JsonResponse
    {
        $this->authorize('share', $document);

        $shares = DocumentShare::query()->where('document_id', $document->id)
            ->with(['user:id,name,email', 'team:id,name'])->orderBy('created_at')->get();
        $links = ShareLink::query()->where('document_id', $document->id)->whereNull('revoked_at')->latest()->get();

        return ApiResponse::success([
            'owner' => $document->owner()->first(['id', 'name', 'email'])?->only(['id', 'name', 'email']),
            'shares' => $shares->map(fn (DocumentShare $s) => $this->sharePayload($s)),
            'links' => $links->map(fn (ShareLink $l) => $this->linkPayload($l)),
        ]);
    }

    public function store(Request $request, Document $document): JsonResponse
    {
        $this->authorize('share', $document);
        $data = $request->validate([
            'emails' => ['required_without:team_id', 'array', 'max:50'],
            'emails.*' => ['email:rfc', 'max:190'],
            'team_id' => ['required_without:emails', 'string'],
            'role' => ['required', Rule::enum(ShareRole::class)],
            'can_download' => ['sometimes', 'boolean'],
            'expires_at' => ['sometimes', 'nullable', 'date', 'after:now'],
            'message' => ['sometimes', 'nullable', 'string', 'max:1000'],
        ]);

        $created = [];
        if (! empty($data['team_id'])) {
            $team = Team::query()->where('organization_id', $document->organization_id)->findOrFail($data['team_id']);
            $created[] = $this->shares->shareWithTeam($document, $request->user(), $team, $data);
        }
        foreach ($data['emails'] ?? [] as $email) {
            $created[] = $this->shares->shareWithEmail($document, $request->user(), $email, $data);
        }

        return ApiResponse::created(collect($created)->map(fn ($s) => $this->sharePayload($s->load(['user:id,name,email', 'team:id,name']))), __('sharing.shared'));
    }

    public function update(Request $request, Document $document, DocumentShare $share): JsonResponse
    {
        $this->authorize('share', $document);
        abort_unless($share->document_id === $document->id, 404);
        $data = $request->validate([
            'role' => ['sometimes', Rule::enum(ShareRole::class)],
            'can_download' => ['sometimes', 'boolean'],
            'expires_at' => ['sometimes', 'nullable', 'date', 'after:now'],
        ]);

        return ApiResponse::success($this->sharePayload($this->shares->update($share, $request->user(), $data)->load(['user:id,name,email', 'team:id,name'])));
    }

    public function destroy(Request $request, Document $document, DocumentShare $share): JsonResponse
    {
        $this->authorize('share', $document);
        abort_unless($share->document_id === $document->id, 404);
        $this->shares->revoke($share, $request->user());

        return ApiResponse::success(message: __('sharing.revoked'));
    }

    public function storeLink(Request $request, Document $document): JsonResponse
    {
        $this->authorize('share', $document);
        $data = $request->validate([
            'permission' => ['required', Rule::enum(ShareLinkPermission::class)],
            'allow_download' => ['sometimes', 'boolean'],
            'password' => ['sometimes', 'nullable', 'string', 'min:4', 'max:100'],
            'expires_at' => ['sometimes', 'nullable', 'date', 'after:now'],
            'max_access_count' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:100000'],
        ]);
        // Only people who may download can create links that allow downloading.
        if (($data['allow_download'] ?? false) === true) {
            $this->authorize('download', $document);
        }

        return ApiResponse::created($this->linkPayload($this->links->create($document, $request->user(), $data)), __('sharing.link_created'));
    }

    public function destroyLink(Request $request, Document $document, ShareLink $link): JsonResponse
    {
        $this->authorize('share', $document);
        abort_unless($link->document_id === $document->id, 404);
        $this->links->revoke($link, $request->user());

        return ApiResponse::success(message: __('sharing.link_revoke_done'));
    }

    /** Email a document to people: optional PDF attachment and/or a view link. */
    public function email(Request $request, Document $document, EntitlementService $entitlements, ActivityLogger $activity): JsonResponse
    {
        $this->authorize('share', $document);
        $data = $request->validate([
            'to' => ['required', 'array', 'min:1', 'max:20'],
            'to.*' => ['email:rfc', 'max:190'],
            'subject' => ['required', 'string', 'max:200'],
            'message' => ['nullable', 'string', 'max:5000'],
            'attach_pdf' => ['sometimes', 'boolean'],
            'include_link' => ['sometimes', 'boolean'],
        ]);
        if ($request->boolean('attach_pdf')) {
            $this->authorize('download', $document);
        }
        $organization = $document->organization;
        $entitlements->ensure($organization, Limit::Emails, count($data['to']));

        $linkUrl = null;
        if ($request->boolean('include_link', true)) {
            $link = $this->links->create($document, $request->user(), ['permission' => 'view', 'allow_download' => $request->boolean('attach_pdf'), 'expires_at' => now()->addDays(30)->toIso8601String()]);
            $linkUrl = $link->url();
        }

        $logs = [];
        foreach (array_unique(array_map('strtolower', $data['to'])) as $to) {
            $log = EmailLog::create([
                'organization_id' => $document->organization_id, 'user_id' => $request->user()->id, 'document_id' => $document->id,
                'to_email' => $to, 'subject' => $data['subject'], 'mailable' => 'DocumentEmail', 'status' => EmailLog::QUEUED,
            ]);
            SendDocumentEmail::dispatch($log->id, $document->id, $request->user()->id, $data['subject'], $data['message'] ?? null, $linkUrl, $request->boolean('attach_pdf'));
            $logs[] = $log->fresh();
        }
        $entitlements->record($organization, Limit::Emails, count($logs));
        $activity->document('document.emailed', $document, $request->user(), ['recipients' => count($logs), 'attached' => $request->boolean('attach_pdf')]);

        return ApiResponse::accepted(collect($logs)->map(fn (EmailLog $l) => ['id' => $l->id, 'to' => $l->to_email, 'status' => $l->status]), __('sharing.email_queued'));
    }

    public function emailLog(Document $document): JsonResponse
    {
        $this->authorize('share', $document);

        return ApiResponse::success(EmailLog::query()->where('document_id', $document->id)->latest()->limit(50)
            ->get(['id', 'to_email', 'subject', 'status', 'error', 'sent_at', 'created_at']));
    }

    private function sharePayload(DocumentShare $s): array
    {
        return [
            'id' => $s->id,
            'type' => $s->shared_with_team_id ? 'team' : ($s->shared_with_user_id ? 'user' : 'invite'),
            'user' => $s->user?->only(['id', 'name', 'email']),
            'team' => $s->team?->only(['id', 'name']),
            'email' => $s->user?->email ?? $s->invited_email,
            'role' => $s->role->value,
            'can_download' => $s->can_download,
            'expires_at' => $s->expires_at?->toIso8601String(),
            'created_at' => $s->created_at?->toIso8601String(),
        ];
    }

    private function linkPayload(ShareLink $l): array
    {
        return [
            'id' => $l->id,
            'url' => $l->url(),
            'permission' => $l->permission->value,
            'allow_download' => $l->allow_download,
            'has_password' => $l->requiresPassword(),
            'expires_at' => $l->expires_at?->toIso8601String(),
            'max_access_count' => $l->max_access_count,
            'access_count' => $l->access_count,
            'last_accessed_at' => $l->last_accessed_at?->toIso8601String(),
            'is_usable' => $l->isUsable(),
            'created_at' => $l->created_at?->toIso8601String(),
        ];
    }
}
