<?php

namespace App\Modules\Admin\Home\Http\Controllers;

use App\Modules\Admin\Home\Services\AdminHotelLookupService;
use App\Modules\Admin\Settings\Services\SystemSettingsAdminService;
use App\Modules\Settings\Services\SystemSettingsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class HomeHotelLookupController
{
    public function __construct(
        private readonly AdminHotelLookupService $hotelLookupService,
        private readonly SystemSettingsAdminService $systemSettingsAdminService,
        private readonly SystemSettingsService $systemSettingsService,
    ) {}

    public function status(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => [
                'configured' => $this->hotelLookupService->isConfigured(),
                'base_url' => $this->systemSettingsService->hotelProviderBaseUrl(),
                'token_set' => $this->systemSettingsService->hotelProviderToken() !== null,
                'ssl_verify' => $this->systemSettingsService->providerApiSslVerify(),
                'timeout' => $this->systemSettingsService->providerApiTimeout(),
                'suggested_cities' => $this->hotelLookupService->suggestedCities(),
            ],
        ]);
    }

    public function storeCredentials(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'hotel_provider_base_url' => ['required', 'string', 'max:500'],
            'hotel_provider_token' => ['nullable', 'string', 'max:2000'],
            'provider_api_ssl_verify' => ['sometimes', 'boolean'],
            'provider_api_timeout' => ['sometimes', 'integer', 'min:5', 'max:180'],
            'clear_hotel_provider_token' => ['sometimes', 'boolean'],
        ]);

        $token = trim((string) ($validated['hotel_provider_token'] ?? ''));
        $clearToken = (bool) ($validated['clear_hotel_provider_token'] ?? false);
        $tokenAlreadySet = $this->systemSettingsService->hotelProviderToken() !== null;

        if (! $clearToken && $token === '' && ! $tokenAlreadySet) {
            return response()->json([
                'success' => false,
                'message' => 'Agency token is required.',
            ], 422);
        }

        $payload = [
            'hotel_provider_base_url' => rtrim((string) $validated['hotel_provider_base_url'], '/'),
            'provider_api_ssl_verify' => array_key_exists('provider_api_ssl_verify', $validated)
                ? (bool) $validated['provider_api_ssl_verify']
                : $this->systemSettingsService->providerApiSslVerify(),
            'provider_api_timeout' => array_key_exists('provider_api_timeout', $validated)
                ? (int) $validated['provider_api_timeout']
                : $this->systemSettingsService->providerApiTimeout(),
        ];

        if ($clearToken) {
            $payload['clear_hotel_provider_token'] = true;
        } elseif ($token !== '') {
            $payload['hotel_provider_token'] = $token;
        }

        $this->systemSettingsAdminService->update($request->user(), $payload);

        return response()->json([
            'success' => true,
            'message' => 'Hotel provider credentials saved.',
            'data' => [
                'configured' => $this->hotelLookupService->isConfigured(),
                'base_url' => $this->systemSettingsService->hotelProviderBaseUrl(),
                'token_set' => $this->systemSettingsService->hotelProviderToken() !== null,
                'ssl_verify' => $this->systemSettingsService->providerApiSslVerify(),
                'timeout' => $this->systemSettingsService->providerApiTimeout(),
            ],
        ]);
    }

    public function cities(Request $request): JsonResponse
    {
        $query = trim((string) $request->query('q', ''));

        if (mb_strlen($query) < 2) {
            return response()->json([
                'success' => true,
                'data' => ['cities' => []],
                'message' => 'Type at least 2 characters.',
            ]);
        }

        $result = $this->hotelLookupService->autocomplete($query);

        return response()->json([
            'success' => (bool) ($result['ok'] ?? false),
            'message' => $result['error'] ?? 'Cities fetched.',
            'data' => [
                'cities' => $result['cities'] ?? [],
            ],
        ], ($result['ok'] ?? false) ? 200 : 422);
    }

    public function hotels(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'city' => ['required', 'string', 'max:160'],
            'city_id' => ['required', 'string', 'max:80'],
            'check_in' => ['required', 'date'],
            'check_out' => ['required', 'date', 'after:check_in'],
            'adults' => ['nullable', 'integer', 'min:1', 'max:8'],
        ]);

        $result = $this->hotelLookupService->search($validated);

        return response()->json([
            'success' => (bool) ($result['ok'] ?? false),
            'message' => $result['error'] ?? 'Hotels fetched.',
            'data' => [
                'hotels' => $result['hotels'] ?? [],
            ],
        ], ($result['ok'] ?? false) ? 200 : 422);
    }

    public function offers(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'hotel_id' => ['required', 'string', 'max:80'],
            'city_id' => ['required', 'string', 'max:80'],
            'city' => ['nullable', 'string', 'max:160'],
            'source' => ['nullable', 'string', 'max:80'],
            'check_in' => ['nullable', 'date'],
            'check_out' => ['nullable', 'date', 'after:check_in'],
        ]);

        $result = $this->hotelLookupService->offers(
            $validated['hotel_id'],
            $validated['city_id'],
            $validated['source'] ?? null,
            isset($validated['check_in']) ? (string) $validated['check_in'] : null,
            isset($validated['check_out']) ? (string) $validated['check_out'] : null,
            $validated['city'] ?? null,
        );

        return response()->json([
            'success' => (bool) ($result['ok'] ?? false),
            'message' => $result['error'] ?? 'Offers fetched.',
            'data' => [
                'offers' => $result['offers'] ?? [],
            ],
        ], ($result['ok'] ?? false) ? 200 : 422);
    }
}
