<script setup>
import AdminLayout from '../../layouts/AdminLayout.vue';
import FeaturedAirportsPanel from '../components/FeaturedAirportsPanel.vue';
import AirportFeaturedStar from '../components/AirportFeaturedStar.vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { computed, nextTick, onMounted, onUnmounted, reactive, ref, watch } from 'vue';
import { useAdminLocale } from '../../composables/useAdminLocale';

const props = defineProps({
    airports: {
        type: Object,
        required: true,
    },
    filters: {
        type: Object,
        required: true,
    },
    usesFullSchema: {
        type: Boolean,
        default: false,
    },
    importStatus: {
        type: Object,
        default: null,
    },
    featuredAirports: {
        type: Array,
        default: () => [],
    },
    maxFeaturedAirports: {
        type: Number,
        default: 10,
    },
    featuredAirportKeys: {
        type: Array,
        default: () => [],
    },
    country_options: {
        type: Array,
        default: () => [],
    },
    type_options: {
        type: Array,
        default: () => [],
    },
    per_page_options: {
        type: Array,
        default: () => [20, 50, 100],
    },
});

const { t, isArabic, paginationLabel, translateText } = useAdminLocale();

const localizedText = (arabic, english) => {
    const primary = isArabic.value ? (arabic || english) : (english || arabic);

    return displayValue(primary);
};

const countryLabel = (country) => (
    isArabic.value ? (country.label_ar || country.label) : country.label
);

const activeTab = ref('directory');

const filterForm = reactive({
    search: props.filters.search ?? '',
    country: props.filters.country ?? '',
    type: props.filters.type ?? '',
    per_page: props.filters.per_page ?? 20,
});

const filtersReady = ref(false);
let searchDebounceTimer = null;

const fileInput = ref(null);
const selectedFileName = ref('');

const importForm = useForm({
    file: null,
    fresh: false,
});

const workspaceTabs = computed(() => {
    const tabs = [
        { id: 'directory', label: t('Directory') },
    ];

    if (props.usesFullSchema) {
        tabs.push(
            { id: 'featured', label: t('Featured Airports') },
            { id: 'import', label: t('Import Airports') },
        );
    }

    return tabs;
});

const airportsCountLabel = computed(() => `${props.airports.total} ${t(props.airports.total === 1 ? 'total airport' : 'total airports')}`);

const importIsRunning = computed(() => ['queued', 'processing'].includes(props.importStatus?.status));

const importStatusTone = computed(() => {
    const status = props.importStatus?.status;

    if (status === 'completed') {
        return 'border-emerald-200 bg-emerald-50 text-emerald-800';
    }

    if (status === 'failed') {
        return 'border-rose-200 bg-rose-50 text-rose-800';
    }

    if (['queued', 'processing'].includes(status)) {
        return 'border-amber-200 bg-amber-50 text-amber-800';
    }

    return 'border-slate-200 bg-slate-50 text-slate-700';
});

const importStatusLabel = computed(() => {
    const status = props.importStatus?.status;

    if (status === 'queued') {
        return t('Import queued');
    }

    if (status === 'processing') {
        return t('Import in progress');
    }

    if (status === 'completed') {
        return t('Import completed');
    }

    if (status === 'failed') {
        return t('Import failed');
    }

    return t('No import running');
});

let pollTimer = null;

const displayValue = (value) => {
    if (value === null || value === undefined || value === '') {
        return '-';
    }

    return value;
};

const featuredKeySet = computed(() => new Set(props.featuredAirportKeys));

const isAirportFeatured = (airport) => featuredKeySet.value.has(airport.airport_key ?? airport.id);

const featuredCount = computed(() => props.featuredAirportKeys.length);

const openAirportPage = (airport) => {
    const key = airport.airport_key ?? airport.id;

    if (!key) {
        return;
    }

    router.visit(route('admin.airports.edit', key));
};

const filterPayload = () => ({
    ...(filterForm.search.trim() ? { search: filterForm.search.trim() } : {}),
    ...(filterForm.country ? { country: filterForm.country } : {}),
    ...(filterForm.type ? { type: filterForm.type } : {}),
    ...(Number(filterForm.per_page) !== 20 ? { per_page: filterForm.per_page } : {}),
});

