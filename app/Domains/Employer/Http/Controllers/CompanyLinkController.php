<?php

namespace App\Domains\Employer\Http\Controllers;

use App\Domains\Employer\Http\Controllers\Concerns\InteractsWithEmployer;
use App\Domains\Employer\Http\Resources\EmployerProfileResource;
use App\Domains\Employer\Services\CompanyClaims;
use App\Domains\Jobs\Models\Company;
use App\Domains\Shared\Http\Controllers\Controller;
use App\Domains\Shared\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Linking an employer to a company that is already listed, for the employer
 * dashboard page: the picker, the work email that proves it, and taking the
 * request back. The rules are CompanyClaims'; the /recruit workspace uses the
 * same service.
 */
class CompanyLinkController extends Controller
{
    use InteractsWithEmployer;

    public function __construct(private readonly CompanyClaims $claims) {}

    /**
     * GET /api/employer/companies?q=kariba - listed companies for the picker.
     * With exact=1, only the company carrying exactly that name (if any).
     */
    public function companies(Request $request): JsonResponse
    {
        $term = trim((string) $request->query('q', ''));

        if ($request->boolean('exact')) {
            $match = $this->claims->suggestion($term);

            return ApiResponse::success($match === null ? [] : [$this->option($match)]);
        }

        return ApiResponse::success(
            $this->claims->matches($term, 10)->map(fn (Company $company) => $this->option($company))->values()->all()
        );
    }

    /** GET /api/employer/company-claim/outlook - what a claim with this work email will take. */
    public function outlook(Request $request): JsonResponse
    {
        $data = $request->validate([
            'company_id' => ['required', 'integer', 'exists:companies,id'],
            'email' => ['nullable', 'string', 'max:255'],
        ]);

        $company = Company::findOrFail($data['company_id']);
        $email = $data['email'] ?? $request->user()->email;

        return ApiResponse::success([
            'outlook' => $this->claims->outlook($company, $email),
            'text' => $this->claims->outlookText($company, $email),
        ]);
    }

    /** POST /api/employer/company-claim - ask to be linked to a listed company. */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'company_id' => ['required', 'integer', 'exists:companies,id'],
            'email' => ['nullable', 'email', 'max:255'],
        ]);

        $profile = $this->employerProfile($request);

        if (! $profile->claimApproved()) {
            $this->claims->request($profile, Company::findOrFail($data['company_id']), $data['email'] ?? null);
        }

        return ApiResponse::success(new EmployerProfileResource($profile));
    }

    /** POST /api/employer/company-claim/resend - email the confirmation link again. */
    public function resend(Request $request): JsonResponse
    {
        $profile = $this->employerProfile($request);

        // The same allowance as the /recruit workspace, counted per company.
        $key = 'company-claim-mail:'.$profile->id;

        if (RateLimiter::tooManyAttempts($key, 3)) {
            return ApiResponse::error('too_many_requests', 'Please wait a few minutes before asking again.', null, 429);
        }

        if ($this->claims->awaitsEmail($profile)) {
            RateLimiter::hit($key, 600);
            $this->claims->sendConfirmation($profile);
        }

        return ApiResponse::success(new EmployerProfileResource($profile));
    }

    /** DELETE /api/employer/company-claim - "this is not my company". */
    public function destroy(Request $request): JsonResponse
    {
        $profile = $this->employerProfile($request);
        $this->claims->cancel($profile);

        return ApiResponse::success(new EmployerProfileResource($profile));
    }

    /** @return array{id: int, name: string, label: string} */
    private function option(Company $company): array
    {
        return ['id' => $company->id, 'name' => $company->name, 'label' => $this->claims->label($company)];
    }
}
