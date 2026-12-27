<?php

namespace App\Domains\Admin\Http\Controllers;

use App\Domains\Admin\Services\ApprovalService;
use App\Domains\Employer\Enums\JobPostStatus;
use App\Domains\Employer\Models\EmployerProfile;
use App\Domains\Employer\Models\JobPost;
use App\Domains\Shared\Http\Controllers\Controller;
use App\Domains\Shared\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Stream D - admin approval management (Module 12) and the Stream D DoD: an admin
 * approves a pending EMPLOYER and a pending JOB.
 *
 * The employer_profiles and job_posts tables are owned by Stream C; this
 * controller only writes ROWS through Stream C's Eloquent models (never their
 * schema, §3) and records each decision to the admin_actions audit log. It is a
 * deliberate, audited admin surface distinct from Stream C's own self-service
 * transitions.
 */
class ApprovalController extends Controller
{
    /** Days a freshly-approved job stays live before auto-expiry (mirrors Stream C). */
    public function __construct(private readonly ApprovalService $approvals) {}

    // ── Employers ────────────────────────────────────────────────────────────

    /** GET /api/admin/employers?status=pending - employer approval worklist. */
    public function employers(Request $request): JsonResponse
    {
        $query = EmployerProfile::latest();

        if ($status = $request->query('status')) {
            $query->where('verification_status', $status);
        }

        $profiles = $query->paginate(min((int) $request->query('per_page', 20), 100));

        return ApiResponse::paginated($profiles, $profiles->items());
    }

    /** POST /api/admin/employers/{employerProfile}/approve - grant the verified badge. */
    public function approveEmployer(Request $request, EmployerProfile $employerProfile): JsonResponse
    {
        $this->approvals->approveEmployer($request->user(), $employerProfile);

        return ApiResponse::success([
            'id' => $employerProfile->id,
            'verification_status' => $employerProfile->verification_status->value,
            'verified_at' => $employerProfile->verified_at?->toISOString(),
        ]);
    }

    /** POST /api/admin/employers/{employerProfile}/reject - deny verification. */
    public function rejectEmployer(Request $request, EmployerProfile $employerProfile): JsonResponse
    {
        $this->approvals->rejectEmployer($request->user(), $employerProfile);

        return ApiResponse::success([
            'id' => $employerProfile->id,
            'verification_status' => $employerProfile->verification_status->value,
        ]);
    }

    // ── Jobs ─────────────────────────────────────────────────────────────────

    /** GET /api/admin/jobs?status=pending - direct-post approval worklist. */
    public function jobs(Request $request): JsonResponse
    {
        $status = $request->query('status', JobPostStatus::Pending->value);

        $posts = JobPost::with('employerProfile')
            ->where('status', $status)
            ->latest()
            ->paginate(min((int) $request->query('per_page', 20), 100));

        // Raw post plus the employer a reviewer needs to judge it by.
        $items = collect($posts->items())->map(fn (JobPost $post) => array_merge(
            $post->withoutRelations()->toArray(),
            ['employer' => $post->employerProfile ? [
                'id' => $post->employerProfile->id,
                'company_name' => $post->employerProfile->company_name,
                'website' => $post->employerProfile->website,
                'contact_email' => $post->employerProfile->contact_email,
                'verification_status' => $post->employerProfile->verification_status->value,
            ] : null],
        ))->all();

        return ApiResponse::paginated($posts, $items);
    }

    /** POST /api/admin/jobs/{jobPost}/approve - pending → live. */
    public function approveJob(Request $request, JobPost $jobPost): JsonResponse
    {
        $this->approvals->approveJob($request->user(), $jobPost);

        return ApiResponse::success([
            'id' => $jobPost->id,
            'status' => $jobPost->status->value,
            'approved_at' => $jobPost->approved_at?->toISOString(),
        ]);
    }

    /** POST /api/admin/jobs/{jobPost}/reject - pending → draft. */
    public function rejectJob(Request $request, JobPost $jobPost): JsonResponse
    {
        $this->approvals->rejectJob($request->user(), $jobPost);

        return ApiResponse::success([
            'id' => $jobPost->id,
            'status' => $jobPost->status->value,
        ]);
    }
}
