<?php

namespace App\Http\Controllers\Api\V1\Sharing;

use App\Enums\DocumentPermission;
use App\Events\DocumentAccessed;
use App\Exceptions\DomainException;
use App\Http\Controllers\Controller;
use App\Models\DocumentPage;
use App\Models\ShareLink;
use App\Services\Access\DocumentAccessService;
use App\Services\Activity\ActivityLogger;
use App\Services\Sharing\ShareLinkService;
use App\Services\Storage\DocumentStorage;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Anonymous access through a share link. Unknown tokens → 404; revoked,
 * expired or exhausted links → 410. Password-protected links require an
 * unlock in the same browser session before any content is returned.
 */
class PublicLinkController extends Controller
{
    public function __construct(private readonly ShareLinkService $links) {}

    public function show(Request $request, string $token): JsonResponse
    {
        $link = $this->resolve($token);
        $unlocked = $this->links->isUnlocked($link, $request->session());

        $payload = [
            'requires_password' => ! $unlocked,
            'permission' => $link->permission->value,
            'can_download' => $link->allow_download,
            'signed_in' => $request->user() !== null,
        ];

        if ($unlocked) {
            $this->links->recordAccess($link, $request->session(), $request->user(), (string) $request->ip());
            $document = $link->document;
            $payload['document'] = [
                'title' => $document->title,
                'kind' => $document->kind,
                'page_count' => $document->page_count,
                'size_bytes' => $document->size_bytes,
                'owner' => $document->owner?->name,
                'updated_at' => $document->updated_at?->toIso8601String(),
                'pages' => DocumentPage::query()->where('document_version_id', $document->current_version_id)->orderBy('page_number')
                    ->get(['page_number', 'width_pt', 'height_pt'])->map(fn ($p) => ['width' => $p->width_pt, 'height' => $p->height_pt]),
            ];
            // Signed-in users can take a comment/edit link into their own account.
            $payload['document_id'] = $request->user() && $request->user()->can('view', $document) ? $document->id : null;
        }

        return ApiResponse::success($payload);
    }

    public function unlock(Request $request, string $token, ActivityLogger $activity): JsonResponse
    {
        $link = $this->resolve($token);
        $request->validate(['password' => ['required', 'string', 'max:100']]);

        if (! $this->links->unlock($link, $request->string('password')->toString(), $request->session())) {
            $activity->document('share_link.password_failed', $link->document, $request->user(), [], $link);
            throw new DomainException(__('sharing.wrong_password'), 422, ['password' => [__('sharing.wrong_password')]]);
        }

        return ApiResponse::success(message: __('sharing.unlocked'));
    }

    public function file(Request $request, string $token, DocumentStorage $storage, ActivityLogger $activity, DocumentAccessService $access): Response
    {
        $link = $this->resolve($token);
        if (! $this->links->isUnlocked($link, $request->session())) {
            throw new DomainException(__('sharing.password_required'), 403);
        }

        $attachment = $request->query('disposition') === 'attachment';
        $granted = $access->permissionsForLink($link);
        if ($attachment && ! in_array(DocumentPermission::Download, $granted, true)) {
            throw new DomainException(__('errors.forbidden'), 403);
        }

        $document = $link->document;
        if ($attachment) {
            $activity->document('document.downloaded', $document, $request->user(), ['via' => 'share_link'], $link);
            event(new DocumentAccessed($document, 'downloaded', $request->user(), $link));
        }

        return $storage->stream($document->currentVersion, $document->title.'.'.$document->extension, $attachment);
    }

    /** Signed-in visitor turns a comment/edit link into a personal share. */
    public function claim(Request $request, string $token): JsonResponse
    {
        $link = $this->resolve($token);
        abort_if($request->user() === null, 401);
        if (! $this->links->isUnlocked($link, $request->session())) {
            throw new DomainException(__('sharing.password_required'), 403);
        }
        $share = $this->links->claim($link, $request->user());

        return ApiResponse::success(['document_id' => $link->document_id, 'role' => $share?->role->value]);
    }

    private function resolve(string $token): ShareLink
    {
        $link = $this->links->find($token) ?? abort(404);
        $this->links->assertUsable($link);

        return $link;
    }
}
