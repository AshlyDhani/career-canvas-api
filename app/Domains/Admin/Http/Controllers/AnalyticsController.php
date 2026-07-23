<?php

namespace App\Domains\Admin\Http\Controllers;

use App\Domains\Admin\Http\Requests\TrackEventRequest;
use App\Domains\Admin\Models\AnalyticsEvent;
use App\Domains\Admin\Services\AnalyticsRecorder;
use App\Domains\Shared\Http\Controllers\Controller;
use App\Domains\Shared\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Stream D — analytics (Module 13). A public beacon appends events; admins read a
 * hub-segmented summary. Every metric can be sliced per hub because each event
 * carries the hub it happened in.
 */
class AnalyticsController extends Controller
{
    /** The three fixed hubs (mirrors Stream A) — summaries always list all three. */
    private const HUBS = ['zimbabwe', 'cruise-ship', 'remote'];

    public function __construct(private readonly AnalyticsRecorder $recorder) {}

    /** POST /api/analytics/events — public tracking beacon (allow-listed event types). */
    public function track(TrackEventRequest $request): JsonResponse
    {
        $data = $request->validated();

        $this->recorder->record(
            $data['event_type'],
            $data['hub'] ?? null,
            $request->user()?->id,
            $data['subject_type'] ?? null,
            isset($data['subject_id']) ? (int) $data['subject_id'] : null,
            $data['metadata'] ?? null,
        );

        return ApiResponse::success(['recorded' => true], status: 201);
    }

    /**
     * GET /api/admin/analytics?from=&to=&hub= — event totals, segmented by hub.
     * Returns per-event-type counts overall and broken down per hub.
     */
    public function summary(Request $request): JsonResponse
    {
        $query = AnalyticsEvent::query();

        if ($from = $request->query('from')) {
            $query->where('occurred_at', '>=', $from);
        }
        if ($to = $request->query('to')) {
            $query->where('occurred_at', '<=', $to);
        }
        if ($hub = $request->query('hub')) {
            $query->where('hub', $hub);
        }

        // Aggregate counts per (event_type, hub) in one grouped query.
        $rows = (clone $query)
            ->select('event_type', 'hub', DB::raw('count(*) as total'))
            ->groupBy('event_type', 'hub')
            ->get();

        $byEvent = [];
        $byHub = array_fill_keys(self::HUBS, 0);
        $total = 0;

        foreach ($rows as $row) {
            $count = (int) $row->total;
            $total += $count;

            $byEvent[$row->event_type] ??= ['total' => 0, 'by_hub' => array_fill_keys(self::HUBS, 0)];
            $byEvent[$row->event_type]['total'] += $count;

            if ($row->hub !== null && array_key_exists($row->hub, $byHub)) {
                $byEvent[$row->event_type]['by_hub'][$row->hub] += $count;
                $byHub[$row->hub] += $count;
            }
        }

        return ApiResponse::success([
            'total' => $total,
            'by_hub' => $byHub,
            'by_event' => $byEvent,
        ]);
    }
}
