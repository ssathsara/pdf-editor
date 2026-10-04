<?php

namespace App\Http\Controllers\Api\V1\Account;

use App\Http\Controllers\Controller;
use App\Services\Notifications\NotificationPreferences;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $items = $user->notifications()->latest()->limit(50)->get();

        return ApiResponse::success(
            $items->map(fn ($n) => ['id' => $n->id, 'data' => $n->data, 'read_at' => $n->read_at?->toIso8601String(), 'created_at' => $n->created_at?->toIso8601String()]),
            meta: ['unread' => $user->unreadNotifications()->count()],
        );
    }

    public function markRead(Request $request): JsonResponse
    {
        $data = $request->validate(['ids' => ['sometimes', 'array'], 'ids.*' => ['string']]);
        $query = $request->user()->unreadNotifications();
        if (! empty($data['ids'])) {
            $query->whereIn('id', $data['ids']);
        }
        $query->update(['read_at' => now()]);

        return ApiResponse::success();
    }

    public function preferences(Request $request, NotificationPreferences $preferences): JsonResponse
    {
        return ApiResponse::success($preferences->all($request->user()));
    }

    public function updatePreferences(Request $request, NotificationPreferences $preferences): JsonResponse
    {
        $data = $request->validate([
            'preferences' => ['required', 'array'],
            'preferences.*.email' => ['boolean'],
            'preferences.*.in_app' => ['boolean'],
        ]);
        $preferences->update($request->user(), $data['preferences']);

        return ApiResponse::success($preferences->all($request->user()), __('app.saved'));
    }
}
