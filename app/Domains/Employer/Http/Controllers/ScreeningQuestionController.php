<?php

namespace App\Domains\Employer\Http\Controllers;

use App\Domains\Employer\Http\Controllers\Concerns\InteractsWithEmployer;
use App\Domains\Employer\Http\Requests\StoreScreeningQuestionRequest;
use App\Domains\Employer\Http\Resources\ScreeningQuestionResource;
use App\Domains\Employer\Models\JobPost;
use App\Domains\Employer\Models\ScreeningQuestion;
use App\Domains\Shared\Http\Controllers\Controller;
use App\Domains\Shared\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Stream C — per-job screening questions (owner-managed).
 */
class ScreeningQuestionController extends Controller
{
    use InteractsWithEmployer;

    /** GET /api/employer/job-posts/{jobPost}/screening-questions */
    public function index(Request $request, JobPost $jobPost): JsonResponse
    {
        $this->authorizeOwner($request, $jobPost);

        return ApiResponse::success(
            ScreeningQuestionResource::collection($jobPost->screeningQuestions()->get())
        );
    }

    /** POST /api/employer/job-posts/{jobPost}/screening-questions */
    public function store(StoreScreeningQuestionRequest $request, JobPost $jobPost): JsonResponse
    {
        $this->authorizeOwner($request, $jobPost);

        $data = $request->validated();
        $data['job_post_id'] = $jobPost->id;
        $data['is_required'] ??= false;
        $data['position'] ??= (int) $jobPost->screeningQuestions()->max('position') + 1;

        $question = ScreeningQuestion::create($data);

        return ApiResponse::success(new ScreeningQuestionResource($question), status: 201);
    }

    /** DELETE /api/employer/screening-questions/{screeningQuestion} */
    public function destroy(Request $request, ScreeningQuestion $screeningQuestion): JsonResponse
    {
        $this->authorizeOwner($request, $screeningQuestion->jobPost);
        $screeningQuestion->delete();

        return ApiResponse::success(['message' => 'Screening question deleted.']);
    }

    private function authorizeOwner(Request $request, JobPost $jobPost): void
    {
        $this->assertOwned($jobPost->employer_profile_id, $this->employerProfile($request));
    }
}
