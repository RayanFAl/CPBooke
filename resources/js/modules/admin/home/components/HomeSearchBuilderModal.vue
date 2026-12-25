<script setup>
import { computed, onMounted, reactive, ref, watch } from 'vue';
import AirportCodePicker from '../../flight-calendar/components/AirportCodePicker.vue';
import { useAdminLocale } from '../../composables/useAdminLocale';
import SmartDateRangePicker from './SmartDateRangePicker.vue';

const props = defineProps({
    open: { type: Boolean, default: false },
    actionType: { type: String, required: true },
    modelValue: { type: String, default: '' },
    airports: { type: Array, default: () => [] },
});

const emit = defineEmits(['update:open', 'update:modelValue']);

const { t, isArabic } = useAdminLocale();

const ESIM_COUNTRIES = [
    { code: 'TR', en: 'Turkey', ar: 'تركيا' },
    { code: 'TN', en: 'Tunisia', ar: 'تونس' },
    { code: 'LY', en: 'Libya', ar: 'ليبيا' },
    { code: 'EG', en: 'Egypt', ar: 'مصر' },
    { code: 'MA', en: 'Morocco', ar: 'المغرب' },
    { code: 'AE', en: 'United Arab Emirates', ar: 'الإمارات' },
    { code: 'SA', en: 'Saudi Arabia', ar: 'السعودية' },
    { code: 'FR', en: 'France', ar: 'فرنسا' },
    { code: 'IT', en: 'Italy', ar: 'إيطاليا' },
    { code: 'DE', en: 'Germany', ar: 'ألمانيا' },
    { code: 'GB', en: 'United Kingdom', ar: 'بريطانيا' },
    { code: 'US', en: 'United States', ar: 'أمريكا' },
];

const flight = reactive({
    origin: '',
    destination: '',
    trip_type: 'oneWay',
    depart_date: '',
    return_date: '',
    adults: '1',
    travel_class: 'Economy',
});

const hotel = reactive({
    city: '',
    city_ar: '',
    city_id: '',
    check_in: '',
    check_out: '',
});

const esim = reactive({
    esimCountry: '',
});

const insurance = reactive({
    destination: '',
    start_date: '',
    end_date: '',
});

const suggestedCities = ref([]);
const cityFilter = ref('');
const cityPickerOpen = ref(true);
const countryFilter = ref('');
const hotelBusy = ref(false);

const title = computed(() => {
    if (props.actionType === 'search_flights') return t('Build flight search');
    if (props.actionType === 'search_hotels') return t('Build hotel search');
    if (props.actionType === 'search_esim') return t('Build eSIM search');
    if (props.actionType === 'search_insurance') return t('Build insurance search');
    return t('Build search');
});

const filteredCities = computed(() => {
    const q = cityFilter.value.trim().toLowerCase();
    if (!q) return suggestedCities.value;
    return suggestedCities.value.filter((city) => {
        const hay = `${city.city || ''} ${city.city_ar || ''} ${city.country || ''}`.toLowerCase();
        return hay.includes(q);
    });
});

const filteredCountries = computed(() => {
    const q = countryFilter.value.trim().toLowerCase();
    if (!q) return ESIM_COUNTRIES;
    return ESIM_COUNTRIES.filter((c) => (
        c.code.toLowerCase().includes(q)
        || c.en.toLowerCase().includes(q)
        || c.ar.includes(q)
    ));
});

const cityDisplay = (city) => {
    if (!city) return '';
    if (isArabic.value) return city.city_ar || city.city;
    return city.city || city.city_ar || '';
};

const parsePayload = () => {
    if (!props.modelValue?.trim()) return {};
    try {
        const parsed = JSON.parse(props.modelValue);
        return parsed && typeof parsed === 'object' && !Array.isArray(parsed) ? parsed : {};
    } catch {
        return {};
    }
};

