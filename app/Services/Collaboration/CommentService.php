<?php

namespace App\Services\Collaboration;

use App\Enums\DocumentPermission;
use App\Events\CommentCreated;
use App\Models\CommentMention;
use App\Models\CommentReply;
use App\Models\Document;
use App\Models\DocumentComment;
use App\Models\User;
use App\Notifications\CommentNotification;
use App\Services\Access\DocumentAccessService;
use App\Services\Activity\ActivityLogger;
use Illuminate\Support\Facades\DB;

/**
 * Comment threads anchored to pages/coordinates. Mentions use the token
 * format @[Display Name](userId). Only people who can already view the
 * document are notified — a mention never grants access.
 */
class CommentService
{
    private const MENTION = '/@\[([^\]]{1,80})\]\(([0-9A-Za-z]{26})\)/';

    public function __construct(
        private readonly DocumentAccessService $access,
        private readonly ActivityLogger $activity,
    ) {}

    /** @param array{body: string, page_number?: ?int, x?: ?float, y?: ?float} $data */
    public function create(Document $document, User $author, array $data): DocumentComment
    {
        $comment = DB::transaction(function () use ($document, $author, $data) {
            $comment = DocumentComment::create([
                'document_id' => $document->id,
                'document_version_id' => $document->current_version_id,
                'user_id' => $author->id,
                'page_number' => $data['page_number'] ?? null,
                'x' => $data['x'] ?? null,
                'y' => $data['y'] ?? null,
                'body' => trim($data['body']),
            ]);
            $this->storeMentions($document, $comment, null, $author, $comment->body);

            return $comment;
        });

        $this->activity->document('comment.created', $document, $author, ['comment_id' => $comment->id, 'page' => $comment->page_number]);
        event(new CommentCreated($document, $comment, $author));

        // Tell the owner about new threads (mention notifications cover mentioned people).
        if ($document->owner_id !== $author->id && ! $comment->mentions()->where('user_id', $document->owner_id)->exists()) {
            $document->owner?->notify(new CommentNotification($document, $author, $comment->body, 'comment_created', $comment->page_number));
        }

        return $comment;
    }

    public function reply(DocumentComment $comment, User $author, string $body): CommentReply
    {
        $document = $comment->document;
        $reply = DB::transaction(function () use ($comment, $author, $body, $document) {
            $reply = CommentReply::create(['comment_id' => $comment->id, 'user_id' => $author->id, 'body' => trim($body)]);
            $this->storeMentions($document, $comment, $reply, $author, $reply->body);
            if ($comment->resolved_at) {
                $comment->forceFill(['resolved_at' => null, 'resolved_by' => null])->save(); // a reply reopens the thread
            }

            return $reply;
        });

        $this->activity->document('comment.replied', $document, $author, ['comment_id' => $comment->id]);

        // Notify the thread author and earlier participants (except the replier and mentioned people).
        $mentioned = CommentMention::query()->where('reply_id', $reply->id)->pluck('user_id')->all();
        $participants = CommentReply::query()->where('comment_id', $comment->id)->pluck('user_id')->push($comment->user_id)->unique()
            ->reject(fn ($id) => $id === $author->id || in_array($id, $mentioned, true));
        User::query()->whereIn('id', $participants)->get()
            ->filter(fn (User $u) => $this->access->can($u, $document, DocumentPermission::View))
            ->each(fn (User $u) => $u->notify(new CommentNotification($document, $author, $reply->body, 'comment_replied', $comment->page_number)));

        return $reply;
    }

    public function setResolved(DocumentComment $comment, User $user, bool $resolved): void
    {
        $comment->forceFill(['resolved_at' => $resolved ? now() : null, 'resolved_by' => $resolved ? $user->id : null])->save();
        $this->activity->document($resolved ? 'comment.resolved' : 'comment.reopened', $comment->document, $user, ['comment_id' => $comment->id]);
    }

    /** Plain text with mention tokens rendered as "@Name" (for emails and previews). */
    public static function plain(string $body): string
    {
        return preg_replace(self::MENTION, '@$1', $body) ?? $body;
    }

    private function storeMentions(Document $document, DocumentComment $comment, ?CommentReply $reply, User $author, string $body): void
    {
        preg_match_all(self::MENTION, $body, $matches);
        $ids = array_values(array_unique(array_diff($matches[2] ?? [], [$author->id])));
        if ($ids === []) {
            return;
        }

        foreach (User::query()->whereIn('id', $ids)->get() as $user) {
            if (! $this->access->can($user, $document, DocumentPermission::View)) {
                continue; // mentions never grant access
            }
            CommentMention::create(['comment_id' => $comment->id, 'reply_id' => $reply?->id, 'user_id' => $user->id]);
            $user->notify(new CommentNotification($document, $author, $body, 'mention_received', $comment->page_number));
        }
    }
}
