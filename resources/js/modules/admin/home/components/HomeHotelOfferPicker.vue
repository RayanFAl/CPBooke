<script setup>
import { computed, onMounted, reactive, ref, watch } from 'vue';
import AgencyProviderCredentialsForm from '../../components/AgencyProviderCredentialsForm.vue';
import { useAdminLocale } from '../../composables/useAdminLocale';
import SmartDateRangePicker from './SmartDateRangePicker.vue';

const props = defineProps({
    modelValue: { type: String, default: '' },
});

const emit = defineEmits(['update:modelValue', 'hotel-image']);

const { t, isArabic } = useAdminLocale();

const configured = ref(null);
const busy = ref('');
const error = ref('');
const step = ref(1);

const cityQuery = ref('');
const cities = ref([]);
const suggestedCities = ref([]);
const cityPickerOpen = ref(true);
const hotels = ref([]);
const hotelFilter = ref('');
const offers = ref([]);
const selectedOfferLabel = ref('');
const selectedHotelImage = ref('');

const selected = reactive({
    city: '',
    city_ar: '',
    city_id: '',
    country: '',
    hotel_id: '',
    hotel_name: '',
    source: '',
    offer_id: '',
    check_in: '',
    check_out: '',
});

const safeImageUrl = (url) => {
    const raw = String(url || '').trim();
    if (!raw) return '';
    try {
        return encodeURI(decodeURI(raw));
    } catch {
        return raw.replace(/ /g, '%20');
    }
};

const csrfToken = () => document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';

const defaultDates = () => {
    const inDate = new Date();
    inDate.setDate(inDate.getDate() + 1);
    const outDate = new Date(inDate);
    outDate.setDate(outDate.getDate() + 2);
    const fmt = (d) => d.toISOString().slice(0, 10);
    return { check_in: fmt(inDate), check_out: fmt(outDate) };
};

const cityDisplay = (city) => {
    if (!city) return '';
    if (isArabic.value) return city.city_ar || city.city;
    return city.city || city.city_ar || '';
};

const selectedCityLabel = computed(() => {
    if (!selected.city && !selected.city_ar) return '';
    return cityDisplay({ city: selected.city, city_ar: selected.city_ar });
});

const isReady = computed(() => Boolean(selected.hotel_id && selected.city_id));

const filteredSuggestedCities = computed(() => {
    const q = cityQuery.value.trim().toLowerCase();
    if (!q) return suggestedCities.value;
    return suggestedCities.value.filter((city) => {
        const hay = `${city.city || ''} ${city.city_ar || ''} ${city.country || ''}`.toLowerCase();
        return hay.includes(q);
    });
});

const agencyCities = computed(() => {
    const suggestedIds = new Set(filteredSuggestedCities.value.map((c) => String(c.city_id)));
    return cities.value.filter((city) => !suggestedIds.has(String(city.city_id)));
});

const filteredHotels = computed(() => {
    const q = hotelFilter.value.trim().toLowerCase();
    if (!q) return hotels.value;
    return hotels.value.filter((hotel) => String(hotel.hotel_name || '').toLowerCase().includes(q));
});

const parsePayload = (raw) => {
    if (!raw || !String(raw).trim()) return {};
    try {
        const parsed = JSON.parse(raw);
        return parsed && typeof parsed === 'object' && !Array.isArray(parsed) ? parsed : {};
    } catch {
        return {};
    }
};

