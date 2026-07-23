<?php

namespace App\Domains\Candidate\Http\Controllers;

use App\Domains\Candidate\Http\Requests\ReorderCvSectionsRequest;
use App\Domains\Candidate\Http\Requests\StoreCvSectionRequest;
use App\Domains\Candidate\Http\Requests\UpdateCvSectionRequest;
use App\Domains\Candidate\Http\Resources\CvResource;
use App\Domains\Candidate\Http\Resources\CvSectionResource;
use App\Domains\Candidate\Models\Cv;
use App\Domains\Candidate\Models\CvSection;
use App\Domains\Shared\Http\Controllers\Controller;
use App\Domains\Shared\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * The step-based section editor within a CV (Module 4). Every action is scoped
 * to a CV the authenticated candidate owns.
 */
class CvSectionController extends Controller
{
    /**
     * POST /api/candidate/cvs/{cv}/sections
     */
    public function store(StoreCvSectionRequest $request, Cv $cv): JsonResponse
    {
        $this->assertOwner($request, $cv);

        $data = $request->validated();

        $section = $cv->sections()->create([
            'type' => $data['type'],
            'heading' => $data['heading'] ?? null,
            'content' => $data['content'] ?? [],
            // Default to the end of the list when no order supplied.
            'sort_order' => $data['sort_order'] ?? ((int) $cv->sections()->max('sort_order') + 1),
        ]);

        return ApiResponse::success(new CvSectionResource($section), status: 201);
    }

    /**
     * PUT /api/candidate/cvs/{cv}/sections/{section}
     */
    public function update(UpdateCvSectionRequest $request, Cv $cv, CvSection $section): JsonResponse
    {
        $this->assertOwner($request, $cv);
        $this->assertSectionBelongs($cv, $section);

        $section->fill($request->validated())->save();

        return ApiResponse::success(new CvSectionResource($section->fresh()));
    }

    /**
     * DELETE /api/candidate/cvs/{cv}/sections/{section}
     */
    public function destroy(Request $request, Cv $cv, CvSection $section): JsonResponse
    {
        $this->assertOwner($request, $cv);
        $this->assertSectionBelongs($cv, $section);

        $section->delete();

        return ApiResponse::success(['message' => 'Section deleted.']);
    }

    /**
     * PUT /api/candidate/cvs/{cv}/sections/reorder — persist a new order.
     */
    public function reorder(ReorderCvSectionsRequest $request, Cv $cv): JsonResponse
    {
        $this->assertOwner($request, $cv);

        $ids = $request->validated()['section_ids'];
        // Only reorder ids that actually belong to this CV (ignore strays).
        $owned = $cv->sections()->pluck('id')->all();

        DB::transaction(function () use ($ids, $owned, $cv) {
            $position = 0;
            foreach ($ids as $id) {
                if (in_array($id, $owned, true)) {
                    CvSection::where('cv_id', $cv->id)->where('id', $id)->update(['sort_order' => $position++]);
                }
            }
        });

        return ApiResponse::success(
            new CvResource($cv->fresh(['template', 'sections'])),
        );
    }

    private function assertOwner(Request $request, Cv $cv): void
    {
        abort_unless($cv->user_id === $request->user()->id, 404);
    }

    private function assertSectionBelongs(Cv $cv, CvSection $section): void
    {
        abort_unless($section->cv_id === $cv->id, 404);
    }
}
