<?php

namespace App\Modules\Admin\FlightCalendar\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Admin\FlightCalendar\Services\FlightSearchCacheBrowserService;
use App\Modules\Api\Flights\Services\FlightCacheSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class FlightSearchCacheController extends Controller
{
    public function index(Request $request, FlightSearchCacheBrowserService $browser): Response
    {
        $q = trim((string) $request->query('q', ''));
        $listing = $browser->list($q !== '' ? $q : null);

        return Inertia::render('admin/flight-calendar/pages/SearchCache', [
            'filters' => [
                'q' => $q,
            ],
            'listing' => $listing,
            'cacheInfo' => app(FlightCacheSettings::class)->snapshot(),
        ]);
    }

    public function refresh(Request $request, FlightSearchCacheBrowserService $browser): RedirectResponse
    {
        $data = $request->validate([
            'cache_key' => ['required', 'string', 'max:255'],
        ]);

        $result = $browser->refresh((string) $data['cache_key']);

        return redirect()
            ->back()
            ->with($result['ok'] ? 'success' : 'error', $result['message']);
    }

    public function destroy(Request $request, FlightSearchCacheBrowserService $browser): RedirectResponse
    {
        $data = $request->validate([
            'cache_key' => ['required', 'string', 'max:255'],
        ]);

        $result = $browser->forget((string) $data['cache_key']);

        return redirect()
            ->back()
            ->with($result['ok'] ? 'success' : 'error', $result['message']);
    }
}
