<?php

use App\Http\Controllers\Api\V1\Account\MeController;
use App\Http\Controllers\Api\V1\Account\SignatureController;
use App\Http\Controllers\Api\V1\Documents\EditorController;
use App\Http\Controllers\Api\V1\Documents\VersionController;
use App\Http\Controllers\Api\V1\JobController;
use App\Http\Controllers\Api\V1\Account\NotificationController;
use App\Http\Controllers\Api\V1\Sharing\SharingController;
use App\Http\Controllers\Api\V1\Collaboration\CommentController;
use App\Http\Controllers\Api\V1\Organizations\MemberController;
use App\Http\Controllers\Api\V1\Organizations\TeamController;
use App\Http\Controllers\Api\V1\Tools\ToolController;
use App\Http\Controllers\Api\V1\Auth\AuthController;
use App\Http\Controllers\Api\V1\CapabilitiesController;
use App\Http\Controllers\Api\V1\DashboardController;
use App\Http\Controllers\Api\V1\Documents\DocumentController;
use App\Http\Controllers\Api\V1\Documents\DocumentFileController;
use App\Http\Controllers\Api\V1\Documents\FolderController;
use App\Http\Controllers\Api\V1\Documents\SearchController;
use App\Http\Controllers\Api\V1\Documents\TagController;
use App\Http\Controllers\Api\V1\Documents\UploadController;
use App\Http\Controllers\Api\V1\Organizations\OrganizationController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API v1  (prefix: /api/v1 — see bootstrap/app.php)
|--------------------------------------------------------------------------
| SPA requests authenticate with the Sanctum session cookie; integrations
| use API keys (Bearer dsk_…). Every route returns the ApiResponse envelope.
*/

Route::prefix('auth')->group(function () {
    Route::middleware('throttle:auth')->group(function () {
        Route::post('register', [AuthController::class, 'register'])->middleware('guest:web');
        Route::post('login', [AuthController::class, 'login']);
        Route::post('forgot-password', [AuthController::class, 'forgotPassword']);
        Route::post('reset-password', [AuthController::class, 'resetPassword']);
    });
    Route::get('verify-email/{id}/{hash}', [AuthController::class, 'verifyEmail'])
        ->middleware(['signed', 'throttle:6,1'])->name('verification.verify');
    Route::middleware('auth:sanctum')->group(function () {
        Route::post('logout', [AuthController::class, 'logout']);
        Route::post('email/verification-notification', [AuthController::class, 'resendVerification'])
            ->middleware('throttle:6,1')->name('verification.send');
    });
});

