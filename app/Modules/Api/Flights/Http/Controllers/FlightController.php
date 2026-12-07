<?php

namespace App\Modules\Api\Flights\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Api\Flights\Http\Requests\CalendarHintsRequest;
use App\Modules\Api\Flights\Http\Requests\EnsureSessionRequest;
use App\Modules\Api\Flights\Http\Requests\SearchCacheRequest;
use App\Modules\Api\Flights\Services\FlightCalendarHintsService;
use App\Modules\Api\Flights\Services\FlightEnsureSessionService;
use App\Modules\Api\Flights\Services\FlightSearchCacheService;
use App\Modules\Api\Support\Http\Responses\ApiResponse;
use Illuminate\Http\JsonResponse;

class FlightController extends Controller
{
    public function __construct(
        private readonly FlightSearchCacheService $searchCache,
        private readonly FlightEnsureSessionService $ensureSession,
        private readonly FlightCalendarHintsService $calendarHintsService,
    ) {}

    public function searchCache(SearchCacheRequest $request): JsonResponse
    {
        $result = $this->searchCache->searchCache($request->validated());

        if (! ($result['ok'] ?? false)) {
            return ApiResponse::error(
                $result['error'] ?? 'Flight search failed.',
                [],
                $result['code'] ?? 'provider_unavailable',
                (int) ($result['status'] ?? 502),
            );
        }

        return ApiResponse::success(
            $result['data'] ?? [],
            'Flight results fetched successfully.',
            [],
            (int) ($result['status'] ?? 200),
        );
    }

    public function ensureSession(EnsureSessionRequest $request): JsonResponse
    {
        $result = $this->ensureSession->ensure($request->validated());

        if (! ($result['ok'] ?? false)) {
            $status = (int) ($result['status'] ?? 502);
            $payload = [
                'success' => false,
                'message' => $result['error'] ?? 'Unable to ensure booking session.',
                'errors' => new \stdClass(),
                'code' => $result['code'] ?? 'provider_unavailable',
            ];
            // Contract includes data on 404 offer_unavailable.
            if (isset($result['data']) && is_array($result['data'])) {
                $payload['data'] = $result['data'];
            }

            return response()->json($payload, $status);
        }

        return ApiResponse::success(
            $result['data'] ?? [],
            'Booking session ready.',
        );
    }

    public function calendarHints(CalendarHintsRequest $request): JsonResponse
    {
        $result = $this->calendarHintsService->hintsForMonth($request->validated());

        if (! ($result['ok'] ?? false)) {
            return ApiResponse::error(
                $result['error'] ?? 'Unable to load calendar hints.',
                [],
                $result['code'] ?? 'validation_failed',
                (int) ($result['status'] ?? 422),
            );
        }

        return ApiResponse::success(
            $result['data'] ?? [],
            'Calendar hints fetched successfully.',
        );
    }
}