const hydrateFromModel = () => {
    const parsed = parsePayload(props.modelValue);
    selected.city = String(parsed.city ?? '');
    selected.city_ar = String(parsed.city_ar ?? '');
    selected.city_id = String(parsed.city_id ?? parsed.cityId ?? '');
    selected.country = String(parsed.country ?? '');
    selected.hotel_id = String(parsed.hotel_id ?? parsed.hotelId ?? '');
    selected.hotel_name = String(parsed.hotel_name ?? parsed.hotelName ?? '');
    selected.source = String(parsed.source ?? '');
    selected.offer_id = String(parsed.offer_id ?? parsed.offerId ?? parsed.rate_key ?? '');
    selected.check_in = String(parsed.check_in ?? parsed.checkIn ?? '').slice(0, 10);
    selected.check_out = String(parsed.check_out ?? parsed.checkOut ?? '').slice(0, 10);

    if (!selected.check_in || !selected.check_out) {
        const defaults = defaultDates();
        if (!selected.check_in) selected.check_in = defaults.check_in;
        if (!selected.check_out) selected.check_out = defaults.check_out;
    }

    cityQuery.value = '';
    cities.value = [];
    cityPickerOpen.value = !selected.city_id;

    // Hotel already chosen → room step. Do not bounce back to hotel list after emitPayload.
    if (selected.hotel_id) {
        step.value = 3;
    } else if (selected.city_id && hotels.value.length) {
        step.value = 2;
    } else if (selected.city_id) {
        step.value = 1;
        cityPickerOpen.value = false;
    } else {
        step.value = 1;
    }
};

const emitPayload = () => {
    const payload = {};
    if (selected.hotel_id) payload.hotel_id = selected.hotel_id;
    if (selected.hotel_name) payload.hotel_name = selected.hotel_name;
    if (selected.city) payload.city = selected.city;
    if (selected.city_id) payload.city_id = selected.city_id;
    if (selected.check_in) payload.check_in = selected.check_in;
    if (selected.check_out) payload.check_out = selected.check_out;
    if (selected.offer_id) payload.offer_id = selected.offer_id;
    if (selected.source) payload.source = selected.source;

    const serialized = Object.keys(payload).length ? JSON.stringify(payload) : '';
    if (serialized !== (props.modelValue ?? '')) {
        emit('update:modelValue', serialized);
    }
};

const apiFetch = async (url, options = {}) => {
    const response = await fetch(url, {
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': csrfToken(),
            'X-Requested-With': 'XMLHttpRequest',
            ...(options.headers || {}),
        },
        ...options,
    });
    const body = await response.json().catch(() => ({}));
    return { response, body };
};

const loadStatus = async () => {
    try {
        const { body } = await apiFetch(route('admin.home.hotel-lookup.status'));
        configured.value = Boolean(body?.data?.configured);
        suggestedCities.value = Array.isArray(body?.data?.suggested_cities)
            ? body.data.suggested_cities
            : [];
    } catch {
        configured.value = false;
        suggestedCities.value = [];
    }
};

const onCredentialsSaved = (data = {}) => {
    configured.value = Boolean(data.configured);
};

let cityTimer = null;
const searchCities = () => {
    clearTimeout(cityTimer);
    cityTimer = setTimeout(async () => {
        const q = cityQuery.value.trim();
        if (q.length < 2) {
            cities.value = [];
            return;
        }
        busy.value = 'cities';
        error.value = '';
        try {
            const { response, body } = await apiFetch(
                `${route('admin.home.hotel-lookup.cities')}?q=${encodeURIComponent(q)}`,
            );
            if (!response.ok || body.success === false) {
                error.value = body.message || t('Could not find cities. Try another spelling.');
                cities.value = [];
                return;
            }
            cities.value = body.data?.cities ?? [];
        } catch {
            error.value = t('Could not find cities. Try another spelling.');
            cities.value = [];
        } finally {
            busy.value = '';
        }
    }, 300);
};

const pickCity = (city) => {
    selected.city = city.city;
    selected.city_ar = city.city_ar || '';
    selected.city_id = String(city.city_id);
    selected.country = city.country || '';
    selected.hotel_id = '';
    selected.hotel_name = '';
    selected.source = '';
    selected.offer_id = '';
    selectedOfferLabel.value = '';
    selectedHotelImage.value = '';
    hotels.value = [];
    offers.value = [];
    cities.value = [];
    cityQuery.value = '';
    cityPickerOpen.value = false;
    step.value = 1;
    emitPayload();
};