const hydrate = () => {
    const p = parsePayload();
    if (props.actionType === 'search_flights') {
        flight.origin = String(p.origin ?? '');
        flight.destination = String(p.destination ?? '');
        flight.trip_type = String(p.trip_type ?? 'oneWay');
        flight.depart_date = String(p.depart_date ?? '').slice(0, 10);
        flight.return_date = String(p.return_date ?? '').slice(0, 10);
        flight.adults = String(p.adults ?? '1');
        flight.travel_class = String(p.travel_class ?? 'Economy');
    }
    if (props.actionType === 'search_hotels') {
        hotel.city = String(p.city ?? '');
        hotel.city_ar = String(p.city_ar ?? '');
        hotel.city_id = String(p.city_id ?? '');
        hotel.check_in = String(p.check_in ?? '').slice(0, 10);
        hotel.check_out = String(p.check_out ?? '').slice(0, 10);
        cityFilter.value = '';
        cityPickerOpen.value = !hotel.city_id;
    }
    if (props.actionType === 'search_esim') {
        esim.esimCountry = String(p.esimCountry ?? '').toUpperCase();
    }
    if (props.actionType === 'search_insurance') {
        insurance.destination = String(p.destination ?? '');
        insurance.start_date = String(p.start_date ?? p.coverage_start ?? '').slice(0, 10);
        insurance.end_date = String(p.end_date ?? p.coverage_end ?? '').slice(0, 10);
    }
};

const loadSuggestedCities = async () => {
    hotelBusy.value = true;
    try {
        const response = await fetch(route('admin.home.hotel-lookup.status'), {
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        });
        const body = await response.json();
        suggestedCities.value = Array.isArray(body?.data?.suggested_cities) ? body.data.suggested_cities : [];
    } catch {
        suggestedCities.value = [];
    } finally {
        hotelBusy.value = false;
    }
};

const close = () => emit('update:open', false);

const clearPayload = () => {
    emit('update:modelValue', '');
    close();
};

const save = () => {
    let payload = {};
    if (props.actionType === 'search_flights') {
        payload = {
            origin: flight.origin.trim().toUpperCase() || undefined,
            destination: flight.destination.trim().toUpperCase() || undefined,
            trip_type: flight.trip_type || undefined,
            depart_date: flight.depart_date || undefined,
            return_date: flight.trip_type === 'roundTrip' ? (flight.return_date || undefined) : undefined,
            adults: flight.adults ? Number(flight.adults) : undefined,
            travel_class: flight.travel_class || undefined,
        };
    }
    if (props.actionType === 'search_hotels') {
        payload = {
            city: hotel.city || undefined,
            city_ar: hotel.city_ar || undefined,
            city_id: hotel.city_id || undefined,
            check_in: hotel.check_in || undefined,
            check_out: hotel.check_out || undefined,
        };
    }
    if (props.actionType === 'search_esim') {
        payload = {
            esimCountry: esim.esimCountry || undefined,
        };
    }
    if (props.actionType === 'search_insurance') {
        payload = {
            destination: insurance.destination || undefined,
            start_date: insurance.start_date || undefined,
            end_date: insurance.end_date || undefined,
        };
    }

    const clean = Object.fromEntries(
        Object.entries(payload).filter(([, value]) => value !== undefined && value !== ''),
    );
    emit('update:modelValue', Object.keys(clean).length ? JSON.stringify(clean) : '');
    close();
};

const pickCity = (city) => {
    hotel.city = city.city || '';
    hotel.city_ar = city.city_ar || '';
    hotel.city_id = String(city.city_id || '');
    cityFilter.value = '';
    cityPickerOpen.value = false;
};

const changeHotelCity = () => {
    cityFilter.value = '';
    cityPickerOpen.value = true;
};

watch(
    () => props.open,
    (isOpen) => {
        if (!isOpen) return;
        hydrate();
        if (props.actionType === 'search_hotels') {
            loadSuggestedCities();
        }
    },
);

onMounted(() => {
    if (props.open) hydrate();
});
</script>

