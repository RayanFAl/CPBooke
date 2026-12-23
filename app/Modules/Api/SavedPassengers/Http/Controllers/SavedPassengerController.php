<?php

namespace App\Modules\Api\SavedPassengers\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\SavedPassenger;
use App\Modules\Api\Resources\SavedPassengerResource;
use App\Modules\Api\SavedPassengers\Http\Requests\InviteSavedPassengerRequest;
use App\Modules\Api\SavedPassengers\Http\Requests\LinkSavedPassengerRequest;
use App\Modules\Api\SavedPassengers\Http\Requests\StoreSavedPassengerRequest;
use App\Modules\Api\SavedPassengers\Http\Requests\UpdateSavedPassengerRequest;
use App\Modules\Api\SavedPassengers\Http\Requests\UploadPassportImageRequest;
use App\Modules\Api\SavedPassengers\Services\SavedPassengerLinkService;
use App\Modules\Api\SavedPassengers\Services\SavedPassengerService;
use App\Modules\Api\Support\Http\Responses\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SavedPassengerController extends Controller
{
    public function __construct(
        private readonly SavedPassengerService $savedPassengerService,
        private readonly SavedPassengerLinkService $savedPassengerLinkService,
    ) {
    }

    /**
     * List saved passengers for the authenticated user.
     */
    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', SavedPassenger::class);

        $passengers = $this->savedPassengerService->paginateForUser(
            $request->user(),
            $request->string('q')->toString() ?: null,
            max($request->integer('page', 1), 1),
            (int) min(max($request->integer('per_page', 20), 1), 50),
        );

        $this->savedPassengerLinkService->attachLinkState($request->user(), $passengers->items());

        return ApiResponse::success(
            [
                'passengers' => SavedPassengerResource::collection($passengers->items())->resolve($request),
            ],
            'Saved passengers fetched successfully.',
            $this->savedPassengerService->paginationMeta($passengers),
        );
    }

    /**
     * Store a newly created saved passenger.
     */
    public function store(StoreSavedPassengerRequest $request): JsonResponse
    {
        $this->authorize('create', SavedPassenger::class);

        $passenger = $this->savedPassengerService->createForUser(
            $request->user(),
            $request->toDto(),
        );

        $this->savedPassengerLinkService->attachLinkState($request->user(), [$passenger]);

        return ApiResponse::success(
            SavedPassengerResource::make($passenger)->resolve($request),
            'Passenger saved successfully',
            [],
            201,
        );
    }

    /**
     * Display the specified saved passenger.
     */
    public function show(Request $request, SavedPassenger $savedPassenger): JsonResponse
    {
        $this->authorize('view', $savedPassenger);

        $this->savedPassengerLinkService->attachLinkState($request->user(), [$savedPassenger]);

        return ApiResponse::success(
            SavedPassengerResource::make($savedPassenger)->resolve($request),
            'Saved passenger fetched successfully.',
        );
    }

    /**
     * Update the specified saved passenger.
     */
    public function update(UpdateSavedPassengerRequest $request, SavedPassenger $savedPassenger): JsonResponse
    {
        $this->authorize('update', $savedPassenger);

        $passenger = $this->savedPassengerService->update(
            $savedPassenger,
            $request->toDto(),
        );

        $this->savedPassengerLinkService->attachLinkState($request->user(), [$passenger]);

        return ApiResponse::success(
            SavedPassengerResource::make($passenger)->resolve($request),
            'Passenger updated successfully.',
        );
    }

    /**
     * Soft delete the specified saved passenger.
     */
    public function destroy(SavedPassenger $savedPassenger): JsonResponse
    {
        $this->authorize('delete', $savedPassenger);

        if ($savedPassenger->is_self) {
            return ApiResponse::error(
                'Your own passport cannot be deleted from saved passengers. Update it from /me/passenger.',
                ['passenger' => ['Your own passport cannot be deleted from this list.']],
                'self_passenger_protected',
                422,
            );
        }

        $this->savedPassengerService->delete($savedPassenger);

        return ApiResponse::success(
            [],
            'Passenger deleted successfully.',
        );
    }

    /**
     * Stream the private passport scan image for a saved passenger (binary, not JSON).
     */
    public function showPassportImage(SavedPassenger $savedPassenger): StreamedResponse
    {
        $this->authorize('view', $savedPassenger);

        return $this->savedPassengerService->streamPassportImage($savedPassenger);
    }

    /**
     * Upload / replace the private passport scan image for a saved passenger.
     */
    public function uploadPassportImage(
        UploadPassportImageRequest $request,
        SavedPassenger $savedPassenger,
    ): JsonResponse {
        $this->authorize('update', $savedPassenger);

        $passenger = $this->savedPassengerService->uploadPassportImage(
            $savedPassenger,
            $request->file('file'),
        );

        return ApiResponse::success(
            SavedPassengerResource::make($passenger)->resolve($request),
            'Passport image uploaded successfully.',
        );
    }

    /**
     * Remove the private passport scan image for a saved passenger.
     */
    public function destroyPassportImage(Request $request, SavedPassenger $savedPassenger): JsonResponse
    {
        $this->authorize('update', $savedPassenger);

        $passenger = $this->savedPassengerService->deletePassportImage($savedPassenger);

        return ApiResponse::success(
            SavedPassengerResource::make($passenger)->resolve($request),
            'Passport image deleted successfully.',
        );
    }

    public function link(LinkSavedPassengerRequest $request, SavedPassenger $savedPassenger): JsonResponse
    {
        $this->authorize('update', $savedPassenger);

        $result = $this->savedPassengerLinkService->linkPassenger(
            $request->user(),
            $savedPassenger,
            $request->string('identifier')->toString(),
            $request->string('relationship_type')->toString(),
            $request->filled('nickname') ? $request->string('nickname')->toString() : null,
        );

        if (! $result['found']) {
            return ApiResponse::success(
                ['found' => false],
                'No user was found for the provided identifier.',
            );
        }

        return ApiResponse::success(
            [
                'found' => true,
                'passenger' => SavedPassengerResource::make($result['passenger'])->resolve($request),
            ],
            ($result['passenger']->link_status ?? null) === SavedPassenger::LINK_LINKED
                ? 'Passenger is already linked.'
                : 'Link request sent successfully.',
        );
    }

    public function invite(InviteSavedPassengerRequest $request, SavedPassenger $savedPassenger): JsonResponse
    {
        $this->authorize('update', $savedPassenger);

        $invite = $this->savedPassengerLinkService->invitePassenger(
            $request->user(),
            $savedPassenger,
            $request->string('phone')->toString(),
        );

        return ApiResponse::success(
            $invite,
            'Invite created successfully.',
        );
    }
}
