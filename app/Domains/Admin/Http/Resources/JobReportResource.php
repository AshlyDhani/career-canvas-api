<?php

namespace App\Domains\Admin\Http\Resources;

use App\Domains\Admin\Models\JobReport;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin JobReport
 */
class JobReportResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'reporter_user_id' => $this->reporter_user_id,
            'job_type' => $this->job_type,
            'job_id' => $this->job_id,
            'reason' => $this->reason->value,
            'details' => $this->details,
            'status' => $this->status->value,
            'reviewed_by_user_id' => $this->reviewed_by_user_id,
            'reviewed_at' => $this->reviewed_at?->toISOString(),
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
