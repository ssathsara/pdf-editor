<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\DocumentResource;
use App\Models\DocumentActivityLog;
use App\Models\DocumentComment;
use App\Repositories\DocumentRepository;
use App\Services\Access\DocumentAccessService;
use App\Services\Billing\EntitlementService;
use App\Services\Billing\Limit;
use App\Services\Tenancy\CurrentOrganization;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** One aggregate call for the dashboard; every number is a real query. */
class DashboardController extends Controller
{
    public function __invoke(
        Request $request,
        CurrentOrganization $current,
        DocumentRepository $documents,
        DocumentAccessService $access,
        EntitlementService $entitlements,
    ): JsonResponse {
        $user = $request->user();
        $organization = $current->for($user);

        $pendingSignatures = DB::table('signature_request_signers')
            ->join('signature_requests', 'signature_requests.id', '=', 'signature_request_signers.signature_request_id')
            ->where(fn ($q) => $q->where('signature_request_signers.user_id', $user->id)->orWhere('signature_request_signers.email', $user->email))
            ->whereIn('signature_request_signers.status', ['notified', 'viewed'])
            ->whereIn('signature_requests.status', ['sent', 'in_progress'])
            ->select(['signature_requests.id', 'signature_requests.title', 'signature_requests.document_id', 'signature_requests.expires_at', 'signature_request_signers.id as signer_id'])
            ->orderBy('signature_requests.sent_at')
            ->limit(10)
            ->get();

        $pendingApprovals = DB::table('workflow_run_steps')
            ->join('workflow_runs', 'workflow_runs.id', '=', 'workflow_run_steps.workflow_run_id')
            ->join('workflow_steps', 'workflow_steps.id', '=', 'workflow_run_steps.workflow_step_id')
            ->join('documents', 'documents.id', '=', 'workflow_runs.document_id')
            ->where('workflow_run_steps.assignee_user_id', $user->id)
            ->where('workflow_run_steps.status', 'pending')
            ->select(['workflow_run_steps.id', 'workflow_steps.name as step', 'workflow_steps.type', 'documents.id as document_id', 'documents.title', 'workflow_run_steps.due_at'])
            ->limit(10)
            ->get();

        $recentActivity = DocumentActivityLog::query()
            ->where('organization_id', $organization->id)
            ->where(fn ($q) => $q->where('user_id', $user->id)
                ->orWhereIn('document_id', fn ($s) => $s->from('documents')->select('id')->where('owner_id', $user->id)))
            ->with(['user:id,name', 'document:id,title'])
            ->latest('created_at')
            ->limit(15)
            ->get()
            ->map(fn (DocumentActivityLog $log) => [
                'id' => $log->id,
                'event' => $log->event,
                'user' => $log->user?->only(['id', 'name']),
                'document' => $log->document ? ['id' => $log->document->id, 'title' => $log->document->title] : null,
                'via_share_link' => $log->share_link_id !== null,
                'created_at' => $log->created_at?->toIso8601String(),
            ]);

        $recentComments = DocumentComment::query()
            ->whereIn('document_id', $access->viewableQuery($user)->select('documents.id'))
            ->where('user_id', '!=', $user->id)
            ->with(['user:id,name', 'document:id,title'])
            ->latest()
            ->limit(5)
            ->get()
            ->map(fn (DocumentComment $c) => [
                'id' => $c->id,
                'body' => mb_substr($c->body, 0, 200),
                'page_number' => $c->page_number,
                'user' => $c->user?->only(['id', 'name']),
                'document' => $c->document?->only(['id', 'title']),
                'created_at' => $c->created_at?->toIso8601String(),
            ]);

        $recentSignatureRequests = DB::table('signature_requests')
            ->where('sender_id', $user->id)
            ->orderByDesc('updated_at')
            ->limit(5)
            ->get(['id', 'title', 'status', 'document_id', 'updated_at']);

        $recent = $documents->list($user, $organization, ['scope' => 'recent', 'per_page' => 6]);
        $shared = $documents->list($user, $organization, ['scope' => 'shared', 'per_page' => 6, 'sort' => 'updated_at']);

        return ApiResponse::success([
            'stats' => [
                'total_documents' => DB::table('documents')->where('organization_id', $organization->id)->where('owner_id', $user->id)->whereNull('deleted_at')->count(),
                'storage' => ['used' => $entitlements->used($organization, Limit::Storage), 'limit' => $entitlements->limit($organization, Limit::Storage)],
                'documents_shared' => DB::table('document_shares')->where('shared_by', $user->id)->distinct()->count('document_id')
                    + DB::table('share_links')->where('created_by', $user->id)->whereNull('revoked_at')->distinct()->count('document_id'),
                'pending_signatures' => $pendingSignatures->count(),
                'pending_approvals' => $pendingApprovals->count(),
                'ai_usage' => ['used' => $entitlements->used($organization, Limit::AiRequests), 'limit' => $entitlements->limit($organization, Limit::AiRequests)],
            ],
            'recent_documents' => DocumentResource::collection($recent->getCollection())->resolve($request),
            'recently_shared' => DocumentResource::collection($shared->getCollection())->resolve($request),
            'pending_actions' => [
                'signatures' => $pendingSignatures,
                'approvals' => $pendingApprovals,
            ],
            'recent_signature_requests' => $recentSignatureRequests,
            'recent_comments' => $recentComments,
            'recent_activity' => $recentActivity,
        ]);
    }
}
