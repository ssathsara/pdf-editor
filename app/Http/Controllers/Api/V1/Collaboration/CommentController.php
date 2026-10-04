<?php

namespace App\Http\Controllers\Api\V1\Collaboration;

use App\Enums\DocumentPermission;
use App\Http\Controllers\Controller;
use App\Models\CommentReply;
use App\Models\Document;
use App\Models\DocumentComment;
use App\Models\User;
use App\Services\Access\DocumentAccessService;
use App\Services\Collaboration\CommentService;
use App\Support\ApiResponse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CommentController extends Controller
{
    public function __construct(private readonly CommentService $comments) {}

    public function index(Request $request, Document $document): JsonResponse
    {
        $this->authorize('view', $document);
        $status = $request->query('status', 'open');

        $threads = DocumentComment::query()
            ->where('document_id', $document->id)
            ->when($status === 'open', fn (Builder $q) => $q->whereNull('resolved_at'))
            ->when($status === 'resolved', fn (Builder $q) => $q->whereNotNull('resolved_at'))
            ->with(['user:id,name,email', 'resolver:id,name', 'replies.user:id,name,email'])
            ->orderByRaw('page_number is null')->orderBy('page_number')->orderBy('created_at')
            ->limit(500)
            ->get();

        $canComment = $request->user()->can('comment', $document);

        return ApiResponse::success($threads->map(fn (DocumentComment $c) => $this->payload($c, $request->user(), $document, $canComment)), meta: [
            'open' => DocumentComment::query()->where('document_id', $document->id)->whereNull('resolved_at')->count(),
            'resolved' => DocumentComment::query()->where('document_id', $document->id)->whereNotNull('resolved_at')->count(),
        ]);
    }

    public function store(Request $request, Document $document): JsonResponse
    {
        $this->authorize('comment', $document);
        $data = $request->validate([
            'body' => ['required', 'string', 'max:5000'],
            'page_number' => ['nullable', 'integer', 'min:1', 'max:'.max(1, (int) $document->page_count)],
            'x' => ['nullable', 'required_with:y', 'numeric', 'min:0', 'max:20000'],
            'y' => ['nullable', 'required_with:x', 'numeric', 'min:0', 'max:20000'],
        ]);
        $comment = $this->comments->create($document, $request->user(), $data);

        return ApiResponse::created($this->payload($comment->load(['user:id,name,email', 'replies']), $request->user(), $document, true));
    }

    public function update(Request $request, DocumentComment $comment): JsonResponse
    {
        $document = $comment->document;
        $this->authorize('comment', $document);
        abort_unless($comment->user_id === $request->user()->id, 403);
        $data = $request->validate(['body' => ['required', 'string', 'max:5000']]);
        $comment->update(['body' => trim($data['body'])]);

        return ApiResponse::success($this->payload($comment->load(['user:id,name,email', 'replies.user:id,name,email']), $request->user(), $document, true));
    }

    public function destroy(Request $request, DocumentComment $comment): JsonResponse
    {
        $document = $comment->document;
        $this->authorize('view', $document);
        // Authors can delete their own comments; people who can delete the document can moderate.
        abort_unless($comment->user_id === $request->user()->id || $request->user()->can('delete', $document), 403);
        $comment->delete();

        return ApiResponse::success(message: __('app.deleted'));
    }

    public function resolve(Request $request, DocumentComment $comment): JsonResponse
    {
        $this->authorize('comment', $comment->document);
        $this->comments->setResolved($comment, $request->user(), $request->isMethod('post'));

        return ApiResponse::success($this->payload($comment->fresh(['user:id,name,email', 'resolver:id,name', 'replies.user:id,name,email']), $request->user(), $comment->document, true));
    }

    public function reply(Request $request, DocumentComment $comment): JsonResponse
    {
        $this->authorize('comment', $comment->document);
        $data = $request->validate(['body' => ['required', 'string', 'max:5000']]);
        $this->comments->reply($comment, $request->user(), $data['body']);

        return ApiResponse::created($this->payload($comment->fresh(['user:id,name,email', 'replies.user:id,name,email']), $request->user(), $comment->document, true));
    }

    public function destroyReply(Request $request, CommentReply $reply): JsonResponse
    {
        $document = $reply->comment->document;
        $this->authorize('view', $document);
        abort_unless($reply->user_id === $request->user()->id || $request->user()->can('delete', $document), 403);
        $reply->delete();

        return ApiResponse::success(message: __('app.deleted'));
    }

    /** People who can view the document — the only valid @mention targets. */
    public function people(Request $request, Document $document, DocumentAccessService $access): JsonResponse
    {
        $this->authorize('view', $document);
        $q = trim((string) $request->query('q'));

        $teamIds = DB::table('document_shares')->where('document_id', $document->id)->whereNotNull('shared_with_team_id')->pluck('shared_with_team_id');
        $folderTeam = $document->folder_id ? DB::table('folders')->where('id', $document->folder_id)->value('team_id') : null;
        if ($folderTeam) {
            $teamIds->push($folderTeam);
        }

        $candidates = User::query()
            ->where(fn (Builder $w) => $w
                ->where('id', $document->owner_id)
                ->orWhereIn('id', DB::table('document_shares')->select('shared_with_user_id')->where('document_id', $document->id)->whereNotNull('shared_with_user_id'))
                ->orWhereIn('id', DB::table('team_user')->select('user_id')->whereIn('team_id', $teamIds))
                ->orWhereIn('id', DB::table('organization_users')->select('user_id')->where('organization_id', $document->organization_id)->whereIn('role', ['owner', 'admin'])))
            ->when($q !== '', fn (Builder $w) => $w->where(fn (Builder $s) => $s->where('name', 'like', "%{$q}%")->orWhere('email', 'like', "%{$q}%")))
            ->limit(20)
            ->get(['id', 'name', 'email', 'status']);

        return ApiResponse::success($candidates
            ->filter(fn (User $u) => $access->can($u, $document, DocumentPermission::View))
            ->map(fn (User $u) => $u->only(['id', 'name', 'email']))
            ->values());
    }

    private function payload(DocumentComment $c, User $viewer, Document $document, bool $canComment): array
    {
        $canModerate = $viewer->can('delete', $document);

        return [
            'id' => $c->id,
            'body' => $c->body,
            'page_number' => $c->page_number,
            'x' => $c->x,
            'y' => $c->y,
            'user' => $c->user?->only(['id', 'name', 'email']),
            'resolved' => $c->resolved_at !== null,
            'resolved_at' => $c->resolved_at?->toIso8601String(),
            'resolved_by' => $c->resolver?->only(['id', 'name']),
            'created_at' => $c->created_at?->toIso8601String(),
            'edited' => $c->updated_at && $c->created_at && $c->updated_at->gt($c->created_at->addSeconds(2)),
            'can_edit' => $c->user_id === $viewer->id,
            'can_delete' => $c->user_id === $viewer->id || $canModerate,
            'can_reply' => $canComment,
            'replies' => $c->replies->map(fn (CommentReply $r) => [
                'id' => $r->id,
                'body' => $r->body,
                'user' => $r->user?->only(['id', 'name', 'email']),
                'created_at' => $r->created_at?->toIso8601String(),
                'can_delete' => $r->user_id === $viewer->id || $canModerate,
            ])->values(),
        ];
    }
}
