<?php

namespace App\Domains\Admin\Http\Controllers;

use App\Domains\Admin\Enums\ModerationType;
use App\Domains\Admin\Enums\ReportStatus;
use App\Domains\Admin\Http\Requests\ReviewJobReportRequest;
use App\Domains\Admin\Http\Requests\StoreJobReportRequest;
use App\Domains\Admin\Http\Resources\JobReportResource;
use App\Domains\Admin\Models\JobReport;
use App\Domains\Admin\Models\ModerationItem;
use App\Domains\Admin\Services\AdminAudit;
use App\Domains\Shared\Http\Controllers\Controller;
use App\Domains\Shared\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Stream D — Trust & Safety report-a-job (Module 13). Anyone can file a report;
 * each one also enqueues a moderation_queue item so it surfaces in the admin
 * queue. Admins list and resolve reports.
 */
class JobReportController extends Controller
{
    public function __construct(private readonly AdminAudit $audit) {}

    /** POST /api/job-reports — public/authenticated report of a suspicious job. */
    public function store(StoreJobReportRequest $request): JsonResponse
    {
        $data = $request->validated();

        $report = JobReport::create([
            'reporter_user_id' => $request->user()?->id,
            'job_type' => $data['job_type'],
            'job_id' => $data['job_id'],
            'reason' => $data['reason'],
            'details' => $data['details'] ?? null,
            'status' => ReportStatus::Pending->value,
        ]);

        // Surface it in the moderation queue for admin attention.
        ModerationItem::create([
            'type' => ModerationType::JobReport->value,
            'subject_type' => 'job_report',
            'subject_id' => $report->id,
            'reason' => $report->reason->value,
            'reported_by_user_id' => $request->user()?->id,
            'priority' => $report->reason->value === 'scam' ? 2 : 1,
        ]);

        return ApiResponse::success(new JobReportResource($report), status: 201);
    }

    /** GET /api/admin/job-reports?status=pending — the report worklist. */
    public function index(Request $request): JsonResponse
    {
        $query = JobReport::latest();

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        $reports = $query->paginate(min((int) $request->query('per_page', 20), 100));

        return ApiResponse::paginated($reports, JobReportResource::collection($reports));
    }

    /** POST /api/admin/job-reports/{jobReport}/review — action or dismiss. */
    public function review(ReviewJobReportRequest $request, JobReport $jobReport): JsonResponse
    {
        $actioned = $request->validated()['decision'] === 'action';

        $jobReport->update([
            'status' => $actioned ? ReportStatus::Actioned->value : ReportStatus::Dismissed->value,
            'reviewed_by_user_id' => $request->user()->id,
            'reviewed_at' => now(),
        ]);

        $this->audit->record(
            $request->user(),
            $actioned ? 'action_job_report' : 'dismiss_job_report',
            $jobReport,
            $request->validated()['note'] ?? null,
        );

        return ApiResponse::success(new JobReportResource($jobReport->fresh()));
    }
}
