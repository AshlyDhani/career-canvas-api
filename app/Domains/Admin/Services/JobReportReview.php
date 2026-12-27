<?php

namespace App\Domains\Admin\Services;

use App\Domains\Admin\Enums\ReportStatus;
use App\Domains\Admin\Models\JobReport;
use App\Models\User;

/** Closes a "report this job" ticket, from the admin API or the admin panel. */
class JobReportReview
{
    public function __construct(private readonly AdminAudit $audit) {}

    /** $actioned: true when the report was upheld, false when dismissed. */
    public function review(User $admin, JobReport $report, bool $actioned, ?string $note = null): JobReport
    {
        $report->update([
            'status' => $actioned ? ReportStatus::Actioned->value : ReportStatus::Dismissed->value,
            'reviewed_by_user_id' => $admin->id,
            'reviewed_at' => now(),
        ]);

        $this->audit->record($admin, $actioned ? 'action_job_report' : 'dismiss_job_report', $report, $note);

        return $report;
    }
}
