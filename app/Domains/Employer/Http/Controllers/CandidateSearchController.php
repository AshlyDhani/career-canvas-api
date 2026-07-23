<?php

namespace App\Domains\Employer\Http\Controllers;

use App\Domains\Candidate\Enums\CvVisibility;
use App\Domains\Candidate\Models\CandidateProfile;
use App\Domains\Candidate\Models\Cv;
use App\Domains\Employer\Http\Requests\SearchCandidatesRequest;
use App\Domains\Employer\Http\Resources\CandidateSearchResource;
use App\Domains\Shared\Http\Controllers\Controller;
use App\Domains\Shared\Support\ApiResponse;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

/**
 * Stream C follow-up (C-FU-1) — the employer-facing candidate browse/search that
 * F's /talent page was missing. Until now the only way an employer could reach a
 * candidate was the consent-unlock path, which presupposes you already know which
 * candidate to unlock. This endpoint is the discovery step that precedes it.
 *
 * CONSENT + VISIBILITY (docs/BACKEND_PLAN.md §5):
 * - A candidate is discoverable ("open to employers") ONLY if they have published
 *   at least one publicly-listable CV — visibility `visible` or `anonymous`.
 *   Candidates with only `hidden` CVs, or no CV at all, never appear. Publishing a
 *   listable CV IS the opt-in; there is no separate flag to leak past.
 * - Results are ALWAYS masked (CandidateSearchResource): no name, no contact PII,
 *   regardless of `visible` vs `anonymous`. Contact is revealed only through an
 *   accepted contact-unlock request — never here.
 *
 * Reads Stream B's CandidateProfile/Cv models read-only; owns no Stream B tables.
 */
class CandidateSearchController extends Controller
{
    /** GET /api/employer/candidates — browse/search the consenting talent pool. */
    public function index(SearchCandidatesRequest $request): JsonResponse
    {
        $listable = [CvVisibility::Visible->value, CvVisibility::Anonymous->value];

        // The candidate's effective (most permissive) listable visibility, as a
        // correlated subquery. `visible` outranks `anonymous`.
        $effectiveVisibility = Cv::query()
            ->select('visibility')
            ->whereColumn('cvs.user_id', 'candidate_profiles.user_id')
            ->whereIn('visibility', $listable)
            ->orderByRaw("CASE visibility WHEN 'visible' THEN 0 ELSE 1 END")
            ->limit(1);

        $query = CandidateProfile::query()
            ->select('candidate_profiles.*')
            ->selectSub($effectiveVisibility, 'effective_visibility')
            // CONSENT GATE: at least one listable CV must exist for this user.
            ->whereExists(fn (QueryBuilder $q) => $q
                ->select(DB::raw(1))
                ->from('cvs')
                ->whereColumn('cvs.user_id', 'candidate_profiles.user_id')
                ->whereIn('cvs.visibility', $listable));

        $this->applyFilters($query, $request);

        $candidates = $query
            ->orderByDesc('candidate_profiles.updated_at')
            ->orderByDesc('candidate_profiles.id')
            ->paginate((int) $request->integer('per_page', 15));

        return ApiResponse::paginated($candidates, CandidateSearchResource::collection($candidates));
    }

    /**
     * Apply the optional professional filters. Every filter is additive (AND).
     *
     * @param  Builder<CandidateProfile>  $query
     */
    private function applyFilters(Builder $query, SearchCandidatesRequest $request): void
    {
        // Profession → matches the profile category or its headline.
        if ($profession = trim((string) $request->input('profession'))) {
            $query->where(fn (Builder $q) => $q
                ->where($this->ilike('category', $profession))
                ->orWhere($this->ilike('headline', $profession)));
        }

        if ($location = trim((string) $request->input('location'))) {
            $query->where($this->ilike('location', $location));
        }

        if ($education = trim((string) $request->input('education'))) {
            $query->where($this->ilike('education', $education));
        }

        if ($availability = trim((string) $request->input('availability'))) {
            $query->where('availability', $availability);
        }

        // Free-text over the safe, public prose fields.
        if ($q = trim((string) $request->input('q'))) {
            $query->where(fn (Builder $sub) => $sub
                ->where($this->ilike('headline', $q))
                ->orWhere($this->ilike('summary', $q)));
        }

        // Skills — every requested skill must be present (AND).
        foreach ($request->skills() as $skill) {
            $query->whereJsonContains('skills', $skill);
        }

        if ($request->filled('experience_min')) {
            $query->where('years_experience', '>=', $request->integer('experience_min'));
        }

        if ($request->filled('experience_max')) {
            $query->where('years_experience', '<=', $request->integer('experience_max'));
        }

        // Narrow to a specific listable visibility. Intersected with the consent
        // gate above, so this can only ever be `visible` or `anonymous`.
        if ($visibility = $request->input('visibility')) {
            $query->whereExists(fn (QueryBuilder $sub) => $sub
                ->select(DB::raw(1))
                ->from('cvs')
                ->whereColumn('cvs.user_id', 'candidate_profiles.user_id')
                ->where('cvs.visibility', $visibility));

            // When filtering to `anonymous`, exclude candidates who ALSO have a
            // `visible` CV — their effective visibility is `visible`, so they
            // belong in that bucket, not this one.
            if ($visibility === CvVisibility::Anonymous->value) {
                $query->whereNotExists(fn (QueryBuilder $sub) => $sub
                    ->select(DB::raw(1))
                    ->from('cvs')
                    ->whereColumn('cvs.user_id', 'candidate_profiles.user_id')
                    ->where('cvs.visibility', CvVisibility::Visible->value));
            }
        }
    }

    /**
     * A portable case-insensitive substring match on a (trusted, hard-coded)
     * column. Postgres `LIKE` is case-sensitive while SQLite's is not, so we
     * lower() both sides for identical behaviour across the CI and local DBs.
     * The column name is never user input; the value is always bound.
     */
    private function ilike(string $column, string $value): Closure
    {
        $pattern = '%'.strtolower($value).'%';

        return fn (Builder $q) => $q->whereRaw("lower({$column}) like ?", [$pattern]);
    }
}