const changeCity = () => {
    cityQuery.value = '';
    cities.value = [];
    cityPickerOpen.value = true;
};

const searchHotels = async () => {
    if (!selected.city_id || !selected.city || !selected.check_in || !selected.check_out) {
        error.value = t('Choose a city and the stay dates first.');
        return;
    }
    busy.value = 'hotels';
    error.value = '';
    hotels.value = [];
    hotelFilter.value = '';
    offers.value = [];
    selected.hotel_id = '';
    selected.hotel_name = '';
    selected.offer_id = '';
    selectedOfferLabel.value = '';
    try {
        const { response, body } = await apiFetch(route('admin.home.hotel-lookup.hotels'), {
            method: 'POST',
            body: JSON.stringify({
                city: selected.city,
                city_id: selected.city_id,
                check_in: selected.check_in,
                check_out: selected.check_out,
                adults: 2,
            }),
        });
        if (!response.ok || body.success === false) {
            error.value = body.message || t('No hotels found. Change dates and try again.');
            return;
        }
        hotels.value = body.data?.hotels ?? [];
        if (hotels.value.length === 0) {
            error.value = t('No hotels found. Change dates and try again.');
            return;
        }
        step.value = 2;
    } catch {
        error.value = t('No hotels found. Change dates and try again.');
    } finally {
        busy.value = '';
    }
};

const pickHotel = async (hotel) => {
    selected.hotel_id = String(hotel.hotel_id);
    selected.hotel_name = hotel.hotel_name || '';
    selected.source = hotel.source || '';
    selected.offer_id = '';
    selectedOfferLabel.value = '';
    selectedHotelImage.value = safeImageUrl(hotel.image_url);
    if (hotel.city_id) selected.city_id = String(hotel.city_id);
    if (hotel.city) selected.city = hotel.city;
    if (selectedHotelImage.value) {
        emit('hotel-image', selectedHotelImage.value);
    }

    // Move to rooms first so hydrateFromModel (from emitPayload) cannot leave us on hotel list.
    step.value = 3;
    offers.value = Array.isArray(hotel.offers) ? hotel.offers : [];
    emitPayload();

    if (offers.value.length > 0) {
        return;
    }

    busy.value = 'offers';
    error.value = '';
    try {
        const params = new URLSearchParams({
            hotel_id: selected.hotel_id,
            city_id: selected.city_id,
            city: selected.city,
            check_in: selected.check_in,
            check_out: selected.check_out,
        });
        if (selected.source) params.set('source', selected.source);
        const { response, body } = await apiFetch(
            `${route('admin.home.hotel-lookup.offers')}?${params.toString()}`,
        );
        if (!response.ok || body.success === false) {
            offers.value = [];
            error.value = body.message || t('Could not load rooms for this hotel.');
            return;
        }
        offers.value = body.data?.offers ?? [];
    } catch {
        offers.value = [];
        error.value = t('Could not load rooms for this hotel.');
    } finally {
        busy.value = '';
        step.value = 3;
    }
};

const pickOffer = (offer) => {
    selected.offer_id = String(offer.offer_id);
    selectedOfferLabel.value = offer.label || '';
    emitPayload();
};

const skipOffer = () => {
    selected.offer_id = '';
    selectedOfferLabel.value = '';
    emitPayload();
};

const goStep = (n) => {
    step.value = n;
    error.value = '';
};

const resetAll = () => {
    selected.city = '';
    selected.city_ar = '';
    selected.city_id = '';
    selected.country = '';
    selected.hotel_id = '';
    selected.hotel_name = '';
    selected.source = '';
    selected.offer_id = '';
    selectedOfferLabel.value = '';
    selectedHotelImage.value = '';
    cityQuery.value = '';
    cities.value = [];
    cityPickerOpen.value = true;
    hotels.value = [];
    offers.value = [];
    const defaults = defaultDates();
    selected.check_in = defaults.check_in;
    selected.check_out = defaults.check_out;
    step.value = 1;
    emit('update:modelValue', '');
};

