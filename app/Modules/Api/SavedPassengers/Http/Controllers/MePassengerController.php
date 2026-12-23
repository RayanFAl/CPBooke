<?php

namespace App\Modules\Api\SavedPassengers\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\SavedPassenger;
use App\Modules\Api\Resources\SavedPassengerResource;
use App\Modules\Api\SavedPassengers\Http\Requests\UploadPassportImageRequest;
use App\Modules\Api\SavedPassengers\Http\Requests\UpsertSelfPassengerRequest;
use App\Modules\Api\SavedPassengers\Services\SavedPassengerLinkService;
use App\Modules\Api\SavedPassengers\Services\SavedPassengerService;
use App\Modules\Api\Support\Http\Responses\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MePassengerController extends Controller
{
    public function __construct(
        private readonly SavedPassengerService $savedPassengerService,
        private readonly SavedPassengerLinkService $savedPassengerLinkService,
    ) {
    }

    public function show(Request $request): JsonResponse
    {
        $this->authorize('viewAny', SavedPassenger::class);

        $passenger = $this->savedPassengerLinkService->selfPassenger($request->user());

        if ($passenger === null) {
            return ApiResponse::error(
                'Your passport has not been saved yet.',
                [],
                'not_found',
                404,
            );
        }

        return ApiResponse::success(
            SavedPassengerResource::make($passenger)->resolve($request),
            'Your passport fetched successfully.',
        );
    }

    public function update(UpsertSelfPassengerRequest $request): JsonResponse
    {
        $this->authorize('create', SavedPassenger::class);

        $passenger = $this->savedPassengerService->upsertSelf(
            $request->user(),
            $request->toAttributes(),
        );

        return ApiResponse::success(
            SavedPassengerResource::make($passenger)->resolve($request),
            'Your passport saved successfully.',
        );
    }

    public function showPassportImage(Request $request): StreamedResponse
    {
        $passenger = $this->requireSelf($request);
        $this->authorize('view', $passenger);

        return $this->savedPassengerService->streamPassportImage($passenger);
    }

    public function uploadPassportImage(UploadPassportImageRequest $request): JsonResponse
    {
        $passenger = $this->requireSelf($request);
        $this->authorize('update', $passenger);

        $passenger = $this->savedPassengerService->uploadPassportImage(
            $passenger,
            $request->file('file'),
        );

        return ApiResponse::success(
            SavedPassengerResource::make($passenger)->resolve($request),
            'Passport image uploaded successfully.',
        );
    }

    public function destroyPassportImage(Request $request): JsonResponse
    {
        $passenger = $this->requireSelf($request);
        $this->authorize('update', $passenger);

        $passenger = $this->savedPassengerService->deletePassportImage($passenger);

        return ApiResponse::success(
            SavedPassengerResource::make($passenger)->resolve($request),
            'Passport image deleted successfully.',
        );
    }

    private function requireSelf(Request $request): SavedPassenger
    {
        $this->authorize('viewAny', SavedPassenger::class);

        $passenger = $this->savedPassengerLinkService->selfPassenger($request->user());

        if ($passenger === null) {
            abort(404, 'Your passport has not been saved yet.');
        }

        return $passenger;
    }
}
