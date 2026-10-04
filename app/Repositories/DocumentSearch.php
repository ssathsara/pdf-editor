<?php

namespace App\Repositories;

use App\Models\Document;
use App\Models\DocumentPage;
use App\Models\User;
use App\Services\Access\DocumentAccessService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Global search across title, filename, tags, folder, owner, metadata and
 * page text (native + OCR). Uses MySQL FULLTEXT when available and LIKE
 * elsewhere. Always constrained to documents the user can view.
 */
class DocumentSearch
{
    public function __construct(private readonly DocumentAccessService $access) {}

    /** @return array{documents: Collection<int, Document>, matches: array<string, array{pages: list<int>, snippet: ?string}>} */
    public function search(User $user, string $term, int $limit = 30): array
    {
        $term = trim(mb_substr($term, 0, 200));
        $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $term).'%';
        $mysql = DB::getDriverName() === 'mysql';

        $viewable = $this->access->viewableQuery($user)->select('documents.id');

        // Page-text hits (current versions only).
        $pageQuery = DocumentPage::query()
            ->join('documents', 'documents.id', '=', 'document_pages.document_id')
            ->whereColumn('document_pages.document_version_id', 'documents.current_version_id')
            ->whereIn('document_pages.document_id', $viewable)
            ->select(['document_pages.document_id', 'document_pages.page_number', 'document_pages.text']);
        $mysql && mb_strlen($term) >= 3
            ? $pageQuery->whereRaw('MATCH(document_pages.text) AGAINST (? IN NATURAL LANGUAGE MODE)', [$term])
            : $pageQuery->where('document_pages.text', 'like', $like);
        $pageHits = $pageQuery->limit(500)->get()->groupBy('document_id');

        $documents = $this->access->viewableQuery($user)
            ->select('documents.*')
            ->where(function (Builder $q) use ($like, $pageHits) {
                $q->where('documents.title', 'like', $like)
                    ->orWhere('documents.original_filename', 'like', $like)
                    ->orWhere('documents.metadata', 'like', $like)
                    ->orWhereHas('tags', fn (Builder $t) => $t->where('tags.name', 'like', $like))
                    ->orWhereHas('folder', fn (Builder $f) => $f->where('folders.name', 'like', $like))
                    ->orWhereHas('owner', fn (Builder $o) => $o->where('users.name', 'like', $like)->orWhere('users.email', 'like', $like))
                    ->orWhereIn('documents.id', $pageHits->keys()->all());
            })
            ->with(['owner:id,name,email', 'folder:id,name', 'tags:id,name,color', 'currentVersion'])
            ->orderByDesc('documents.updated_at')
            ->limit($limit)
            ->get();

        $permissions = $this->access->permissionsForMany($user, $documents);
        $documents->each(fn (Document $d) => $d->viewerPermissions = $permissions[$d->id]);

        $matches = [];
        foreach ($pageHits as $documentId => $pages) {
            $matches[$documentId] = [
                'pages' => $pages->pluck('page_number')->sort()->values()->all(),
                'snippet' => $this->snippet((string) $pages->first()->text, $term),
            ];
        }

        return ['documents' => $documents, 'matches' => $matches];
    }

    private function snippet(string $text, string $term): ?string
    {
        $pos = mb_stripos($text, $term);
        if ($pos === false) {
            return mb_substr(preg_replace('/\s+/u', ' ', $text), 0, 160) ?: null;
        }
        $start = max(0, $pos - 60);

        return ($start > 0 ? '…' : '').trim(preg_replace('/\s+/u', ' ', mb_substr($text, $start, 160 + mb_strlen($term)))).'…';
    }
}