watch(() => props.modelValue, hydrateFromModel, { immediate: true });
watch(() => [selected.check_in, selected.check_out], () => emitPayload());
onMounted(loadStatus);
</script>

<template>
    <div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
        <div class="border-b border-slate-100 bg-slate-50 px-4 py-3">
            <p class="text-base font-semibold text-slate-950">{{ t('Link this promo to a hotel') }}</p>
            <p class="mt-1 text-sm text-slate-600">
                {{ t('3 simple steps: city → hotel → room (optional). Guest taps the promo and opens that hotel.') }}
            </p>
        </div>

        <div class="m-4">
            <AgencyProviderCredentialsForm
                v-model="configured"
                :status-url="route('admin.home.hotel-lookup.status')"
                :save-url="route('admin.home.hotel-lookup.credentials')"
                @saved="onCredentialsSaved"
            />
        </div>

        <!-- Ready summary -->
        <div v-if="isReady" class="m-4 overflow-hidden rounded-xl border border-emerald-200 bg-emerald-50">
            <div class="flex gap-3 p-3">
                <img
                    v-if="selectedHotelImage"
                    :src="selectedHotelImage"
                    alt=""
                    class="h-20 w-24 shrink-0 rounded-lg object-cover"
                    referrerpolicy="no-referrer"
                    @error="selectedHotelImage = ''"
                >
                <div class="min-w-0 flex-1 py-0.5">
                    <p class="text-sm font-semibold text-emerald-900">{{ t('Ready — this promo will open:') }}</p>
                    <p class="mt-1 text-base font-medium text-slate-950">{{ selected.hotel_name }}</p>
                    <p class="mt-1 text-sm text-slate-700">
                        {{ selectedCityLabel }}
                        · {{ selected.check_in }} → {{ selected.check_out }}
                    </p>
                    <p class="mt-1 text-sm text-slate-600">
                        {{ selected.offer_id
                            ? `${t('Room')}: ${selectedOfferLabel || selected.offer_id}`
                            : t('Any available room') }}
                    </p>
                </div>
            </div>
            <div class="border-t border-emerald-200 px-3 py-2">
                <button type="button" class="text-sm font-medium text-emerald-800 underline" @click="resetAll">
                    {{ t('Change selection') }}
                </button>
            </div>
        </div>

        <!-- Steps -->
        <div class="flex gap-2 border-b border-slate-100 px-4 py-3">
            <button
                v-for="n in 3"
                :key="n"
                type="button"
                class="flex-1 rounded-xl px-2 py-2 text-sm font-medium transition"
                :class="step === n
                    ? 'bg-slate-900 text-white'
                    : 'bg-slate-100 text-slate-600 hover:bg-slate-200'"
                @click="goStep(n)"
            >
                <span class="opacity-70">{{ n }}.</span>
                {{ n === 1 ? t('City & dates') : n === 2 ? t('Hotel') : t('Room') }}
            </button>
        </div>

        <div class="space-y-4 p-4">
            <!-- Step 1 -->
            <div v-show="step === 1" class="space-y-4">
                <div>
                    <label class="mb-1.5 block text-sm font-semibold text-slate-900">
                        1) {{ t('Where is the hotel?') }}
                    </label>

                    <div
                        v-if="selected.city_id && !cityPickerOpen"
                        class="flex items-center justify-between gap-3 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3"
                    >
                        <div class="min-w-0">
                            <p class="text-sm font-semibold text-slate-950">{{ selectedCityLabel }}</p>
                            <p v-if="selected.country" class="text-xs text-slate-500">{{ selected.country }}</p>
                        </div>
                        <button
                            type="button"
                            class="shrink-0 text-sm font-medium text-[#2f6db8] hover:underline"
                            @click="changeCity"
                        >
                            {{ t('Change') }}
                        </button>
                    </div>

                    <template v-else>
                        <p class="mb-2 text-xs text-slate-500">
                            {{ t('Pick from the list, or type to find any other city.') }}
                        </p>
                        <input
                            v-model="cityQuery"
                            type="search"
                            class="w-full rounded-xl border border-slate-300 px-3 py-3 text-base"
                            :placeholder="t('Search city…')"
                            :disabled="configured === false"
                            @input="searchCities"
                        >
                        <div v-if="busy === 'cities'" class="mt-2 text-sm text-slate-500">{{ t('Searching…') }}</div>
                        <div
                            v-if="filteredSuggestedCities.length || agencyCities.length"
                            class="mt-2 max-h-56 overflow-auto rounded-xl border border-slate-200"
                        >
                            <button
                                v-for="city in filteredSuggestedCities"
                                :key="`s-${city.city_id}`"
                                type="button"
                                class="flex w-full items-center justify-between gap-3 border-b border-slate-100 px-4 py-2.5 text-left last:border-b-0 hover:bg-slate-50"
                                :disabled="configured === false"
                                @click="pickCity(city)"
                            >
                                <span class="text-sm font-medium text-slate-900">{{ cityDisplay(city) }}</span>
                                <span v-if="city.country" class="text-xs text-slate-400">{{ city.country }}</span>
                            </button>
                            <button
                                v-for="city in agencyCities"
                                :key="`a-${city.city_id}`"
                                type="button"
                                class="flex w-full items-center justify-between gap-3 border-b border-slate-100 px-4 py-2.5 text-left last:border-b-0 hover:bg-slate-50"
                                @click="pickCity(city)"
                            >
                                <span class="text-sm font-medium text-slate-900">{{ cityDisplay(city) }}</span>
                                <span v-if="city.country" class="text-xs text-slate-400">{{ city.country }}</span>
                            </button>
                        </div>
                        <p
                            v-else-if="cityQuery.trim() && busy !== 'cities'"
                            class="mt-2 rounded-xl border border-dashed border-slate-200 px-4 py-5 text-center text-sm text-slate-500"
                        >
                            {{ t('No cities match this filter.') }}
                        </p>
                    </template>
                </div>

                <SmartDateRangePicker
                    v-model:check-in="selected.check_in"
                    v-model:check-out="selected.check_out"
                />

                <button
                    type="button"
                    class="w-full rounded-xl bg-slate-900 px-4 py-3 text-base font-semibold text-white disabled:opacity-40"
                    :disabled="configured === false || busy === 'hotels' || !selected.city_id"
                    @click="searchHotels"
                >
                    {{ busy === 'hotels' ? t('Searching hotels…') : t('Next: show hotels') }}
                </button>
            </div>

            <!-- Step 2 -->
            <div v-show="step === 2" class="space-y-3">
                <div class="flex items-center justify-between gap-2">
                    <p class="text-sm font-semibold text-slate-900">2) {{ t('Choose the hotel') }}</p>
                    <button type="button" class="text-sm text-[#2f6db8] hover:underline" @click="goStep(1)">
                        {{ t('Back') }}
                    </button>
                </div>
                <p class="text-sm text-slate-600">
                    {{ selectedCityLabel }} · {{ selected.check_in }} → {{ selected.check_out }}
                </p>

                <div v-if="!hotels.length" class="rounded-xl border border-dashed border-slate-200 px-4 py-8 text-center text-sm text-slate-500">
                    {{ t('No hotel list yet. Go back and tap “Next: show hotels”.') }}
                </div>

                <template v-else>
                <input
                    v-model="hotelFilter"
                    type="search"
                    class="w-full rounded-xl border border-slate-300 px-3 py-2.5 text-sm"
                    :placeholder="t('Filter hotels by name…')"
                >
                <p class="text-xs text-slate-500">{{ filteredHotels.length }} / {{ hotels.length }}</p>
                <div class="max-h-72 overflow-auto rounded-xl border border-slate-200">
                    <button
                        v-for="hotel in filteredHotels"
                        :key="hotel.hotel_id"
                        type="button"
                        class="flex w-full items-center gap-3 border-b border-slate-100 px-4 py-3.5 text-left last:border-b-0 hover:bg-slate-50"
                        :class="selected.hotel_id === String(hotel.hotel_id) ? 'bg-emerald-50' : ''"
                        @click="pickHotel(hotel)"
                    >
                        <img
                            v-if="safeImageUrl(hotel.image_url)"
                            :src="safeImageUrl(hotel.image_url)"
                            alt=""
                            class="h-16 w-16 shrink-0 rounded-lg bg-slate-100 object-cover"
                            referrerpolicy="no-referrer"
                            loading="lazy"
                            @error="$event.target.style.display = 'none'"
                        >
                        <div
                            v-else
                            class="flex h-16 w-16 shrink-0 items-center justify-center rounded-lg bg-slate-100 text-xs text-slate-400"
                        >
                            {{ t('No photo') }}
                        </div>
                        <div class="min-w-0 flex-1">
                            <p class="truncate text-base font-semibold text-slate-950">{{ hotel.hotel_name }}</p>
                            <p class="text-sm text-slate-500">{{ t('Tap to select') }}</p>
                        </div>
                    </button>
                    <p v-if="!filteredHotels.length" class="px-4 py-6 text-center text-sm text-slate-500">
                        {{ t('No hotels match this name.') }}
                    </p>
                </div>
                </template>
            </div>

            <!-- Step 3 -->
            <div v-show="step === 3" class="space-y-3">
                <div class="flex items-center justify-between gap-2">
                    <p class="text-sm font-semibold text-slate-900">3) {{ t('Room offer (optional)') }}</p>
                    <button type="button" class="text-sm text-[#2f6db8] hover:underline" @click="goStep(2)">
                        {{ t('Back') }}
                    </button>
                </div>
                <p class="text-sm text-slate-600">
                    {{ selected.hotel_name || t('Select a hotel first') }}
                </p>
                <p class="rounded-xl bg-slate-50 px-3 py-2 text-sm text-slate-600">
                    {{ t('You can skip this. The app will open the hotel and pick the first available room.') }}
                </p>

                <div v-if="busy === 'offers'" class="text-sm text-slate-500">{{ t('Loading rooms…') }}</div>

                <div v-if="offers.length" class="max-h-56 overflow-auto rounded-xl border border-slate-200">
                    <button
                        v-for="offer in offers"
                        :key="offer.offer_id"
                        type="button"
                        class="flex w-full items-center justify-between gap-3 border-b border-slate-100 px-4 py-3 text-left last:border-b-0 hover:bg-slate-50"
                        :class="selected.offer_id === String(offer.offer_id) ? 'bg-emerald-50' : ''"
                        @click="pickOffer(offer)"
                    >
                        <span class="text-sm font-medium text-slate-900">{{ offer.label }}</span>
                        <span v-if="offer.price != null" class="shrink-0 text-sm text-slate-600">
                            {{ offer.price }}{{ offer.currency ? ` ${offer.currency}` : '' }}
                        </span>
                    </button>
                </div>

                <button
                    type="button"
                    class="w-full rounded-xl border border-slate-300 bg-white px-4 py-3 text-base font-medium text-slate-800"
                    @click="skipOffer"
                >
                    {{ t('Skip — any available room') }}
                </button>
            </div>

            <p v-if="error" class="rounded-xl bg-rose-50 px-3 py-2 text-sm text-rose-700">{{ error }}</p>
        </div>
    </div>
</template>
