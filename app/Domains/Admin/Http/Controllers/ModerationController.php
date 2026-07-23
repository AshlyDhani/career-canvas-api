<?php

namespace App\Domains\Admin\Http\Controllers;

use App\Domains\Admin\Enums\ModerationStatus;
use App\Domains\Admin\Http\Requests\ResolveModerationRequest;
use App\Domains\Admin\Http\Resources\ModerationItemResource;
use App\Domains\Admin\Models\ModerationItem;
use App\Domains\Admin\Services\AdminAudit;
use App\Domains\Shared\Http\Controllers\Controller;
use App\Domains\Shared\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Stream D — the moderation queue (Module 12). Admins list pending items and
 * resolve them (approve/reject). Resolving records the decision; any mutation of
 * the underlying subject is done through that subject's owner endpoints
 * (ApprovalController, JobReportController) so ownership stays clean.
 */
class ModerationController extends Controller
{
    public function __construct(private readonly AdminAudit $audit) {}

    /** GET /api/admin/moderation?status=pending&type= — the queue. */
    public function index(Request $request): JsonResponse
    {
        $query = ModerationItem::orderByDesc('priority')->latest();

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        if ($type = $request->query('type')) {
            $query->where('type', $type);
        }

        $items = $query->paginate(min((int) $request->query('per_page', 20), 100));

        return ApiResponse::paginated($items, ModerationItemResource::collection($items));
    }

    /** POST /api/admin/moderation/{moderationItem}/resolve — approve or reject. */
    public function resolve(ResolveModerationRequest $request, ModerationItem $moderationItem): JsonResponse
    {
        if ($moderationItem->status !== ModerationStatus::Pending) {
            return ApiResponse::error('INVALID_STATE', 'This item has already been resolved.', status: 422);
        }

        $approved = $request->validated()['decision'] === 'approve';

        $moderationItem->update([
            'status' => $approved ? ModerationStatus::Approved->value : ModerationStatus::Rejected->value,
            'notes' => $request->validated()['notes'] ?? null,
            'resolved_by_user_id' => $request->user()->id,
            'resolved_at' => now(),
        ]);

        $this->audit->record($request->user(), 'resolve_moderation', $moderationItem, metadata: [
            'decision' => $approved ? 'approve' : 'reject',
            'subject_type' => $moderationItem->subject_type,
            'subject_id' => $moderationItem->subject_id,
        ]);

        return ApiResponse::success(new ModerationItemResource($moderationItem->fresh()));
    }
}
