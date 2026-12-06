<?php

namespace App\Modules\Api\Flights\Services;

use App\Modules\Api\Flights\Support\FlightOfferCardMapper;
use App\Modules\Api\Flights\Support\FlightSearchCacheKey;
use Illuminate\Support\Carbon;

class FlightEnsureSessionService
{
    public function __construct(
        private readonly AgencyFlightGateway $agency,
        private readonly FlightSearchCacheRepository $repository,
    ) {}

    /**
     * @param  array<string, mixed>  $input
     * @return array{ok: bool, status?: int, data?: array<string, mixed>, error?: string, code?: string}
     */
    public function ensure(array $input): array
    {
        $criteria = FlightSearchCacheKey::normalize($input);
        $signature = trim((string) ($input['offer_signature'] ?? ''));
        if ($signature === '') {
            return [
                'ok' => false,
                'status' => 422,
                'error' => 'offer_signature is required.',
                'code' => 'validation_failed',
            ];
        }

        $preferredProviderId = isset($input['preferred_provider_id'])
            ? (int) $input['preferred_provider_id']
            : null;

        $cachedTotal = $this->cachedTotalForSignature($criteria['storage_key'], $signature);

        $session = $this->agency->createSearchSession($criteria);
        if (! ($session['ok'] ?? false)) {
            $code = $session['code'] ?? 'provider_unavailable';

            return [
                'ok' => false,
                'status' => $code === 'provider_not_configured' ? 503 : 502,
                'error' => $session['error'] ?? 'Could not create agency session.',
                'code' => $code,
            ];
        }

        $searchUuid = (string) $session['search_uuid'];
        $startedAt = Carbon::now('UTC')->toIso8601String();

        $providers = is_array($session['providers'] ?? null) ? $session['providers'] : [];
        $collected = $this->agency->collectOffers(
            $searchUuid,
            (bool) $criteria['is_roundtrip'],
            $preferredProviderId,
            (int) config('flights.agency_fill_timeout_seconds', 45),
            $providers,
        );

        $rawOffers = $collected['offers'] ?? [];
        if ($rawOffers === []) {
            return [
                'ok' => false,
                'status' => 404,
                'error' => 'Selected offer is no longer available',
                'code' => 'offer_unavailable',
                'data' => [
                    'offer_signature' => $signature,
                    'alternatives_hint' => 'Re-run search-cache or show fum_fare_expired',
                ],
            ];
        }

        $match = $this->matchOffer($signature, $rawOffers, $preferredProviderId);
        if ($match === null) {
            return [
                'ok' => false,
                'status' => 404,
                'error' => 'Selected offer is no longer available',
                'code' => 'offer_unavailable',
                'data' => [
                    'offer_signature' => $signature,
                    'alternatives_hint' => 'Re-run search-cache or show fum_fare_expired',
                ],
            ];
        }

        /** @var array<string, mixed> $liveRaw */
        $liveRaw = $match['raw'];
        $matchMethod = $match['method'];

        // Attach live session uuid onto payload for mobile select/price.
        $liveRaw['uuid'] = $searchUuid;
        $liveRaw['search_uuid'] = $searchUuid;
        $liveRaw['booking_session_uuid'] = $searchUuid;

        $card = FlightOfferCardMapper::mapOne(
            $liveRaw,
            (bool) $criteria['is_roundtrip'],
            $preferredProviderId !== null ? (string) $preferredProviderId : null,
        ) ?? [
            'provider_id' => $preferredProviderId,
            'provider_code' => null,
            'display' => ['price' => ['total' => null, 'currency' => 'LYD']],
        ];

        $liveTotal = $card['display']['price']['total'] ?? null;
        $currency = $card['display']['price']['currency'] ?? 'LYD';

        return [
            'ok' => true,
            'status' => 200,
            'data' => [
                'session' => [
                    'search_uuid' => $searchUuid,
                    'started_at' => $startedAt,
                    'session_usable' => true,
                    'expires_hint_seconds' => (int) config('flights.session_expires_hint_seconds', 720),
                ],
                'offer' => [
                    'offer_signature' => $signature,
                    'provider_id' => $card['provider_id'] ?? $preferredProviderId,
                    'provider_code' => $card['provider_code'] ?? null,
                    'booking_session_uuid' => $searchUuid,
                    'card_payload' => $liveRaw,
                    'matched' => true,
                    'match_method' => $matchMethod,
                ],
                'price_delta' => [
                    'cached_total' => $cachedTotal,
                    'live_total' => $liveTotal,
                    'currency' => $currency,
                    'changed' => $cachedTotal !== null
                        && $liveTotal !== null
                        && (string) $cachedTotal !== (string) $liveTotal,
                ],
            ],
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $rawOffers
     * @return array{raw: array<string, mixed>, method: string}|null
     */
    private function matchOffer(string $signature, array $rawOffers, ?int $preferredProviderId): ?array
    {
        $wantCard = ['offer_signature' => $signature, 'card_payload' => []];

        // 1) offer_id form
        foreach ($rawOffers as $raw) {
            if (FlightOfferCardMapper::signaturesMatch($wantCard, $raw)) {
                $method = str_starts_with($signature, 'oid:') ? 'offer_id' : 'segment';
                $liveOid = $raw['offer_id'] ?? $raw['id'] ?? null;
                if (is_string($liveOid) && $liveOid !== '' && ! str_starts_with($signature, 'oid:')) {
                    // Prefer labeling offer_id when both match via id equality path
                    $method = FlightOfferCardMapper::signatureFromRaw($raw) === $signature
                        ? 'segment'
                        : 'offer_id';
                }

                return ['raw' => $raw, 'method' => $method];
            }
        }

        // 2) preferred provider + segment equality via recomputed signature
        foreach ($rawOffers as $raw) {
            $sig = FlightOfferCardMapper::signatureFromRaw($raw);
            if ($sig === $signature) {
                return ['raw' => $raw, 'method' => 'segment'];
            }
        }

        if ($preferredProviderId !== null) {
            foreach ($rawOffers as $raw) {
                $pid = (int) ($raw['provider_id'] ?? $raw['airline_id'] ?? 0);
                if ($pid === $preferredProviderId) {
                    $sig = FlightOfferCardMapper::signatureFromRaw($raw);
                    if ($sig !== null && str_starts_with($sig, explode('|', $signature)[0].'|')) {
                        return ['raw' => $raw, 'method' => 'provider_hint'];
                    }
                }
            }
        }

        return null;
    }

    private function cachedTotalForSignature(string $storageKey, string $signature): ?string
    {
        $entry = $this->repository->get($storageKey);
        if ($entry === null) {
            return null;
        }
        foreach ($entry['offers'] ?? [] as $offer) {
            if (! is_array($offer)) {
                continue;
            }
            if (($offer['offer_signature'] ?? null) === $signature) {
                $total = $offer['display']['price']['total'] ?? null;

                return $total !== null ? (string) $total : null;
            }
        }

        return null;
    }
}