<template>
    <Teleport to="body">
        <div
            v-if="open"
            class="fixed inset-0 z-[80] flex items-end justify-center bg-slate-950/45 p-3 sm:items-center"
            @click.self="close"
        >
            <div class="flex max-h-[92vh] w-full max-w-lg flex-col overflow-hidden rounded-2xl bg-white shadow-2xl">
                <div class="flex items-start justify-between gap-3 border-b border-slate-100 px-4 py-3">
                    <div>
                        <p class="text-base font-semibold text-slate-950">{{ title }}</p>
                        <p class="mt-0.5 text-xs text-slate-500">
                            {{ t('Fill what you want pre-selected in the app. Leave empty fields as optional.') }}
                        </p>
                    </div>
                    <button type="button" class="rounded-lg px-2 py-1 text-slate-400 hover:bg-slate-100 hover:text-slate-700" @click="close">
                        ✕
                    </button>
                </div>

                <div class="flex-1 space-y-4 overflow-y-auto p-4">
                    <!-- Flights -->
                    <template v-if="actionType === 'search_flights'">
                        <div class="grid gap-3 sm:grid-cols-2">
                            <AirportCodePicker
                                v-model="flight.origin"
                                :label="t('From')"
                                :airports="airports"
                                :exclude="flight.destination"
                            />
                            <AirportCodePicker
                                v-model="flight.destination"
                                :label="t('To')"
                                :airports="airports"
                                :exclude="flight.origin"
                            />
                        </div>
                        <div>
                            <label class="mb-1.5 block text-sm font-medium text-slate-700">{{ t('Trip type') }}</label>
                            <div class="flex gap-2">
                                <button
                                    type="button"
                                    class="flex-1 rounded-xl border px-3 py-2.5 text-sm font-medium"
                                    :class="flight.trip_type === 'oneWay' ? 'border-slate-900 bg-slate-900 text-white' : 'border-slate-200'"
                                    @click="flight.trip_type = 'oneWay'"
                                >
                                    {{ t('One way') }}
                                </button>
                                <button
                                    type="button"
                                    class="flex-1 rounded-xl border px-3 py-2.5 text-sm font-medium"
                                    :class="flight.trip_type === 'roundTrip' ? 'border-slate-900 bg-slate-900 text-white' : 'border-slate-200'"
                                    @click="flight.trip_type = 'roundTrip'"
                                >
                                    {{ t('Round trip') }}
                                </button>
                            </div>
                        </div>
                        <div class="grid gap-3 sm:grid-cols-2">
                            <div>
                                <label class="mb-1.5 block text-sm font-medium text-slate-700">{{ t('Depart') }}</label>
                                <input v-model="flight.depart_date" type="date" class="w-full rounded-xl border border-slate-300 px-3 py-2.5 text-sm">
                            </div>
                            <div v-if="flight.trip_type === 'roundTrip'">
                                <label class="mb-1.5 block text-sm font-medium text-slate-700">{{ t('Return') }}</label>
                                <input v-model="flight.return_date" type="date" class="w-full rounded-xl border border-slate-300 px-3 py-2.5 text-sm">
                            </div>
                        </div>
                        <div class="grid gap-3 sm:grid-cols-2">
                            <div>
                                <label class="mb-1.5 block text-sm font-medium text-slate-700">{{ t('Adults') }}</label>
                                <input v-model="flight.adults" type="number" min="1" max="9" class="w-full rounded-xl border border-slate-300 px-3 py-2.5 text-sm">
                            </div>
                            <div>
                                <label class="mb-1.5 block text-sm font-medium text-slate-700">{{ t('Cabin') }}</label>
                                <select v-model="flight.travel_class" class="w-full rounded-xl border border-slate-300 px-3 py-2.5 text-sm">
                                    <option value="Economy">Economy</option>
                                    <option value="Business">Business</option>
                                    <option value="First">First</option>
                                </select>
                            </div>
                        </div>
                    </template>

                    <!-- Hotels -->
                    <template v-else-if="actionType === 'search_hotels'">
                        <div
                            v-if="hotel.city_id && !cityPickerOpen"
                            class="flex items-center justify-between gap-3 rounded-xl border border-emerald-200 bg-emerald-50 px-3 py-2.5"
                        >
                            <p class="text-sm font-semibold text-slate-950">
                                {{ cityDisplay({ city: hotel.city, city_ar: hotel.city_ar }) }}
                            </p>
                            <button type="button" class="shrink-0 text-sm font-medium text-[#2f6db8] hover:underline" @click="changeHotelCity">
                                {{ t('Change') }}
                            </button>
                        </div>
                        <template v-else>
                            <p class="text-xs text-slate-500">{{ t('Pick from the list, or type to find any other city.') }}</p>
                            <input
                                v-model="cityFilter"
                                type="search"
                                class="w-full rounded-xl border border-slate-300 px-3 py-2.5 text-sm"
                                :placeholder="t('Search city…')"
                            >
                            <div v-if="hotelBusy" class="text-sm text-slate-500">{{ t('Searching…') }}</div>
                            <div class="max-h-48 overflow-auto rounded-xl border border-slate-200">
                                <button
                                    v-for="city in filteredCities"
                                    :key="city.city_id"
                                    type="button"
                                    class="flex w-full items-center justify-between border-b border-slate-100 px-3 py-2.5 text-start text-sm last:border-b-0 hover:bg-slate-50"
                                    @click="pickCity(city)"
                                >
                                    <span>{{ cityDisplay(city) }}</span>
                                    <span class="text-xs text-slate-400">{{ city.country }}</span>
                                </button>
                                <p v-if="!filteredCities.length && !hotelBusy" class="px-3 py-5 text-center text-sm text-slate-500">
                                    {{ t('No cities match this filter.') }}
                                </p>
                            </div>
                        </template>
                        <SmartDateRangePicker
                            v-model:check-in="hotel.check_in"
                            v-model:check-out="hotel.check_out"
                        />
                    </template>

                    <!-- eSIM -->
                    <template v-else-if="actionType === 'search_esim'">
                        <input
                            v-model="countryFilter"
                            type="search"
                            class="w-full rounded-xl border border-slate-300 px-3 py-2.5 text-sm"
                            :placeholder="t('Filter countries…')"
                        >
                        <div class="max-h-64 overflow-auto rounded-xl border border-slate-200">
                            <button
                                v-for="country in filteredCountries"
                                :key="country.code"
                                type="button"
                                class="flex w-full items-center justify-between border-b border-slate-100 px-3 py-2.5 text-start text-sm last:border-b-0 hover:bg-slate-50"
                                :class="esim.esimCountry === country.code ? 'bg-emerald-50' : ''"
                                @click="esim.esimCountry = country.code"
                            >
                                <span>{{ isArabic ? country.ar : country.en }}</span>
                                <span class="font-mono text-xs text-slate-500">{{ country.code }}</span>
                            </button>
                        </div>
                    </template>

                    <!-- Insurance -->
                    <template v-else-if="actionType === 'search_insurance'">
                        <div>
                            <label class="mb-1.5 block text-sm font-medium text-slate-700">{{ t('Destination') }}</label>
                            <input
                                v-model="insurance.destination"
                                type="text"
                                class="w-full rounded-xl border border-slate-300 px-3 py-2.5 text-sm"
                                :placeholder="t('Country or city')"
                            >
                        </div>
                        <SmartDateRangePicker
                            v-model:check-in="insurance.start_date"
                            v-model:check-out="insurance.end_date"
                            :check-in-label="t('Start date')"
                            :check-out-label="t('End date')"
                        />
                    </template>
                </div>

                <div class="flex flex-wrap items-center justify-between gap-2 border-t border-slate-100 px-4 py-3">
                    <button type="button" class="text-sm text-slate-500 hover:text-rose-600" @click="clearPayload">
                        {{ t('Clear pre-fill') }}
                    </button>
                    <div class="flex gap-2">
                        <button type="button" class="rounded-xl border border-slate-200 px-4 py-2.5 text-sm" @click="close">
                            {{ t('Cancel') }}
                        </button>
                        <button type="button" class="rounded-xl bg-[#2f6db8] px-4 py-2.5 text-sm font-medium text-white transition hover:bg-[#255991]" @click="save">
                            {{ t('Save search') }}
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </Teleport>
</template>
