<?php

namespace App\Http\Controllers\Api\V1\Documents;

use App\Http\Controllers\Controller;
use App\Models\Tag;
use App\Services\Tenancy\CurrentOrganization;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TagController extends Controller
{
    public function index(Request $request, CurrentOrganization $current): JsonResponse
    {
        $organization = $current->for($request->user());

        $tags = Tag::query()
            ->where('organization_id', $organization->id)
            ->withCount('documents')
            ->orderBy('name')
            ->get(['id', 'name', 'color']);

        return ApiResponse::success($tags->map(fn (Tag $t) => [
            'id' => $t->id, 'name' => $t->name, 'color' => $t->color, 'documents_count' => $t->documents_count,
        ]));
    }
}
