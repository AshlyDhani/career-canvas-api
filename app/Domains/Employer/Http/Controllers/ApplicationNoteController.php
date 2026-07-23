<?php

namespace App\Domains\Employer\Http\Controllers;

use App\Domains\Employer\Http\Controllers\Concerns\InteractsWithEmployer;
use App\Domains\Employer\Http\Requests\StoreApplicationNoteRequest;
use App\Domains\Employer\Http\Resources\ApplicationNoteResource;
use App\Domains\Employer\Models\Application;
use App\Domains\Shared\Http\Controllers\Controller;
use App\Domains\Shared\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

/**
 * Stream C — private employer notes on an application.
 */
class ApplicationNoteController extends Controller
{
    use InteractsWithEmployer;

    /** POST /api/employer/applications/{application}/notes */
    public function store(StoreApplicationNoteRequest $request, Application $application): JsonResponse
    {
        $this->assertOwned($application->jobPost->employer_profile_id, $this->employerProfile($request));

        $note = $application->notes()->create([
            'author_user_id' => $request->user()->id,
            'body' => $request->validated()['body'],
        ]);

        $note->load('author');

        return ApiResponse::success(new ApplicationNoteResource($note), status: 201);
    }
}