Route::middleware(['auth:sanctum', 'active', 'throttle:api'])->group(function () {
    // ---- Account -----------------------------------------------------------
    Route::prefix('me')->controller(MeController::class)->group(function () {
        Route::get('/', 'show');
        Route::put('profile', 'updateProfile');
        Route::put('password', 'updatePassword');
        Route::put('preferences', 'updatePreferences');
        Route::post('onboarding', 'onboarding');
        Route::post('confirm-password', 'confirmPassword')->middleware('throttle:auth');
        Route::get('sessions', 'sessions');
        Route::delete('sessions/{sessionHash}', 'destroySession');
        Route::get('login-history', 'loginHistory');
    });

    Route::get('capabilities', CapabilitiesController::class);
    Route::get('dashboard', DashboardController::class);
    Route::get('search', SearchController::class);

    // ---- Documents -----------------------------------------------------------
    Route::middleware('throttle:uploads')->group(function () {
        Route::post('documents', [UploadController::class, 'store']);
        Route::post('uploads', [UploadController::class, 'initChunked']);
        Route::post('uploads/{upload}/chunks/{index}', [UploadController::class, 'chunk'])->whereNumber('index');
        Route::post('uploads/{upload}/complete', [UploadController::class, 'complete']);
    });

    Route::get('documents', [DocumentController::class, 'index']);
    Route::post('documents/{document}/restore', [DocumentController::class, 'restore']);
    Route::delete('documents/{document}/force', [DocumentController::class, 'forceDestroy']);
    Route::prefix('documents/{document}')->group(function () {
        Route::get('/', [DocumentController::class, 'show']);
        Route::put('/', [DocumentController::class, 'update']);
        Route::delete('/', [DocumentController::class, 'destroy']);
        Route::post('duplicate', [DocumentController::class, 'duplicate']);
        Route::match(['post', 'delete'], 'favorite', [DocumentController::class, 'favorite']);
        Route::match(['post', 'delete'], 'archive', [DocumentController::class, 'archive']);
        Route::put('tags', [DocumentController::class, 'syncTags']);
        Route::get('activity', [DocumentController::class, 'activity']);
        Route::get('file', [DocumentFileController::class, 'file']);
        Route::get('pages', [DocumentFileController::class, 'pages']);
        Route::get('pages/{page}/thumbnail', [DocumentFileController::class, 'thumbnail'])->whereNumber('page');

        // Editor (Phase 4)
        Route::get('editor-state', [EditorController::class, 'show']);
        Route::put('editor-state', [EditorController::class, 'update']);
        Route::post('assets', [EditorController::class, 'storeAsset'])->middleware('throttle:uploads');
        Route::get('assets/{asset}', [EditorController::class, 'showAsset']);
        Route::get('versions', [VersionController::class, 'index']);
        Route::post('versions', [VersionController::class, 'store']);
        Route::post('versions/{version}/restore', [VersionController::class, 'restore']);
        Route::post('pages/operations', [VersionController::class, 'pageOperations']);

        // Sharing (Phase 6)
        Route::get('shares', [SharingController::class, 'index']);
        Route::post('shares', [SharingController::class, 'store']);
        Route::put('shares/{share}', [SharingController::class, 'update']);
        Route::delete('shares/{share}', [SharingController::class, 'destroy']);
        Route::post('share-links', [SharingController::class, 'storeLink']);
        Route::delete('share-links/{link}', [SharingController::class, 'destroyLink']);
        Route::post('email', [SharingController::class, 'email'])->middleware('throttle:uploads');
        Route::get('emails', [SharingController::class, 'emailLog']);

        // Collaboration (Phase 7)
        Route::get('comments', [CommentController::class, 'index']);
        Route::post('comments', [CommentController::class, 'store'])->middleware('throttle:uploads');
        Route::get('people', [CommentController::class, 'people']);
    });

    Route::put('comments/{comment}', [CommentController::class, 'update']);
    Route::delete('comments/{comment}', [CommentController::class, 'destroy']);
    Route::match(['post', 'delete'], 'comments/{comment}/resolve', [CommentController::class, 'resolve']);
    Route::post('comments/{comment}/replies', [CommentController::class, 'reply']);
    Route::delete('replies/{reply}', [CommentController::class, 'destroyReply']);

    Route::get('teams', [TeamController::class, 'index']);
    Route::post('teams', [TeamController::class, 'store']);
    Route::get('teams/{team}', [TeamController::class, 'show']);
    Route::put('teams/{team}', [TeamController::class, 'update']);
    Route::delete('teams/{team}', [TeamController::class, 'destroy']);
    Route::post('teams/{team}/members', [TeamController::class, 'addMember']);
    Route::put('teams/{team}/members/{user}', [TeamController::class, 'updateMember']);
    Route::delete('teams/{team}/members/{user}', [TeamController::class, 'removeMember']);
    Route::put('teams/{team}/folders/{folder}', [TeamController::class, 'assignFolder']);

    Route::get('organizations/{organization}/members', [MemberController::class, 'index']);
    Route::post('organizations/{organization}/invitations', [MemberController::class, 'invite'])->middleware('throttle:uploads');
    Route::delete('organizations/{organization}/invitations/{invitation}', [MemberController::class, 'revokeInvitation']);
    Route::put('organizations/{organization}/members/{member}', [MemberController::class, 'update']);
    Route::delete('organizations/{organization}/members/{member}', [MemberController::class, 'destroy']);
    Route::post('invitations/{token}/accept', [MemberController::class, 'accept'])->middleware('throttle:auth');

    Route::get('notifications', [NotificationController::class, 'index']);
    Route::post('notifications/read', [NotificationController::class, 'markRead']);
    Route::get('me/notification-preferences', [NotificationController::class, 'preferences']);
    Route::put('me/notification-preferences', [NotificationController::class, 'updatePreferences']);

    Route::get('jobs/{job}', [JobController::class, 'show']);
    Route::get('jobs/{job}/download', [JobController::class, 'download']);

    // ---- PDF tools (Phase 5) -------------------------------------------------
    Route::post('tools/{operation}', ToolController::class)->middleware('throttle:uploads')
        ->whereIn('operation', ['merge', 'split', 'extract', 'rotate', 'crop', 'compress', 'watermark', 'protect', 'redact', 'images_to_pdf', 'convert']);

    Route::get('me/signatures', [SignatureController::class, 'index']);
    Route::post('me/signatures', [SignatureController::class, 'store']);
    Route::get('me/signatures/{signature}/image', [SignatureController::class, 'image']);
    Route::delete('me/signatures/{signature}', [SignatureController::class, 'destroy']);

    Route::apiResource('folders', FolderController::class);
    Route::get('tags', [TagController::class, 'index']);

    // ---- Organizations -------------------------------------------------------
    Route::get('organizations', [OrganizationController::class, 'index']);
    Route::post('organizations', [OrganizationController::class, 'store']);
    Route::get('organizations/{organization}', [OrganizationController::class, 'show']);
    Route::put('organizations/{organization}', [OrganizationController::class, 'update']);
    Route::post('organizations/{organization}/switch', [OrganizationController::class, 'switch']);
});
