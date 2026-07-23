<?php

namespace App\Domains\Employer\Http\Controllers;

use App\Domains\Employer\Enums\ApplicationStatus;
use App\Domains\Employer\Enums\UnlockStatus;
use App\Domains\Employer\Http\Controllers\Concerns\InteractsWithEmployer;
use App\Domains\Employer\Http\Requests\ApplyToJobRequest;
use App\Domains\Employer\Http\Requests\UpdateApplicationStatusRequest;
use App\Domains\Employer\Http\Resources\ApplicationResource;
use App\Domains\Employer\Models\Application;
use App\Domains\Employer\Models\ContactUnlockRequest;
use App\Domains\Employer\Models\JobPost;
use App\Domains\Employer\Notifications\ApplicationStatusUpdated;
use App\Domains\Shared\Http\Controllers\Controller;
use App\Domains\Shared\Support\ApiResponse;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Stream C — applications. Employer inbox (New→Reviewed→Shortlisted→Rejected→
 * Hired) plus the candidate-facing apply/list actions against direct posts.
 *
 * Applicant contact is masked in every inbox response unless an accepted
 * contact-unlock exists (consent contract, BACKEND_PLAN §5).
 */
class ApplicationController extends Controller
{
    use InteractsWithEmployer;

    /** GET /api/employer/applications — inbox across the employer's posts. */
    public function index(Request $request): JsonResponse
    {
        $profile = $this->employerProfile($request);

        $query = Application::query()
            ->whereHas('jobPost', fn ($q) => $q->where('employer_profile_id', $profile->id))
            ->with('candidate')
            ->withCount('notes')
            ->latest('applied_at');

        if ($jobPostId = $request->query('job_post_id')) {
            $query->where('job_post_id', $jobPostId);
        }
        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        $perPage = min((int) $request->query('per_page', 15), 50);
        $applications = $query->paginate($perPage);

        $this->flagUnlockedContacts($applications->getCollection(), $profile->id);

        return ApiResponse::paginated($applications, ApplicationResource::collection($applications));
    }

    /** GET /api/employer/applications/{application} */
    public function show(Request $request, Application $application): JsonResponse
    {
        $profile = $this->employerProfile($request);
        $this->assertOwned($application->jobPost->employer_profile_id, $profile);

        $application->load(['candidate', 'notes.author']);
        $this->flagUnlockedContacts(new Collection([$application]), $profile->id);

        return ApiResponse::success(new ApplicationResource($application));
    }

    /** PATCH /api/employer/applications/{application}/status */
    public function updateStatus(UpdateApplicationStatusRequest $request, Application $application): JsonResponse
    {
        $profile = $this->employerProfile($request);
        $this->assertOwned($application->jobPost->employer_profile_id, $profile);

        $application->update(['status' => $request->validated()['status']]);

        // Notify the candidate their application moved (consent-free — no contact shared).
        $application->candidate->notify(new ApplicationStatusUpdated($application));

        $application->load('candidate');
        $this->flagUnlockedContacts(new Collection([$application]), $profile->id);

        return ApiResponse::success(new ApplicationResource($application));
    }

    /**
     * POST /api/job-posts/{jobPost}/apply — a candidate applies to a live post.
     */
    public function apply(ApplyToJobRequest $request, JobPost $jobPost): JsonResponse
    {
        if (! $jobPost->isPubliclyVisible()) {
            throw ValidationException::withMessages([
                'job_post' => ['This job post is not open for applications.'],
            ]);
        }

        $candidateId = $request->user()->id;

        if (Application::where('job_post_id', $jobPost->id)->where('candidate_user_id', $candidateId)->exists()) {
            throw ValidationException::withMessages([
                'job_post' => ['You have already applied to this job.'],
            ]);
        }

        $answers = $request->validated()['answers'] ?? [];
        $this->assertRequiredScreeningAnswered($jobPost, $answers);

        $application = Application::create([
            'job_post_id' => $jobPost->id,
            'candidate_user_id' => $candidateId,
            'status' => ApplicationStatus::New->value,
            'cover_letter' => $request->validated()['cover_letter'] ?? null,
            'answers' => $answers ?: null,
            'applied_at' => now(),
        ]);

        return ApiResponse::success(new ApplicationResource($application), status: 201);
    }

    /** GET /api/candidate/job-post-applications — the candidate's own applications. */
    public function myApplications(Request $request): JsonResponse
    {
        $query = Application::where('candidate_user_id', $request->user()->id)
            ->with('jobPost')
            ->latest('applied_at');

        $perPage = min((int) $request->query('per_page', 15), 50);
        $applications = $query->paginate($perPage);

        return ApiResponse::paginated($applications, ApplicationResource::collection($applications));
    }

    /**
     * Mark each application whose candidate has an accepted contact-unlock with
     * this employer, so ApplicationResource may reveal contact for those only.
     *
     * @param  Collection<int, Application>  $applications
     */
    private function flagUnlockedContacts(Collection $applications, int $employerProfileId): void
    {
        if ($applications->isEmpty()) {
            return;
        }

        $unlockedIds = ContactUnlockRequest::query()
            ->where('employer_profile_id', $employerProfileId)
            ->where('status', UnlockStatus::Accepted->value)
            ->whereIn('candidate_user_id', $applications->pluck('candidate_user_id')->unique())
            ->pluck('candidate_user_id')
            ->flip();

        $applications->each(function (Application $application) use ($unlockedIds) {
            $application->contact_unlocked = $unlockedIds->has($application->candidate_user_id);
        });
    }

    /**
     * @param  array<int|string, mixed>  $answers
     */
    private function assertRequiredScreeningAnswered(JobPost $jobPost, array $answers): void
    {
        $missing = $jobPost->screeningQuestions()
            ->where('is_required', true)
            ->get()
            ->filter(fn ($q) => ! array_key_exists((string) $q->id, $answers)
                && ! array_key_exists($q->id, $answers));

        if ($missing->isNotEmpty()) {
            throw ValidationException::withMessages([
                'answers' => ['All required screening questions must be answered.'],
            ]);
        }
    }
}
