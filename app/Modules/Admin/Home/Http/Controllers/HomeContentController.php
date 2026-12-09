<?php

namespace App\Modules\Admin\Home\Http\Controllers;

use App\Models\FeaturedAirport;
use App\Models\HomeBanner;
use App\Models\HomeOffer;
use App\Modules\Admin\Home\Http\Requests\StoreHomeBannerRequest;
use App\Modules\Admin\Home\Http\Requests\StoreHomeOfferRequest;
use App\Modules\Admin\Home\Http\Requests\UpdateHomeBannerRequest;
use App\Modules\Admin\Home\Http\Requests\UpdateHomeOfferRequest;
use App\Modules\Admin\Home\Services\HomeAdminService;
use App\Support\Airports\AirportKey;
use App\Support\Home\HomeContentSchedule;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Inertia\Response;

class HomeContentController
{
    public function __construct(
        private readonly HomeAdminService $homeAdminService,
    ) {
    }

    public function index(Request $request): Response
    {
        $tab = $request->string('tab')->toString() === 'offers' ? 'offers' : 'banners';

        return Inertia::render('admin/home/pages/Index', [
            'tab' => $tab,
            'banners' => HomeBanner::query()
                ->orderBy('sort_order')
                ->orderBy('id')
                ->get()
                ->map(fn (HomeBanner $banner) => $this->homeAdminService->serializeBanner($banner))
                ->values(),
            'offers' => HomeOffer::query()
                ->orderBy('sort_order')
                ->orderBy('id')
                ->get()
                ->map(fn (HomeOffer $offer) => $this->homeAdminService->serializeOffer($offer))
                ->values(),
            'options' => [
                'action_types' => HomeBanner::ACTION_TYPES,
                'categories' => HomeOffer::CATEGORIES,
                'platforms' => ['ios', 'android'],
            ],
        ]);
    }

    public function createBanner(): Response
    {
        return Inertia::render('admin/home/pages/BannerForm', [
            'banner' => null,
            'options' => $this->formOptions(),
        ]);
    }

    public function storeBanner(StoreHomeBannerRequest $request): RedirectResponse
    {
        $this->homeAdminService->createBanner(
            $request->validated(),
            $request->file('image'),
        );

        return redirect()
            ->route('admin.home.index', ['tab' => 'banners'])
            ->with('success', 'Banner created successfully.');
    }

    public function editBanner(HomeBanner $banner): Response
    {
        return Inertia::render('admin/home/pages/BannerForm', [
            'banner' => $this->homeAdminService->serializeBanner($banner),
            'options' => $this->formOptions(),
        ]);
    }

    public function updateBanner(UpdateHomeBannerRequest $request, HomeBanner $banner): RedirectResponse
    {
        $this->homeAdminService->updateBanner(
            $banner,
            $request->validated(),
            $request->file('image'),
        );

        return redirect()
            ->route('admin.home.index', ['tab' => 'banners'])
            ->with('success', 'Banner updated successfully.');
    }

    public function destroyBanner(HomeBanner $banner): RedirectResponse
    {
        $this->homeAdminService->deleteBanner($banner);

        return redirect()
            ->route('admin.home.index', ['tab' => 'banners'])
            ->with('success', 'Banner deleted successfully.');
    }

    public function createOffer(): Response
    {
        return Inertia::render('admin/home/pages/OfferForm', [
            'offer' => null,
            'options' => $this->formOptions(),
        ]);
    }

    public function storeOffer(StoreHomeOfferRequest $request): RedirectResponse
    {
        $this->homeAdminService->createOffer(
            $request->validated(),
            $request->file('image'),
        );

        return redirect()
            ->route('admin.home.index', ['tab' => 'offers'])
            ->with('success', 'Offer created successfully.');
    }

    public function editOffer(HomeOffer $offer): Response
    {
        return Inertia::render('admin/home/pages/OfferForm', [
            'offer' => $this->homeAdminService->serializeOffer($offer),
            'options' => $this->formOptions(),
        ]);
    }

    public function updateOffer(UpdateHomeOfferRequest $request, HomeOffer $offer): RedirectResponse
    {
        $this->homeAdminService->updateOffer(
            $offer,
            $request->validated(),
            $request->file('image'),
        );

        return redirect()
            ->route('admin.home.index', ['tab' => 'offers'])
            ->with('success', 'Offer updated successfully.');
    }

    public function destroyOffer(HomeOffer $offer): RedirectResponse
    {
        $this->homeAdminService->deleteOffer($offer);

        return redirect()
            ->route('admin.home.index', ['tab' => 'offers'])
            ->with('success', 'Offer deleted successfully.');
    }

    /**
     * @return array{
     *   action_types: list<string>,
     *   categories: list<string>,
     *   platforms: list<string>,
     *   schedule_timezone: string,
     *   airports: list<array{code: string, name: string, city: string, country: string, label: string, featured: bool}>
     * }
     */
    private function formOptions(): array
    {
        return [
            'action_types' => HomeBanner::ACTION_TYPES,
            'categories' => HomeOffer::CATEGORIES,
            'platforms' => ['ios', 'android'],
            'schedule_timezone' => HomeContentSchedule::timezone(),
            'airports' => $this->airportOptions(),
        ];
    }

    /**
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

        return array_values(array_merge($ordered, array_values($byCode)));
    }
}
