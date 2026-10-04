<?php

namespace App\Http\Controllers\Api\V1\Documents;

use App\Http\Controllers\Controller;
use App\Http\Resources\DocumentResource;
use App\Repositories\DocumentSearch;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SearchController extends Controller
{
    public function __invoke(Request $request, DocumentSearch $search): JsonResponse
    {
        $data = $request->validate(['q' => ['required', 'string', 'min:2', 'max:200']]);

        $result = $search->search($request->user(), $data['q']);

        return ApiResponse::success($result['documents']->map(fn ($document) => [
            'document' => (new DocumentResource($document))->resolve($request),
            'match' => $result['matches'][$document->id] ?? null,
        ])->values());
    }
}
