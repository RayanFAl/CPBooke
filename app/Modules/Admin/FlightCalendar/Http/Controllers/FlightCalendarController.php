<?php

namespace App\Modules\Admin\FlightCalendar\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\FeaturedAirport;
use App\Modules\Admin\FlightCalendar\Jobs\FillFlightCalendarDayJob;
use App\Modules\Admin\FlightCalendar\Support\FlightCalendarFillProgress;
use App\Modules\Admin\FlightCalendar\Support\FlightCalendarQueueWorker;
use App\Modules\Admin\Home\Services\AdminHotelLookupService;
use App\Modules\Admin\Settings\Services\SystemSettingsAdminService;
use App\Modules\Api\Flights\Jobs\WarmFlightCalendarHintsJob;
use App\Modules\Api\Flights\Services\AgencyFlightGateway;
use App\Modules\Api\Flights\Services\FlightCacheSettings;
use App\Modules\Api\Flights\Services\FlightCalendarHintsService;
use App\Modules\Api\Flights\Services\FlightSearchCacheRepository;
use App\Modules\Api\Flights\Support\FlightSearchCacheKey;
use App\Modules\Settings\Services\SystemSettingsService;
use App\Support\Airports\AirportKey;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class FlightCalendarController extends Controller
{
    public function __construct(
        private readonly SystemSettingsService $systemSettingsService,
        private readonly SystemSettingsAdminService $systemSettingsAdminService,
        private readonly AgencyFlightGateway $agencyFlightGateway,
        private readonly AdminHotelLookupService $hotelLookupService,
    ) {
    }

    public function providerStatus(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => [
                'configured' => $this->agencyFlightGateway->resolveApiConfig() !== null,
                'base_url' => $this->systemSettingsService->hotelProviderBaseUrl(),
                'token_set' => $this->systemSettingsService->hotelProviderToken() !== null,
                'ssl_verify' => $this->systemSettingsService->providerApiSslVerify(),
                'timeout' => $this->systemSettingsService->providerApiTimeout(),
                'suggested_cities' => $this->hotelLookupService->suggestedCities(),
            ],
        ]);
    }

    public function storeProviderCredentials(Request $request): JsonResponse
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
            'message' => 'Flight Agency credentials saved.',
            'data' => [
                'configured' => $this->agencyFlightGateway->resolveApiConfig() !== null,
                'base_url' => $this->systemSettingsService->hotelProviderBaseUrl(),
                'token_set' => $this->systemSettingsService->hotelProviderToken() !== null,
                'ssl_verify' => $this->systemSettingsService->providerApiSslVerify(),
                'timeout' => $this->systemSettingsService->providerApiTimeout(),
            ],
        ]);
    }

    /**
     * One-shot agency probe so admins see the real failure without SSH.
     */
    public function testProvider(Request $request): JsonResponse
    {
        $origin = strtoupper(trim((string) $request->input('origin', 'MJI')));
        $destination = strtoupper(trim((string) $request->input('destination', 'TUN')));
        $date = trim((string) $request->input('date', ''));

        if ($date === '' || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            $date = Carbon::now('Africa/Tripoli')->addDays(7)->toDateString();
        }

        $config = $this->agencyFlightGateway->resolveApiConfig();
        if ($config === null) {
            return response()->json([
                'success' => false,
                'message' => 'Agency is not configured (missing URL or token).',
                'data' => [
                    'code' => 'provider_not_configured',
                    'ssl_verify' => $this->systemSettingsService->providerApiSslVerify(),
                    'timeout' => $this->systemSettingsService->providerApiTimeout(),
                ],
            ], 422);
        }

        $session = $this->agencyFlightGateway->createSearchSession([
            'origin' => $origin,
            'destination' => $destination,
            'date' => $date,
            'return_date' => '',
            'adults' => 1,
            'children' => 0,
            'infants' => 0,
            'cabin_class' => 'economy',
            'is_roundtrip' => false,
        ]);

        if (! ($session['ok'] ?? false)) {
            return response()->json([
                'success' => false,
                'message' => (string) ($session['error'] ?? 'Agency search failed.'),
                'data' => [
                    'code' => $session['code'] ?? 'provider_unavailable',
                    'origin' => $origin,
                    'destination' => $destination,
                    'date' => $date,
                    'ssl_verify' => $this->systemSettingsService->providerApiSslVerify(),
                    'timeout' => $this->systemSettingsService->providerApiTimeout(),
                    'base_url' => $config->base_url,
                ],
            ], 422);
        }

        $collected = $this->agencyFlightGateway->collectOffers(
            (string) $session['search_uuid'],
            false,
            null,
            min(45, (int) config('flights.agency_fill_timeout_seconds', 90)),
            is_array($session['providers'] ?? null) ? $session['providers'] : [],
        );

        $offersCount = count($collected['offers'] ?? []);
        $ok = (bool) ($collected['ok'] ?? false) && $offersCount > 0;

        return response()->json([
            'success' => $ok,
            'message' => $ok
                ? "Agency OK — {$offersCount} offer(s) for {$origin}→{$destination} on {$date}."
                : (string) ($collected['error'] ?? 'No offers returned yet.'),
            'data' => [
                'code' => $ok ? 'ok' : ($collected['code'] ?? 'provider_timeout'),
                'origin' => $origin,
                'destination' => $destination,
                'date' => $date,
                'offers_count' => $offersCount,
                'search_uuid' => $session['search_uuid'] ?? null,
                'ssl_verify' => $this->systemSettingsService->providerApiSslVerify(),
                'timeout' => $this->systemSettingsService->providerApiTimeout(),
                'base_url' => $config->base_url,
            ],
        ], $ok ? 200 : 422);
    }

    public function index(Request $request, FlightCalendarHintsService $hints): Response
    {
        $airportOptions = $this->airportOptions();
        $validCodes = collect($airportOptions)->pluck('code')->filter()->values()->all();

        $origin = strtoupper(trim((string) $request->query('origin', 'MJI')));
        $destination = strtoupper(trim((string) $request->query('destination', 'TUN')));
        $month = trim((string) $request->query('month', Carbon::now('Africa/Tripoli')->format('Y-m')));
        $cabin = strtolower(trim((string) $request->query('cabin_class', 'economy')));
        $adults = max(1, (int) $request->query('adults', 1));

        if (! preg_match('/^\d{4}-\d{2}$/', $month)) {
            $month = Carbon::now('Africa/Tripoli')->format('Y-m');
        }
        if (! in_array($cabin, ['economy', 'business', 'first', 'all'], true)) {
            $cabin = 'economy';
        }

        if ($validCodes !== []) {
            if (! in_array($origin, $validCodes, true)) {
                $origin = in_array('MJI', $validCodes, true) ? 'MJI' : $validCodes[0];
            }
            if (! in_array($destination, $validCodes, true) || $destination === $origin) {
                $destination = in_array('TUN', $validCodes, true) && 'TUN' !== $origin
                    ? 'TUN'
                    : (collect($validCodes)->first(fn (string $code): bool => $code !== $origin) ?? $origin);
            }
        }

        $result = $hints->hintsForMonth([
            'origin' => $origin,
            'destination' => $destination,
            'month' => $month,
            'cabin_class' => $cabin,
            'adults' => $adults,
            'children' => 0,
            'infants' => 0,
        ]);

        $hintMap = is_array($result['data']['hints'] ?? null) ? $result['data']['hints'] : [];
        $priced = 0;
        $days = [];
        foreach ($hintMap as $date => $price) {
            $has = is_numeric($price);
            if ($has) {
                $priced++;
            }
            $days[] = [
                'date' => $date,
                'day' => (int) substr((string) $date, -2),
                'price' => $has ? (float) $price : null,
                'has_search_cache' => $this->hasSearchCache($origin, $destination, (string) $date, $cabin, $adults),
            ];
        }

        return Inertia::render('admin/flight-calendar/pages/Index', [
            'filters' => [
                'origin' => $origin,
                'destination' => $destination,
                'month' => $month,
                'cabin_class' => $cabin,
                'adults' => $adults,
            ],
            'airports' => $airportOptions,
            'currency' => $result['data']['currency'] ?? 'LYD',
            'meta' => $result['data']['meta'] ?? [],
            'days' => $days,
            'stats' => [
                'priced' => $priced,
                'total' => count($days),
                'missing' => max(0, count($days) - $priced),
            ],
            'fillProgress' => FlightCalendarFillProgress::refreshIfStale(),
            'cacheInfo' => app(FlightCacheSettings::class)->snapshot(),
            'queue' => FlightCalendarQueueWorker::snapshot(),
        ]);
    }

    public function runQueue(Request $request): RedirectResponse
    {
        $result = FlightCalendarQueueWorker::kick(
            maxTimeSeconds: (int) $request->input('max_time', FlightCalendarQueueWorker::SLICE_SECONDS),
            force: $request->boolean('force'),
        );

        $redirect = redirect()->back();

        // Auto-drain polls should not spam flash toasts.
        if ($request->boolean('silent')) {
            return $redirect;
        }

        return $redirect->with('success', $result['message']);
    }

    public function updateCacheSettings(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'calendar_ttl_days' => ['required', 'integer', 'min:1', 'max:90'],
            'search_ttl_hours' => ['required', 'integer', 'min:1', 'max:72'],
            'stale_days' => ['required', 'integer', 'min:1', 'max:30'],
            'fresh_hours' => ['required', 'integer', 'min:1', 'max:24'],
            'swr_enabled' => ['nullable', 'boolean'],
            'async_miss_enabled' => ['nullable', 'boolean'],
            'async_miss_poll_after_ms' => ['nullable', 'integer', 'min:200', 'max:60000'],
            'warm_enabled' => ['nullable', 'boolean'],
            'warm_days' => ['nullable', 'integer', 'min:1', 'max:60'],
            'warm_routes_text' => ['nullable', 'string', 'max:4000'],
        ]);

        $data['swr_enabled'] = $request->boolean('swr_enabled');
        $data['async_miss_enabled'] = $request->boolean('async_miss_enabled');
        $data['warm_enabled'] = $request->boolean('warm_enabled');
        if (! array_key_exists('warm_days', $data) || $data['warm_days'] === null) {
            unset($data['warm_days']);
        }
        if (! array_key_exists('async_miss_poll_after_ms', $data) || $data['async_miss_poll_after_ms'] === null) {
            unset($data['async_miss_poll_after_ms']);
        }
        $data['warm_routes_text'] = (string) ($data['warm_routes_text'] ?? '');

        $snapshot = app(FlightCacheSettings::class)->update(
            $data,
            $request->user()?->id,
        );

        $warmLabel = $snapshot['warm_enabled'] ? 'warm ON' : 'warm OFF';
        $routesCount = count($snapshot['warm_routes'] ?? []);

        return redirect()
            ->back()
            ->with(
                'success',
                "Cache updated: calendar {$snapshot['calendar_ttl_label']}, search {$snapshot['search_ttl_label']}, fresh {$snapshot['fresh_label']}, {$warmLabel} ({$routesCount} routes).",
            );
    }

    public function warmNow(Request $request): RedirectResponse
    {
        $settings = app(FlightCacheSettings::class);
        if (! $settings->warmEnabled()) {
            return redirect()
                ->back()
                ->with('success', 'Turn on nightly warm in Cache settings first, then try again.');
        }

        WarmFlightCalendarHintsJob::dispatch();
        $kick = FlightCalendarQueueWorker::kick(force: true);

        return redirect()
            ->back()
            ->with(
                'success',
                "Warm started for {$settings->warmDays()} day(s). Keep this page open. {$kick['message']}",
            );
    }

    public function fill(Request $request): RedirectResponse
    {
        $codes = collect($this->airportOptions())->pluck('code')->filter()->values()->all();

        $data = $request->validate([
            'origin' => ['required', 'string', 'size:3', Rule::in($codes)],
            'destination' => ['required', 'string', 'size:3', Rule::in($codes), 'different:origin'],
            'month' => ['required', 'regex:/^\d{4}-\d{2}$/'],
            'cabin_class' => ['required', 'in:economy,business,first,all'],
            'adults' => ['required', 'integer', 'min:1', 'max:9'],
            'delay' => ['nullable', 'integer', 'min:5', 'max:120'],
            'skip_existing' => ['nullable', 'boolean'],
            'from_day' => ['nullable', 'integer', 'min:1', 'max:31'],
            'to_day' => ['nullable', 'integer', 'min:1', 'max:31'],
        ]);

        $origin = strtoupper(trim($data['origin']));
        $destination = strtoupper(trim($data['destination']));
        $month = $data['month'];
        $cabin = $data['cabin_class'];
        $adults = (int) $data['adults'];
        $delay = max(5, (int) ($data['delay'] ?? 25));
        $skipExisting = filter_var($data['skip_existing'] ?? true, FILTER_VALIDATE_BOOL);
        $fromDay = max(1, (int) ($data['from_day'] ?? 1));

        $start = Carbon::createFromFormat('Y-m', $month, 'UTC')->startOfMonth();
        $toDay = min((int) ($data['to_day'] ?? $start->daysInMonth), $start->daysInMonth);
        $fromDay = min($fromDay, $toDay);

        $hints = app(FlightCalendarHintsService::class);
        $existing = $hints->hintsForMonth([
            'origin' => $origin,
            'destination' => $destination,
            'month' => $month,
            'cabin_class' => $cabin,
            'adults' => $adults,
        ]);
        $hintMap = is_array($existing['data']['hints'] ?? null) ? $existing['data']['hints'] : [];

        $queued = 0;
        $skipped = 0;
        $offset = 0;
        $queuedDates = [];

        for ($day = $fromDay; $day <= $toDay; $day++) {
            $date = sprintf('%s-%02d', $month, $day);
            if ($skipExisting && is_numeric($hintMap[$date] ?? null)) {
                $skipped++;
                continue;
            }

            FillFlightCalendarDayJob::dispatch([
                'origin' => $origin,
                'destination' => $destination,
                'date' => $date,
                'adults' => $adults,
                'children' => 0,
                'infants' => 0,
                'cabin_class' => $cabin,
            ])->delay(now()->addSeconds($offset));

            $queuedDates[] = $date;
            $offset += $delay;
            $queued++;
        }

        FlightCalendarFillProgress::start(
            $origin,
            $destination,
            $month,
            $queued,
            $skipped,
            $queuedDates,
        );

        $workerMessage = '';
        if ($queued > 0) {
            // Drain a short in-process slice; the open calendar page continues automatically.
            $kick = FlightCalendarQueueWorker::kick(force: true);
            $workerMessage = ' '.$kick['message'];
        }

        $flash = $queued > 0
            ? "Filling {$queued} day(s) (skipped {$skipped}). Keep this page open.{$workerMessage}"
            : "Nothing to fill — skipped {$skipped} day(s) already priced.";

        return redirect()
            ->route('admin.flight-calendar.index', [
                'origin' => $origin,
                'destination' => $destination,
                'month' => $month,
                'cabin_class' => $cabin,
                'adults' => $adults,
            ])
            ->with('success', $flash);
    }

    /**
     * Featured airports first, then remaining IATA airports from booknow_airports.
     *
     * @return list<array{code: string, name: string, city: string, country: string, label: string, featured: bool}>
     */
    private function airportOptions(): array
    {
        if (! Schema::hasTable('booknow_airports')) {
            return [];
        }

        $featuredCodes = [];
        if (Schema::hasTable('featured_airports')) {
            foreach (FeaturedAirport::query()->orderBy('sort_order')->get(['airport_key']) as $row) {
                $parsed = AirportKey::parse((string) $row->airport_key);
                if ($parsed !== null && $parsed['type'] === 'IATA') {
                    $featuredCodes[] = $parsed['value'];
                }
            }
        }

        $rows = DB::table('booknow_airports')
            ->whereNotNull('iata_code')
            ->where('iata_code', '!=', '')
            ->orderBy('iata_code')
            ->get([
                'iata_code',
                'name_en',
                'city_en',
                'country_name_en',
            ]);

        $featuredSet = array_flip($featuredCodes);
        $byCode = [];
        foreach ($rows as $row) {
            $code = strtoupper(trim((string) $row->iata_code));
            if (strlen($code) !== 3) {
                continue;
            }
            $name = (string) ($row->name_en ?? $code);
            $city = (string) ($row->city_en ?? '');
            $country = (string) ($row->country_name_en ?? '');
            $byCode[$code] = [
                'code' => $code,
                'name' => $name,
                'city' => $city,
                'country' => $country,
                'label' => trim($code.' — '.$name.($city !== '' ? ' · '.$city : '')),
                'featured' => isset($featuredSet[$code]),
            ];
        }

        $ordered = [];
        foreach ($featuredCodes as $code) {
            if (isset($byCode[$code])) {
                $ordered[] = $byCode[$code];
                unset($byCode[$code]);
            }
        }
        foreach ($byCode as $item) {
            $ordered[] = $item;
        }

        return $ordered;
    }

    private function hasSearchCache(
        string $origin,
        string $destination,
        string $date,
        string $cabin,
        int $adults,
    ): bool {
        $criteria = FlightSearchCacheKey::normalize([
            'origin' => $origin,
            'destination' => $destination,
            'date' => $date,
            'adults' => $adults,
            'children' => 0,
            'infants' => 0,
            'cabin_class' => $cabin,
        ]);

        $entry = app(FlightSearchCacheRepository::class)->get($criteria['storage_key']);

        return is_array($entry)
            && is_array($entry['offers'] ?? null)
            && ($entry['offers'] ?? []) !== [];
    }
}
