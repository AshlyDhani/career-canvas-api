<?php

namespace App\Domains\Employer\Http\Controllers;

use App\Domains\Employer\Enums\JobPostStatus;
use App\Domains\Employer\Http\Controllers\Concerns\InteractsWithEmployer;
use App\Domains\Employer\Http\Requests\StoreJobPostRequest;
use App\Domains\Employer\Http\Requests\UpdateJobPostRequest;
use App\Domains\Employer\Http\Resources\JobPostResource;
use App\Domains\Employer\Models\JobPost;
use App\Domains\Shared\Http\Controllers\Controller;
use App\Domains\Shared\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Stream C — direct employer job posts (draft → pending → live → closed/expired).
 * Admin approval transitions (approve/reject) are guarded by the admin role in
 * routes/employer.php.
 */
class JobPostController extends Controller
{
    use InteractsWithEmployer;

    /** Default lifetime of an approved post before it auto-expires. */
    private const LIVE_DAYS = 30;

    /** GET /api/employer/job-posts — the employer's own posts. */
    public function index(Request $request): JsonResponse
    {
        $profile = $this->employerProfile($request);

        $query = JobPost::where('employer_profile_id', $profile->id)
            ->withCount('applications')
            ->latest();

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        $perPage = min((int) $request->query('per_page', 15), 50);
        $posts = $query->paginate($perPage);

        return ApiResponse::paginated($posts, JobPostResource::collection($posts));
    }

    /** POST /api/employer/job-posts — create a draft. */
    public function store(StoreJobPostRequest $request): JsonResponse
    {
        $profile = $this->employerProfile($request);

        $data = $request->validated();
        $data['employer_profile_id'] = $profile->id;
        $data['slug'] = $this->uniqueSlug($data['title']);
        $data['status'] = JobPostStatus::Draft->value; // never trust a client-set status
        $data['is_featured'] = false;

        $post = JobPost::create($data);

        return ApiResponse::success(new JobPostResource($post), status: 201);
    }

    /** GET /api/employer/job-posts/{jobPost} */
    public function show(Request $request, JobPost $jobPost): JsonResponse
    {
        $this->authorizeOwner($request, $jobPost);
        $jobPost->loadCount('applications')->load('screeningQuestions');

        return ApiResponse::success(new JobPostResource($jobPost));
    }

    /** PATCH /api/employer/job-posts/{jobPost} */
    public function update(UpdateJobPostRequest $request, JobPost $jobPost): JsonResponse
    {
        $this->authorizeOwner($request, $jobPost);

        $jobPost->fill($request->validated());
        $jobPost->save();

        return ApiResponse::success(new JobPostResource($jobPost));
    }

    /** DELETE /api/employer/job-posts/{jobPost} — soft delete. */
    public function destroy(Request $request, JobPost $jobPost): JsonResponse
    {
        $this->authorizeOwner($request, $jobPost);
        $jobPost->delete();

        return ApiResponse::success(['message' => 'Job post deleted.']);
    }

    /** POST /api/employer/job-posts/{jobPost}/submit — draft → pending. */
    public function submit(Request $request, JobPost $jobPost): JsonResponse
    {
        $this->authorizeOwner($request, $jobPost);

        $jobPost->update(['status' => JobPostStatus::Pending->value]);

        return ApiResponse::success(new JobPostResource($jobPost));
    }

    /** POST /api/employer/job-posts/{jobPost}/close — any → closed. */
    public function close(Request $request, JobPost $jobPost): JsonResponse
    {
        $this->authorizeOwner($request, $jobPost);

        $jobPost->update(['status' => JobPostStatus::Closed->value]);

        return ApiResponse::success(new JobPostResource($jobPost));
    }

    /**
     * POST /api/employer/job-posts/{jobPost}/renew — extend an approved post's
     * window and set it live again; unapproved posts go back to pending.
     */
    public function renew(Request $request, JobPost $jobPost): JsonResponse
    {
        $this->authorizeOwner($request, $jobPost);

        $wasApproved = $jobPost->approved_at !== null;

        $jobPost->update([
            'status' => $wasApproved ? JobPostStatus::Live->value : JobPostStatus::Pending->value,
            'expires_at' => $wasApproved ? now()->addDays(self::LIVE_DAYS) : null,
            'published_at' => $wasApproved ? ($jobPost->published_at ?? now()) : $jobPost->published_at,
        ]);

        return ApiResponse::success(new JobPostResource($jobPost));
    }

    /**
     * POST /api/employer/job-posts/{jobPost}/approve — ADMIN only (see route
     * middleware). pending → live; stamps approval + publish + expiry.
     */
    public function approve(JobPost $jobPost): JsonResponse
    {
        $jobPost->update([
            'status' => JobPostStatus::Live->value,
            'approved_at' => now(),
            'published_at' => now(),
            'expires_at' => now()->addDays(self::LIVE_DAYS),
        ]);

        return ApiResponse::success(new JobPostResource($jobPost));
    }

    /** POST /api/employer/job-posts/{jobPost}/reject — ADMIN only. pending → draft. */
    public function reject(JobPost $jobPost): JsonResponse
    {
        $jobPost->update([
            'status' => JobPostStatus::Draft->value,
            'approved_at' => null,
        ]);

        return ApiResponse::success(new JobPostResource($jobPost));
    }

    private function authorizeOwner(Request $request, JobPost $jobPost): void
    {
        $this->assertOwned($jobPost->employer_profile_id, $this->employerProfile($request));
    }

    private function uniqueSlug(string $title): string
    {
        $base = Str::slug($title) ?: 'job';

        do {
            $slug = $base.'-'.Str::lower(Str::random(6));
        } while (JobPost::withTrashed()->where('slug', $slug)->exists());

        return $slug;
    }
}
