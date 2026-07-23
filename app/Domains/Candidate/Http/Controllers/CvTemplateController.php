<?php

namespace App\Domains\Candidate\Http\Controllers;

use App\Domains\Candidate\Http\Resources\CvTemplateResource;
use App\Domains\Candidate\Models\CvTemplate;
use App\Domains\Shared\Http\Controllers\Controller;
use App\Domains\Shared\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

/**
 * The catalogue of ATS CV templates (Module 4). Read-only for candidates.
 */
class CvTemplateController extends Controller
{
    /**
     * GET /api/candidate/cv-templates
     */
    public function index(): JsonResponse
    {
        $templates = CvTemplate::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->get();

        return ApiResponse::success(CvTemplateResource::collection($templates));
    }
}
