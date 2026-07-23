<?php

namespace App\Domains\Admin\Services;

use App\Domains\Admin\Models\AnalyticsEvent;

/**
 * Stream D — appends product-analytics events (Module 13). A thin, dependency-free
 * writer so any stream's flow (or the public tracking endpoint) can log an event
 * stamped with its hub for later per-hub segmentation.
 */
class AnalyticsRecorder
{
    /**
     * @param  array<string, mixed>|null  $metadata
     */
    public function record(
        string $eventType,
        ?string $hub = null,
        ?int $userId = null,
        ?string $subjectType = null,
        ?int $subjectId = null,
        ?array $metadata = null,
    ): AnalyticsEvent {
        return AnalyticsEvent::create([
            'event_type' => $eventType,
            'hub' => $hub,
            'user_id' => $userId,
            'subject_type' => $subjectType,
            'subject_id' => $subjectId,
            'metadata' => $metadata,
            'occurred_at' => now(),
        ]);
    }
}
