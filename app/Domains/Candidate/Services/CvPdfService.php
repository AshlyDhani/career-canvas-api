<?php

namespace App\Domains\Candidate\Services;

use App\Domains\Candidate\Models\CandidateProfile;
use App\Domains\Candidate\Models\Cv;
use App\Domains\Candidate\Support\CvWatermark;
use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as PdfInstance;

/**
 * Renders a built CV to an ATS-friendly PDF (Module 4).
 *
 * dompdf is used deliberately: it is pure PHP (no headless Chrome), so it runs
 * on the target VPS and on the Windows dev box without extra system binaries.
 * Each template key maps to a single-column Blade view under resources/views/cv;
 * single-column + real headings + standard fonts is what keeps the output
 * parseable by applicant-tracking systems.
 */
class CvPdfService
{
    /** Blade view per template key, with a safe fallback. */
    private const VIEWS = [
        'ats-classic' => 'cv.ats-classic',
        'ats-modern' => 'cv.ats-modern',
        'ats-minimal' => 'cv.ats-minimal',
    ];

    private const FALLBACK_VIEW = 'cv.ats-classic';

    /**
     * Build the dompdf instance for a CV. The caller decides whether to
     * ->download() or ->stream(). The CV must have `template` and `sections`
     * available (they are eager-loaded by the controller).
     */
    public function render(Cv $cv): PdfInstance
    {
        $cv->loadMissing(['template', 'sections', 'user']);

        $profile = CandidateProfile::query()
            ->where('user_id', $cv->user_id)
            ->first();

        $view = self::VIEWS[$cv->template?->key] ?? self::FALLBACK_VIEW;

        return Pdf::setPaper('a4')->loadView($view, [
            'cv' => $cv,
            'profile' => $profile,
            'sections' => $cv->sections,
            // Free CVs carry the site's line at the foot of every page.
            'watermark' => CvWatermark::appliesTo($cv->user) ? CvWatermark::text() : null,
            // The PDF is owner-only, so it always shows full identity + contact.
            'identity' => [
                'name' => $profile?->contact_name ?: 'Candidate',
                'email' => $profile?->contact_email,
                'phone' => $profile?->contact_phone,
                'location' => $profile?->location,
                'headline' => $profile?->headline,
            ],
        ]);
    }

    /**
     * A filesystem-safe download filename for the CV.
     */
    public function filename(Cv $cv): string
    {
        $slug = preg_replace('/[^A-Za-z0-9]+/', '-', (string) $cv->title);
        $slug = trim((string) $slug, '-') ?: 'cv';

        return strtolower($slug).'.pdf';
    }
}
