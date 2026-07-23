<?php

namespace App\Domains\Shared\Support;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;

/**
 * Central builder for the platform's JSON envelope.
 *
 * Every controller in every stream returns through here so the shape stays
 * identical across domains. The contract is documented in docs/API.md — change
 * this class and that doc together.
 */
final class ApiResponse
{
    /**
     * Success envelope: { "success": true, "data": ..., "meta"?: {...} }
     *
     * @param  array<string, mixed>  $meta
     */
    public static function success(mixed $data = null, array $meta = [], int $status = 200): JsonResponse
    {
        $payload = ['success' => true, 'data' => $data];

        if ($meta !== []) {
            $payload['meta'] = $meta;
        }

        return response()->json($payload, $status);
    }

    /**
     * Error envelope: { "success": false, "error": { "code", "message", "details"? } }
     *
     * @param  array<string, mixed>|null  $details
     */
    public static function error(string $code, string $message, ?array $details = null, int $status = 400): JsonResponse
    {
        $error = ['code' => $code, 'message' => $message];

        if ($details !== null) {
            $error['details'] = $details;
        }

        return response()->json(['success' => false, 'error' => $error], $status);
    }

    /**
     * Success envelope for a paginated resource. Wraps the collection in `data`
     * and normalises pagination into `meta.pagination` (see docs/API.md).
     *
     * Pass either a paginator or a JsonResource collection built from one.
     */
    public static function paginated(LengthAwarePaginator $paginator, mixed $items = null): JsonResponse
    {
        return self::success(
            $items ?? $paginator->items(),
            ['pagination' => self::paginationMeta($paginator)],
        );
    }

    /**
     * @return array<string, int|null>
     */
    public static function paginationMeta(LengthAwarePaginator $paginator): array
    {
        return [
            'current_page' => $paginator->currentPage(),
            'per_page' => $paginator->perPage(),
            'total' => $paginator->total(),
            'last_page' => $paginator->lastPage(),
            'from' => $paginator->firstItem(),
            'to' => $paginator->lastItem(),
        ];
    }
}
