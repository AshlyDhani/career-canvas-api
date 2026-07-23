<?php

namespace App\Domains\Candidate\Http\Controllers;

use App\Domains\Candidate\Enums\CvVisibility;
use App\Domains\Candidate\Http\Requests\StoreCvRequest;
use App\Domains\Candidate\Http\Requests\UpdateCvRequest;
use App\Domains\Candidate\Http\Resources\CvResource;
use App\Domains\Candidate\Http\Resources\PublicCvResource;
use App\Domains\Candidate\Models\Cv;
use App\Domains\Candidate\Models\CvTemplate;
use App\Domains\Candidate\Services\CvPdfService;
use App\Domains\Shared\Http\Controllers\Controller;
use App\Domains\Shared\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * CV builder (Module 4): CRUD over a candidate's built CVs, plus a visibility-
 * aware public preview and an owner-only PDF download.
 */
class CvController extends Controller
{
    /**
     * GET /api/candidate/cvs — the authenticated candidate's own CVs.
     */
    public function index(Request $request): JsonResponse
    {
        $cvs = Cv::query()
            ->with('template')
            ->where('user_id', $request->user()->id)
            ->latest()
            ->get();

        return ApiResponse::success(CvResource::collection($cvs));
    }

    /**
     * POST /api/candidate/cvs
     */
    public function store(StoreCvRequest $request): JsonResponse
    {
        $data = $request->validated();
        $templateId = $this->resolveTemplateId($data);

        $cv = DB::transaction(function () use ($request, $data, $templateId) {
            $cv = Cv::create([
                'user_id' => $request->user()->id,
                'cv_template_id' => $templateId,
                'title' => $data['title'],
                'visibility' => $data['visibility'] ?? CvVisibility::Hidden->value,
                'is_primary' => $data['is_primary'] ?? false,
            ]);

            $this->syncPrimary($cv);

            return $cv;
        });

        return ApiResponse::success(
            new CvResource($cv->load(['template', 'sections'])),
            status: 201,
        );
    }

    /**
     * GET /api/candidate/cvs/{cv} — owner view with full sections.
     */
    public function show(Request $request, Cv $cv): JsonResponse
    {
        $this->assertOwner($request, $cv);

        return ApiResponse::success(new CvResource($cv->load(['template', 'sections'])));
    }

    /**
     * PUT /api/candidate/cvs/{cv}
     */
    public function update(UpdateCvRequest $request, Cv $cv): JsonResponse
    {
        $this->assertOwner($request, $cv);

        $data = $request->validated();

        if (isset($data['template_id']) || isset($data['template_key'])) {
            $cv->cv_template_id = $this->resolveTemplateId($data);
        }

        $cv->fill(array_intersect_key($data, array_flip(['title', 'visibility', 'is_primary'])));

        DB::transaction(function () use ($cv) {
            $cv->save();
            $this->syncPrimary($cv);
        });

        return ApiResponse::success(new CvResource($cv->fresh(['template', 'sections'])));
    }

    /**
     * DELETE /api/candidate/cvs/{cv}
     */
    public function destroy(Request $request, Cv $cv): JsonResponse
    {
        $this->assertOwner($request, $cv);

        $cv->delete();

        return ApiResponse::success(['message' => 'CV deleted.']);
    }

    /**
     * GET /api/candidate/cvs/{cv}/preview — visibility-aware public projection.
     *
     * Consent enforcement (docs/BACKEND_PLAN.md §5):
     *  - owner: may always preview their own CV (any visibility).
     *  - others: `hidden` CVs 404 (existence not revealed); `visible`/`anonymous`
     *    return PublicCvResource, which never carries contact and masks the name
     *    unless the CV is `visible`.
     */
    public function preview(Request $request, Cv $cv): JsonResponse
    {
        $isOwner = $request->user() !== null && $request->user()->id === $cv->user_id;

        if (! $isOwner && ! $cv->visibility->isPublic()) {
            abort(404);
        }

        return ApiResponse::success(new PublicCvResource($cv->load(['template', 'sections'])));
    }

    /**
     * GET /api/candidate/cvs/{cv}/download — owner-only PDF (Module 4 DoD).
     */
    public function download(Request $request, Cv $cv, CvPdfService $pdf): Response
    {
        $this->assertOwner($request, $cv);

        return $pdf->render($cv)->download($pdf->filename($cv));
    }

    /**
     * Resolve a template id from either `template_id` or `template_key`.
     *
     * @param  array<string, mixed>  $data
     */
    private function resolveTemplateId(array $data): int
    {
        if (! empty($data['template_id'])) {
            return (int) $data['template_id'];
        }

        return (int) CvTemplate::where('key', $data['template_key'])->value('id');
    }

    /**
     * A candidate has at most one primary CV — demote the others when one is set.
     */
    private function syncPrimary(Cv $cv): void
    {
        if (! $cv->is_primary) {
            return;
        }

        Cv::where('user_id', $cv->user_id)
            ->whereKeyNot($cv->id)
            ->where('is_primary', true)
            ->update(['is_primary' => false]);
    }

    private function assertOwner(Request $request, Cv $cv): void
    {
        abort_unless($cv->user_id === $request->user()->id, 404);
    }
}