const applyFilters = () => {
    router.get(route('admin.airports.index'), filterPayload(), {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
};

const resetFilters = () => {
    filtersReady.value = false;
    filterForm.search = '';
    filterForm.country = '';
    filterForm.type = '';
    filterForm.per_page = 20;
    applyFilters();
    nextTick(() => {
        filtersReady.value = true;
    });
};

const formatType = (value) => {
    if (!value) {
        return '-';
    }

    const key = String(value);
    const translated = t(key);

    return translated === key ? key.replaceAll('_', ' ') : translated;
};

const typeBadgeClass = (value) => {
    const normalized = String(value ?? '').toLowerCase();

    if (normalized.includes('international')) {
        return 'bg-[#2f6db8]/10 text-[#255991] ring-[#2f6db8]/20';
    }

    if (normalized.includes('domestic')) {
        return 'bg-emerald-50 text-emerald-700 ring-emerald-200';
    }

    if (normalized.includes('military')) {
        return 'bg-amber-50 text-amber-700 ring-amber-200';
    }

    return 'bg-slate-100 text-slate-700 ring-slate-200';
};

const changeTab = (tabId) => {
    if (!workspaceTabs.value.some((tab) => tab.id === tabId)) {
        return;
    }

    activeTab.value = tabId;
};

const onFileChange = (event) => {
    const file = event.target.files?.[0] ?? null;
    importForm.file = file;
    selectedFileName.value = file?.name ?? '';
    importForm.clearErrors('file');
};

const submitImport = () => {
    importForm.post(route('admin.airports.import'), {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            importForm.reset();
            selectedFileName.value = '';

            if (fileInput.value) {
                fileInput.value.value = '';
            }
        },
    });
};

const pollImportStatus = () => {
    router.reload({
        only: ['importStatus', 'airports'],
        preserveScroll: true,
        preserveState: true,
    });
};

const startPolling = () => {
    if (pollTimer) {
        return;
    }

    pollTimer = window.setInterval(pollImportStatus, 4000);
};

const stopPolling = () => {
    if (!pollTimer) {
        return;
    }

    window.clearInterval(pollTimer);
    pollTimer = null;
};

watch(
    () => props.importStatus?.status,
    (status) => {
        if (['queued', 'processing'].includes(status)) {
            startPolling();
            return;
        }

        stopPolling();
    },
    { immediate: true },
);

watch(
    () => filterForm.search,
    () => {
        if (!filtersReady.value) {
            return;
        }

        clearTimeout(searchDebounceTimer);
        searchDebounceTimer = setTimeout(() => applyFilters(), 400);
    },
);

watch(
    () => [
        filterForm.country,
        filterForm.type,
        filterForm.per_page,
    ],
    () => {
        if (!filtersReady.value) {
            return;
        }

        applyFilters();
    },
);

watch(
    () => props.usesFullSchema,
    (enabled) => {
        if (!enabled && activeTab.value !== 'directory') {
            activeTab.value = 'directory';
        }
    },
);

onMounted(() => {
    filtersReady.value = true;

    if (importIsRunning.value) {
        startPolling();
    }
});

onUnmounted(() => {
    clearTimeout(searchDebounceTimer);
    stopPolling();
});
</script>

<template>
    <Head :title="t('Airports')" />

    <AdminLayout
        title="Airports"
        description="Manage airport records, featured destinations, and bulk imports."
    >
        <section class="space-y-4">
            <div class="rounded-2xl border border-slate-200 bg-white shadow-sm">
                <div class="flex flex-col gap-3 border-b border-slate-200 px-4 py-4 sm:flex-row sm:items-center sm:justify-between sm:px-5">
                    <div class="min-w-0">
                        <p class="text-sm text-slate-600">
                            {{ t('Click any row to view and edit the full airport record.') }}
                        </p>
                    </div>

                    <div class="flex flex-wrap items-center gap-2">
                        <div class="rounded-xl bg-[#2f6db8] px-3 py-2 text-xs font-semibold text-white sm:text-sm">
                            {{ airportsCountLabel }}
                        </div>
                        <Link
                            :href="route('admin.airports.create')"
                            class="inline-flex items-center justify-center rounded-xl bg-[#2f6db8] px-3.5 py-2 text-sm font-medium text-white transition hover:bg-[#255991]"
                        >
                            {{ t('Create airport') }}
                        </Link>
                    </div>
                </div>

                <div class="px-3 py-3 sm:px-4">
                    <nav class="flex gap-1 overflow-x-auto" aria-label="Airports workspace">
                        <button
                            v-for="tab in workspaceTabs"
                            :key="tab.id"
                            type="button"
                            class="inline-flex shrink-0 items-center rounded-xl px-3.5 py-2 text-sm font-medium transition"
                            :class="activeTab === tab.id
                                ? 'bg-[#2f6db8] text-white shadow-sm'
                                : 'bg-slate-50 text-slate-600 hover:bg-slate-100'"
                            :aria-current="activeTab === tab.id ? 'page' : undefined"
                            @click="changeTab(tab.id)"
                        >
                            {{ tab.label }}
                        </button>
                    </nav>
                </div>
            </div>

            <div v-show="activeTab === 'directory'" class="space-y-4">
                <form
                    class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:p-5"
                    @submit.prevent="applyFilters"
                >
                    <div class="grid gap-3 md:grid-cols-2 xl:grid-cols-[minmax(0,1.4fr)_minmax(10rem,14rem)_minmax(10rem,14rem)_minmax(6rem,8rem)_auto]">
                        <label class="space-y-1.5 text-sm font-medium text-slate-700">
                            <span>{{ t('Search') }}</span>
                            <input
                                v-model="filterForm.search"
                                type="search"
                                class="w-full rounded-xl border border-slate-200 px-3 py-2.5 text-sm text-slate-900 outline-none transition focus:border-[#2f6db8]"
                                :placeholder="t('Name, code, city, or country')"
                            >
                        </label>

                        <label v-if="country_options.length" class="space-y-1.5 text-sm font-medium text-slate-700">
                            <span>{{ t('Country') }}</span>
                            <select
                                v-model="filterForm.country"
                                class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-sm text-slate-900 outline-none transition focus:border-[#2f6db8]"
                            >
                                <option value="">{{ t('All countries') }}</option>
                                <option v-for="country in country_options" :key="country.value" :value="country.value">
                                    {{ countryLabel(country) }}
                                </option>
                            </select>
                        </label>

                        <label v-if="usesFullSchema && type_options.length" class="space-y-1.5 text-sm font-medium text-slate-700">
                            <span>{{ t('Type') }}</span>
                            <select
                                v-model="filterForm.type"
                                class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-sm text-slate-900 outline-none transition focus:border-[#2f6db8]"
                            >
                                <option value="">{{ t('All types') }}</option>
                                <option v-for="type in type_options" :key="type" :value="type">
                                    {{ formatType(type) }}
                                </option>
                            </select>
                        </label>

                        <label class="space-y-1.5 text-sm font-medium text-slate-700">
                            <span>{{ t('Per page') }}</span>
                            <select
                                v-model.number="filterForm.per_page"
                                class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-sm text-slate-900 outline-none transition focus:border-[#2f6db8]"
                            >
                                <option v-for="size in per_page_options" :key="size" :value="size">
                                    {{ size }}
                                </option>
                            </select>
                        </label>

                        <div class="flex flex-wrap items-end gap-2">
                            <button
                                type="submit"
                                class="inline-flex items-center justify-center rounded-xl bg-[#2f6db8] px-3.5 py-2.5 text-sm font-medium text-white transition hover:bg-[#255991]"
                            >
                                {{ t('Apply') }}
                            </button>
                            <button
                                type="button"
                                class="inline-flex items-center justify-center rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm font-medium text-slate-700 transition hover:bg-slate-50"
                                @click="resetFilters"
                            >
                                {{ t('Reset') }}
                            </button>
                        </div>
                    </div>
                </form>

                <div class="space-y-3 md:hidden">
                    <article
                        v-for="airport in airports.data"
                        :key="`m-${airport.id}`"
                        class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm"
                        role="link"
                        tabindex="0"
                        @click="openAirportPage(airport)"
                        @keydown.enter.prevent="openAirportPage(airport)"
                    >
                        <div class="flex items-start justify-between gap-3">
                            <div class="min-w-0">
                                <p class="font-semibold text-slate-950">
                                    {{ usesFullSchema ? localizedText(airport.name_ar, airport.name_en) : airport.name }}
                                </p>
                                <p class="mt-1 text-sm text-slate-600">
                                    {{ usesFullSchema ? (airport.iata_code || airport.icao_code || '—') : (airport.code || '—') }}
                                    ·
                                    {{ usesFullSchema ? localizedText(airport.city_ar, airport.city_en) : (airport.city || '—') }}
                                </p>
                                <p class="mt-1 text-xs text-slate-500">
                                    {{ usesFullSchema ? localizedText(airport.country_name_ar, airport.country_name_en) : (airport.country || '—') }}
                                </p>
                            </div>
                            <div v-if="usesFullSchema" @click.stop>
                                <AirportFeaturedStar
                                    :airport-key="airport.airport_key ?? airport.id"
                                    :is-featured="isAirportFeatured(airport)"
                                    :featured-count="featuredCount"
                                    :max-featured="maxFeaturedAirports"
                                    size="sm"
                                />
                            </div>
                        </div>
                    </article>
                    <p v-if="airports.data.length === 0" class="rounded-2xl border border-dashed border-slate-200 bg-white px-4 py-10 text-center text-sm text-slate-500">
                        {{ t('No airports matched the selected filters.') }}
                    </p>
                </div>

                <div class="hidden overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm md:block">
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-slate-200">
                            <thead class="bg-slate-50">
                                <tr class="text-start text-xs font-semibold text-slate-500">
                                    <template v-if="usesFullSchema">
                                        <th class="w-12 px-3 py-3"></th>
                                        <th class="px-4 py-3">{{ t('IATA code') }}</th>
                                        <th class="px-4 py-3">{{ t('ICAO code') }}</th>
                                        <th class="px-4 py-3">{{ t('Name') }}</th>
                                        <th class="px-4 py-3">{{ t('City') }}</th>
                                        <th class="px-4 py-3">{{ t('Country') }}</th>
                                        <th class="px-4 py-3">{{ t('Type') }}</th>
                                    </template>
                                    <template v-else>
                                        <th class="px-4 py-3">{{ t('Name') }}</th>
                                        <th class="px-4 py-3">{{ t('Code') }}</th>
                                        <th class="px-4 py-3">{{ t('City') }}</th>
                                        <th class="px-4 py-3">{{ t('Country') }}</th>
                                    </template>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 text-sm text-slate-700">
                                <tr
                                    v-for="airport in airports.data"
                                    :key="airport.id"
                                    class="group cursor-pointer bg-white align-top transition hover:bg-[#2f6db8]/5"
                                    role="link"
                                    :aria-label="`${t('Open airport record')} ${usesFullSchema ? localizedText(airport.name_ar, airport.name_en) : airport.name}`"
                                    tabindex="0"
                                    @click="openAirportPage(airport)"
                                    @keydown.enter.prevent="openAirportPage(airport)"
                                    @keydown.space.prevent="openAirportPage(airport)"
                                >
                                    <template v-if="usesFullSchema">
                                        <td class="px-3 py-3.5" @click.stop>
                                            <AirportFeaturedStar
                                                :airport-key="airport.airport_key ?? airport.id"
                                                :is-featured="isAirportFeatured(airport)"
                                                :featured-count="featuredCount"
                                                :max-featured="maxFeaturedAirports"
                                                size="sm"
                                            />
                                        </td>
                                        <td class="px-4 py-3.5 font-semibold text-slate-900">{{ displayValue(airport.iata_code) }}</td>
                                        <td class="px-4 py-3.5">{{ displayValue(airport.icao_code) }}</td>
                                        <td class="px-4 py-3.5 font-medium text-slate-900">{{ localizedText(airport.name_ar, airport.name_en) }}</td>
                                        <td class="px-4 py-3.5">{{ localizedText(airport.city_ar, airport.city_en) }}</td>
                                        <td class="px-4 py-3.5">
                                            <div>{{ localizedText(airport.country_name_ar, airport.country_name_en) }}</div>
                                            <div v-if="airport.country_iso2" class="mt-0.5 text-[11px] text-slate-400">
                                                {{ airport.country_iso2 }}
                                            </div>
                                        </td>
                                        <td class="px-4 py-3.5">
                                            <span
                                                v-if="airport.type"
                                                class="inline-flex rounded-lg px-2 py-1 text-xs font-medium capitalize ring-1 ring-inset"
                                                :class="typeBadgeClass(airport.type)"
                                            >
                                                {{ formatType(airport.type) }}
                                            </span>
                                            <span v-else class="text-slate-400">-</span>
                                        </td>
                                    </template>
                                    <template v-else>
                                        <td class="px-4 py-3.5 font-medium text-slate-900">{{ airport.name }}</td>
                                        <td class="px-4 py-3.5">
                                            <span v-if="airport.code">{{ airport.code }}</span>
                                            <span v-else class="text-slate-400">-</span>
                                        </td>
                                        <td class="px-4 py-3.5">{{ airport.city || '-' }}</td>
                                        <td class="px-4 py-3.5">{{ airport.country || '-' }}</td>
                                    </template>
                                </tr>

                                <tr v-if="airports.data.length === 0">
                                    <td :colspan="usesFullSchema ? 7 : 4" class="px-4 py-10 text-center text-sm text-slate-500">
                                        {{ t('No airports matched the selected filters.') }}
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>

                <div class="flex flex-col gap-3 rounded-2xl border border-slate-200 bg-white px-4 py-3 shadow-sm sm:flex-row sm:items-center sm:justify-between">
                    <p class="text-sm text-slate-500">
                        {{ t('Showing') }} {{ airports.from ?? 0 }} {{ t('to') }} {{ airports.to ?? 0 }} {{ t('of') }} {{ airports.total }} {{ t('airports.') }}
                    </p>

                    <nav class="flex flex-wrap gap-2">
                        <component
                            :is="link.url ? Link : 'span'"
                            v-for="link in airports.links"
                            :key="`${link.label}-${link.url}`"
                            :href="link.url"
                            class="rounded-xl px-3 py-2 text-sm font-medium transition"
                            :class="link.active ? 'bg-[#2f6db8] text-white' : 'border border-slate-200 text-slate-600 hover:bg-slate-50'"
                            v-html="paginationLabel(link.label)"
                        />
                    </nav>
                </div>
            </div>

            <div v-show="usesFullSchema && activeTab === 'featured'">
                <FeaturedAirportsPanel
                    embedded
                    :initial-featured="featuredAirports"
                    :max-featured="maxFeaturedAirports"
                    :enabled="usesFullSchema"
                    :search-url="route('admin.airports.featured.search')"
                    :update-url="route('admin.airports.featured.update')"
                />
            </div>

            <div
                v-show="usesFullSchema && activeTab === 'import'"
                class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:p-5"
            >
                <div class="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
                    <div class="min-w-0">
                        <h2 class="text-base font-semibold text-slate-950">{{ t('Import airports from Excel') }}</h2>
                        <p class="mt-1 max-w-2xl text-sm leading-6 text-slate-600">
                            {{ t('Upload an .xlsx or .csv file. Arabic and French fields are imported with UTF-8 support.') }}
                        </p>
                        <ul class="mt-3 space-y-1 text-xs text-slate-500">
                            <li>{{ t('Supported formats') }}: .xlsx, .xls, .csv</li>
                            <li>{{ t('Encoding') }}: UTF-8</li>
                        </ul>
                    </div>

                    <div
                        class="w-full rounded-xl border px-4 py-3 text-sm lg:max-w-sm"
                        :class="importStatusTone"
                    >
                        <p class="font-semibold">{{ importStatusLabel }}</p>
                        <p v-if="importStatus?.message" class="mt-1">{{ translateText(importStatus.message) }}</p>
                        <p v-if="importStatus?.stats" class="mt-2 text-xs">
                            {{ t('Inserted') }}: {{ importStatus.stats.imported ?? 0 }} ·
                            {{ t('Updated') }}: {{ importStatus.stats.updated ?? 0 }} ·
                            {{ t('Skipped') }}: {{ importStatus.stats.skipped ?? 0 }}
                        </p>
                    </div>
                </div>

                <form class="mt-5 grid gap-4 lg:grid-cols-[minmax(0,1fr)_auto] lg:items-end" @submit.prevent="submitImport">
                    <div class="space-y-4">
                        <label class="block space-y-2 text-sm font-medium text-slate-700">
                            <span>{{ t('Import file') }}</span>
                            <label class="flex cursor-pointer items-center justify-between gap-3 rounded-xl border border-dashed border-slate-300 bg-slate-50 px-4 py-4 text-sm">
                                <span class="truncate text-slate-600">{{ selectedFileName || t('No file chosen') }}</span>
                                <span class="shrink-0 rounded-lg bg-white px-3 py-1.5 font-medium text-[#2f6db8] ring-1 ring-slate-200">{{ t('Choose file') }}</span>
                                <input
                                    ref="fileInput"
                                    type="file"
                                    accept=".xlsx,.xls,.csv"
                                    class="sr-only"
                                    :disabled="importIsRunning || importForm.processing"
                                    @change="onFileChange"
                                >
                            </label>
                            <p v-if="importForm.errors.file" class="text-sm text-rose-600">{{ importForm.errors.file }}</p>
                        </label>

                        <label class="flex items-start gap-3 text-sm text-slate-700">
                            <input
                                v-model="importForm.fresh"
                                type="checkbox"
                                class="mt-0.5 rounded border-slate-300 text-[#2f6db8] focus:ring-[#2f6db8]"
                                :disabled="importIsRunning || importForm.processing"
                            >
                            <span>{{ t('Replace existing airports before import') }}</span>
                        </label>
                    </div>

                    <button
                        type="submit"
                        class="inline-flex items-center justify-center rounded-xl bg-[#2f6db8] px-5 py-3 text-sm font-medium text-white transition hover:bg-[#255991] disabled:cursor-not-allowed disabled:opacity-60"
                        :disabled="importIsRunning || importForm.processing || !importForm.file"
                    >
                        {{ importForm.processing ? t('Uploading...') : t('Start import') }}
                    </button>
                </form>
            </div>
        </section>
    </AdminLayout>
</template>
