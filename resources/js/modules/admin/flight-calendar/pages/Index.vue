<script setup>
import AdminLayout from '../../layouts/AdminLayout.vue';
import AdminButton from '../../components/AdminButton.vue';
import AdminInput from '../../components/AdminInput.vue';
import AgencyProviderCredentialsForm from '../../components/AgencyProviderCredentialsForm.vue';
import AirportCodePicker from '../components/AirportCodePicker.vue';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, onUnmounted, ref, watch } from 'vue';
import { useAdminLocale } from '../../composables/useAdminLocale';

const props = defineProps({
    filters: { type: Object, required: true },
    airports: { type: Array, default: () => [] },
    currency: { type: String, default: 'LYD' },
    days: { type: Array, default: () => [] },
    stats: { type: Object, default: () => ({ priced: 0, total: 0, missing: 0 }) },
    fillProgress: { type: Object, default: null },
    cacheInfo: {
        type: Object,
        default: () => ({
            calendar_ttl_label: '14 days',
            search_ttl_label: '6 hours',
            stale_label: '1 day',
            fresh_seconds: 3600,
            fresh_label: '1 hour',
            swr_enabled: true,
            async_miss_enabled: true,
            async_miss_poll_after_ms: 1500,
            search_ttl_exceeds_fresh: false,
            warm_enabled: false,
            warm_days: 30,
            warm_source: 'config',
            fresh_hours: 1,
            warm_routes_text: 'MJI|TUN',
            cache_store: 'database',
            queue_connection: 'database',
        }),
    },
    queue: { type: Object, default: () => ({}) },
});

const { t, locale, translateText } = useAdminLocale();
const page = usePage();
const flashSuccess = computed(() => page.props.flash?.success || '');

const form = useForm({
    origin: props.filters.origin || 'MJI',
    destination: props.filters.destination || 'TUN',
    month: props.filters.month,
});

const fillForm = useForm({
    origin: props.filters.origin || 'MJI',
    destination: props.filters.destination || 'TUN',
    month: props.filters.month,
    cabin_class: 'economy',
    adults: 1,
    delay: 25,
    skip_existing: true,
});

const queueForm = useForm({
    force: true,
    max_time: 25,
    silent: false,
});

const cacheForm = useForm({
    calendar_ttl_days: props.cacheInfo.calendar_ttl_days || 14,
    search_ttl_hours: props.cacheInfo.search_ttl_hours || 6,
    stale_days: props.cacheInfo.stale_days || 1,
    fresh_hours: props.cacheInfo.fresh_hours || 1,
    swr_enabled: Boolean(props.cacheInfo.swr_enabled),
    async_miss_enabled: Boolean(props.cacheInfo.async_miss_enabled),
    async_miss_poll_after_ms: props.cacheInfo.async_miss_poll_after_ms || 1500,
    warm_enabled: Boolean(props.cacheInfo.warm_enabled),
    warm_days: props.cacheInfo.warm_days || 30,
    warm_routes_text: props.cacheInfo.warm_routes_text || '',
});

const warmForm = useForm({});

watch(
    () => props.cacheInfo,
    (info) => {
        if (!info) return;
        cacheForm.calendar_ttl_days = info.calendar_ttl_days || 14;
        cacheForm.search_ttl_hours = info.search_ttl_hours || 6;
        cacheForm.stale_days = info.stale_days || 1;
        cacheForm.fresh_hours = info.fresh_hours || 1;
        cacheForm.swr_enabled = Boolean(info.swr_enabled);
        cacheForm.async_miss_enabled = Boolean(info.async_miss_enabled);
        cacheForm.async_miss_poll_after_ms = info.async_miss_poll_after_ms || 1500;
        cacheForm.warm_enabled = Boolean(info.warm_enabled);
        cacheForm.warm_days = info.warm_days || 30;
        cacheForm.warm_routes_text = info.warm_routes_text || '';
    },
    { deep: true },
);

const SETTINGS_OPEN_KEY = 'admin.flight_calendar.settings_open';
const settingsOpen = ref(
    typeof window !== 'undefined'
        && window.localStorage?.getItem(SETTINGS_OPEN_KEY) === '1',
);

const toggleSettings = () => {
    settingsOpen.value = !settingsOpen.value;
    try {
        window.localStorage?.setItem(SETTINGS_OPEN_KEY, settingsOpen.value ? '1' : '0');
    } catch {
        // ignore storage failures
    }
};

const monthLabel = computed(() => {
    if (!form.month) {
        return '';
    }

    const [year, month] = String(form.month).split('-').map(Number);
    if (!year || !month) {
        return form.month;
    }

    return new Intl.DateTimeFormat(locale.value === 'ar' ? 'ar' : 'en', {
        month: 'long',
        year: 'numeric',
    }).format(new Date(year, month - 1, 1));
});

const weekdays = computed(() => [
    t('Mon'),
    t('Tue'),
    t('Wed'),
    t('Thu'),
    t('Fri'),
    t('Sat'),
    t('Sun'),
]);

const calendarTtlLabel = computed(() => {
    const days = Number(props.cacheInfo.calendar_ttl_days || 14);
    return t(days === 1 ? ':count day' : ':count days', { count: days });
});

const searchTtlLabel = computed(() => {
    const hours = Number(props.cacheInfo.search_ttl_hours || 6);
    return t(hours === 1 ? ':count hour' : ':count hours', { count: hours });
});

const searchTtlExceedsFresh = computed(() => {
    const searchSeconds = Number(cacheForm.search_ttl_hours || 0) * 3600;
    const freshSeconds = Number(cacheForm.fresh_hours || 0) * 3600;
    return searchSeconds > freshSeconds;
});

let pollTimer = null;

const cells = computed(() => {
    if (!props.days.length) {
        return [];
    }
    const first = props.days[0].date;
    const pad = (new Date(`${first}T12:00:00Z`).getUTCDay() + 6) % 7;
    return [...Array(pad).fill(null), ...props.days];
});

const coverageLabel = computed(() => `${props.stats.priced}/${props.stats.total}`);

const coverageTone = computed(() => {
    if (props.stats.total === 0) return 'text-slate-500';
    const ratio = props.stats.priced / props.stats.total;
    if (ratio >= 0.8) return 'text-emerald-700';
    if (ratio >= 0.3) return 'text-amber-700';
    return 'text-slate-600';
});

const isFilling = computed(() =>
    ['queued', 'running'].includes(props.fillProgress?.status),
);

const fillProcessed = computed(() => {
    const done = Number(props.fillProgress?.done || 0);
    const failed = Number(props.fillProgress?.failed || 0);
    return done + failed;
});

const fillPercent = computed(() => {
    const queued = Number(props.fillProgress?.queued || 0);
    if (queued <= 0) return 0;
    return Math.min(100, Math.round((fillProcessed.value / queued) * 100));
});

const currentSearchDate = computed(() => props.fillProgress?.current_date || null);

const pendingDates = computed(() => {
    const dates = props.fillProgress?.dates;
    return Array.isArray(dates) ? dates : [];
});

const pendingJobs = computed(() => Number(props.queue?.pending || 0));

const applyFilters = () => {
    router.get(
        route('admin.flight-calendar.index'),
        {
            origin: form.origin,
            destination: form.destination,
            month: form.month,
            cabin_class: 'economy',
            adults: 1,
        },
        { preserveState: true, replace: true },
    );
};

const queueMissing = () => {
    fillForm.origin = form.origin;
    fillForm.destination = form.destination;
    fillForm.month = form.month;
    fillForm.post(route('admin.flight-calendar.fill'), { preserveScroll: true });
};

const runQueue = () => {
    queueForm.force = true;
    queueForm.max_time = 25;
    queueForm.silent = false;
    queueForm.post(route('admin.flight-calendar.run-queue'), {
        preserveScroll: true,
        preserveState: true,
    });
};

const saveCacheSettings = () => {
    cacheForm.post(route('admin.flight-calendar.cache-settings'), { preserveScroll: true });
};

const runWarmNow = () => {
    warmForm.post(route('admin.flight-calendar.warm-now'), { preserveScroll: true });
};

const formatPrice = (value) => {
    if (value == null) return '—';
    const formatted = Number(value).toLocaleString(locale.value === 'ar' ? 'ar' : 'en', {
        maximumFractionDigits: 0,
    });
    const code = String(props.currency || 'LYD').toUpperCase();
    const text = code === 'LYD'
        ? (locale.value === 'ar' ? `${formatted} د.ل` : `LYD ${formatted}`)
        : `${formatted} ${code}`;

    return `\u2066${text}\u2069`;
};

const cellTone = (cell) => {
    if (!cell) return 'border-transparent';
    if (currentSearchDate.value && cell.date === currentSearchDate.value) {
        return 'border-[#2f6db8] bg-[#2f6db8]/10 ring-2 ring-[#2f6db8]/25';
    }
    if (pendingDates.value.includes(cell.date) && cell.price == null && isFilling.value) {
        return 'border-amber-200 bg-amber-50/70';
    }
    if (cell.price != null) {
        return 'border-slate-200 bg-white';
    }
    return 'border-slate-100 bg-slate-50/80';
};

let draining = false;

const reloadProgress = () => {
    router.reload({
        only: ['fillProgress', 'days', 'stats', 'queue'],
        preserveScroll: true,
        preserveState: true,
    });
};

const pollProgress = () => {
    if (pendingJobs.value > 0 && !draining && !queueForm.processing) {
        draining = true;
        queueForm.force = false;
        queueForm.max_time = 25;
        queueForm.silent = true;
        queueForm.post(route('admin.flight-calendar.run-queue'), {
            preserveScroll: true,
            preserveState: true,
            onFinish: () => {
                draining = false;
                reloadProgress();
            },
        });
        return;
    }

    reloadProgress();
};

const startPolling = () => {
    if (pollTimer) return;
    pollTimer = window.setInterval(pollProgress, 4000);
};

const stopPolling = () => {
    if (!pollTimer) return;
    window.clearInterval(pollTimer);
    pollTimer = null;
};

watch(
    () => [props.fillProgress?.status, pendingJobs.value],
    ([status, pending]) => {
        if (['queued', 'running'].includes(status) || pending > 0) {
            startPolling();
            return;
        }
        stopPolling();
    },
    { immediate: true },
);

onUnmounted(() => stopPolling());
</script>

<template>
    <AdminLayout
        title="Flight Calendar"
        description="Indicative lowest fares by day for the mobile calendar."
    >
        <Head :title="t('Flight Calendar')" />

        <section class="flex items-start gap-3 pb-20 lg:gap-4 lg:pb-0">
            <!-- Main cards (calendar) -->
            <div class="mx-auto min-w-0 max-w-3xl flex-1 space-y-4">
                <div
                    v-if="flashSuccess"
                    class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-2.5 text-sm text-emerald-800"
                >
                    {{ translateText(flashSuccess) }}
                </div>

                <AgencyProviderCredentialsForm
                    :status-url="route('admin.flight-calendar.provider-status')"
                    :test-url="route('admin.flight-calendar.provider-test')"
                />

                <div
                    v-if="airports.length === 0"
                    class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800"
                >
                    {{ t('No airports in the database. Seed or import airports first.') }}
                </div>

                <div
                    v-if="fillProgress && fillProgress.status !== 'idle'"
                    class="admin-panel overflow-hidden"
                    :class="isFilling ? 'border-[#2f6db8]/30' : ''"
                >
                    <div class="flex items-start gap-3 px-4 py-3 sm:px-5">
                        <div
                            class="mt-0.5 flex h-8 w-8 shrink-0 items-center justify-center rounded-full"
                            :class="isFilling ? 'bg-[#2f6db8]/10 text-[#2f6db8]' : 'bg-emerald-50 text-emerald-700'"
                        >
                            <svg
                                v-if="isFilling"
                                class="h-4 w-4 animate-spin"
                                viewBox="0 0 24 24"
                                fill="none"
                                aria-hidden="true"
                            >
                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" />
                                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z" />
                            </svg>
                            <span v-else class="text-sm font-semibold">✓</span>
                        </div>
                        <div class="min-w-0 flex-1">
                            <p class="text-sm font-semibold text-slate-900">
                                <template v-if="isFilling">{{ t('Searching flights…') }}</template>
                                <template v-else>{{ t('Fill finished') }}</template>
                            </p>
                            <p class="mt-0.5 text-xs text-slate-500">
                                <template v-if="isFilling && fillProgress.current_date">
                                    {{ t('Searching flights…') }}
                                    · {{ t('day') }} {{ fillProgress.current_date.slice(-2) }}
                                </template>
                                <template v-else-if="isFilling">
                                    {{ t('Searching flights…') }}
                                </template>
                                <template v-else>
                                    {{ fillProgress.done || 0 }} {{ t('ok with price') }}
                                    · {{ fillProgress.failed || 0 }} {{ t('no fare') }}
                                </template>
                            </p>
                            <p
                                v-if="!isFilling && fillProgress.failed > 0 && !(fillProgress.recent_errors || []).length"
                                class="mt-1 text-[11px] leading-snug text-amber-700"
                            >
                                {{ t('Agency returned no offers for those days (timeout / unavailable). Calendar stays empty for them.') }}
                            </p>
                            <div
                                v-if="fillProgress.last_error"
                                class="mt-2 rounded-lg border border-rose-200 bg-rose-50 px-3 py-2 text-[11px] leading-snug text-rose-900"
                            >
                                <p class="font-semibold">
                                    {{ t('Last error') }}
                                    <span v-if="fillProgress.last_error.date" class="font-normal text-rose-700">
                                        · {{ fillProgress.last_error.date }}
                                    </span>
                                </p>
                                <p class="mt-1 font-mono break-all">
                                    <span class="font-semibold">{{ fillProgress.last_error.code || 'unknown' }}</span>
                                    — {{ fillProgress.last_error.error || t('No details') }}
                                </p>
                            </div>
                            <div
                                v-if="(fillProgress.recent_errors || []).length"
                                class="mt-2 max-h-40 overflow-y-auto rounded-lg border border-amber-200 bg-amber-50/80 px-3 py-2"
                            >
                                <p class="text-[11px] font-semibold text-amber-950">{{ t('Recent fill errors') }}</p>
                                <ul class="mt-1.5 space-y-1.5">
                                    <li
                                        v-for="(err, idx) in fillProgress.recent_errors"
                                        :key="`${err.date}-${err.code}-${idx}`"
                                        class="text-[11px] leading-snug text-amber-950"
                                    >
                                        <span class="font-medium tabular-nums">{{ err.date }}</span>
                                        <span class="mx-1 text-amber-700">·</span>
                                        <span class="font-mono text-rose-800">{{ err.code }}</span>
                                        <span class="mx-1 text-amber-700">—</span>
                                        <span class="break-all">{{ err.error }}</span>
                                    </li>
                                </ul>
                            </div>
                            <div class="mt-3 h-2 overflow-hidden rounded-full bg-slate-100">
                                <div
                                    class="h-full rounded-full transition-all duration-500"
                                    :class="isFilling ? 'bg-[#2f6db8]' : 'bg-emerald-500'"
                                    :style="{ width: `${fillPercent}%` }"
                                />
                            </div>
                            <div class="mt-2 flex flex-wrap items-center justify-between gap-2 text-xs text-slate-500">
                                <span class="tabular-nums">
                                    {{ fillProcessed }}/{{ fillProgress.queued || 0 }} {{ t('days') }}
                                    <span v-if="fillProgress.done" class="text-emerald-700">
                                        · {{ fillProgress.done }} {{ t('ok with price') }}
                                    </span>
                                    <span v-if="fillProgress.failed" class="text-amber-700">
                                        · {{ fillProgress.failed }} {{ t('no fare') }}
                                    </span>
                                </span>
                                <span class="tabular-nums">{{ fillPercent }}%</span>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="admin-panel p-4 sm:p-5">
                    <form class="space-y-3" @submit.prevent="applyFilters">
                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                            <AirportCodePicker
                                v-model="form.origin"
                                :label="t('From')"
                                :airports="airports"
                                :exclude="form.destination"
                            />
                            <AirportCodePicker
                                v-model="form.destination"
                                :label="t('To')"
                                :airports="airports"
                                :exclude="form.origin"
                            />
                            <div class="space-y-1.5">
                                <AdminInput
                                    v-model="form.month"
                                    :label="t('Month')"
                                    type="month"
                                    class="[&_input]:h-[42px] [&_input]:py-0"
                                />
                                <p class="text-xs text-slate-500">{{ monthLabel }}</p>
                            </div>
                        </div>
                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                            <AdminButton
                                type="submit"
                                size="md"
                                class="h-[42px] w-full"
                                :disabled="!form.origin || !form.destination || isFilling"
                            >
                                {{ t('Show') }}
                            </AdminButton>
                            <AdminButton
                                type="button"
                                size="md"
                                variant="secondary"
                                class="h-[42px] w-full"
                                :processing="fillForm.processing || isFilling"
                                :disabled="stats.missing === 0 || !form.origin || !form.destination || isFilling"
                                @click="queueMissing"
                            >
                                {{ isFilling ? t('Filling…') : t('Fill missing') }}
                            </AdminButton>
                        </div>
                        <p class="text-xs text-slate-500">
                            <Link
                                :href="route('admin.flight-calendar.search-cache')"
                                class="font-medium text-[#2f6db8] hover:underline"
                            >
                                {{ t('Search cache') }}
                            </Link>
                            — {{ t('Browse HIT entries, timestamps, and refresh from agency.') }}
                        </p>
                    </form>
                </div>

                <div class="admin-panel overflow-hidden">
                    <div class="flex items-center justify-between gap-3 border-b border-slate-100 px-4 py-3 sm:px-5">
                        <div>
                            <p class="text-sm font-semibold text-slate-900" dir="ltr">
                                <template v-if="locale === 'ar'">
                                    {{ filters.destination }}
                                    <span class="mx-1 font-normal text-slate-400">←</span>
                                    {{ filters.origin }}
                                </template>
                                <template v-else>
                                    {{ filters.origin }}
                                    <span class="mx-1 font-normal text-slate-400">→</span>
                                    {{ filters.destination }}
                                </template>
                            </p>
                            <p class="mt-0.5 text-xs text-slate-500">
                                {{ filters.month }} · {{ currency === 'LYD' && locale === 'ar' ? 'د.ل' : currency }} · {{ t('economy') }}
                                · {{ t('cache') }} {{ calendarTtlLabel }}
                            </p>
                        </div>
                        <div class="text-end">
                            <p class="text-xs text-slate-500">{{ t('Coverage') }}</p>
                            <p class="text-sm font-semibold tabular-nums" :class="coverageTone">
                                {{ coverageLabel }}
                            </p>
                        </div>
                    </div>

                    <div class="px-3 py-3 sm:px-4">
                        <div class="mb-1.5 grid grid-cols-7 gap-1">
                            <div
                                v-for="(label, idx) in weekdays"
                                :key="`${label}-${idx}`"
                                class="py-1 text-center text-[10px] font-medium text-slate-400"
                            >
                                {{ label }}
                            </div>
                        </div>

                        <div class="grid grid-cols-7 gap-1">
                            <div
                                v-for="(cell, idx) in cells"
                                :key="idx"
                                class="rounded-lg border px-1 py-1.5 text-center transition"
                                :class="cellTone(cell)"
                            >
                                <template v-if="cell">
                                    <div
                                        class="text-[10px] font-medium"
                                        :class="currentSearchDate === cell.date ? 'text-[#2f6db8]' : 'text-slate-400'"
                                    >
                                        {{ cell.day }}
                                        <span
                                            v-if="currentSearchDate === cell.date"
                                            class="ms-0.5 inline-block h-1.5 w-1.5 animate-pulse rounded-full bg-[#2f6db8]"
                                        />
                                    </div>
                                    <div
                                        class="mt-0.5 text-xs font-semibold tabular-nums"
                                        :class="cell.price != null ? 'text-slate-900' : 'text-slate-300'"
                                    >
                                        {{ formatPrice(cell.price) }}
                                    </div>
                                </template>
                            </div>
                        </div>
                    </div>

                    <div
                        v-if="stats.missing > 0 && !isFilling"
                        class="border-t border-slate-100 px-4 py-2.5 text-xs text-slate-500 sm:px-5"
                    >
                        {{ t(':count days without a fare.', { count: stats.missing }) }}
                        {{ t('Press Fill missing and keep this page open.') }}
                    </div>
                    <div
                        v-else-if="isFilling"
                        class="border-t border-slate-100 px-4 py-2.5 text-xs text-slate-500 sm:px-5"
                    >
                        {{ t('Keep this page open while filling — jobs run automatically.') }}
                    </div>
                </div>
            </div>

            <!-- Outside cards: cache rail -->
            <aside
                class="sticky top-4 hidden shrink-0 self-start lg:flex"
                :class="settingsOpen ? 'w-56' : 'w-9'"
            >
                <button
                    v-if="!settingsOpen"
                    type="button"
                    class="flex h-40 w-9 items-center justify-center rounded-xl border border-slate-200 bg-white text-slate-600 shadow-sm transition hover:bg-slate-50 hover:text-slate-900"
                    :title="t('Show cache & queue')"
                    @click="toggleSettings"
                >
                    <span
                        class="text-[10px] font-semibold "
                        style="writing-mode: vertical-rl; transform: rotate(180deg);"
                    >
                        {{ t('Cache') }}
                    </span>
                </button>
                <div
                    v-else
                    class="flex max-h-[calc(100vh-6rem)] w-72 flex-col gap-3 overflow-y-auto rounded-xl border border-slate-200 bg-white p-3 shadow-sm"
                >
                    <div class="flex items-start justify-between gap-2">
                        <div>
                            <p class="text-xs font-semibold text-slate-900">{{ t('Cache & queue') }}</p>
                            <p class="mt-0.5 text-[11px] leading-snug text-slate-500">
                                {{ calendarTtlLabel }} · {{ searchTtlLabel }}
                                <span v-if="pendingJobs > 0"> · {{ pendingJobs }} {{ t('pending jobs') }}</span>
                            </p>
                        </div>
                        <button
                            type="button"
                            class="inline-flex h-7 w-7 items-center justify-center rounded-lg text-slate-400 transition hover:bg-slate-100 hover:text-slate-700"
                            :title="t('Hide')"
                            @click="toggleSettings"
                        >
                            ✕
                        </button>
                    </div>
                    <form class="flex flex-col gap-2.5" @submit.prevent="saveCacheSettings">
                        <AdminInput
                            v-model="cacheForm.calendar_ttl_days"
                            :label="t('Calendar (days)')"
                            type="number"
                            min="1"
                            max="90"
                            class="[&_input]:h-9 [&_input]:py-0"
                        />
                        <AdminInput
                            v-model="cacheForm.search_ttl_hours"
                            :label="t('Search (hours)')"
                            type="number"
                            min="1"
                            max="72"
                            class="[&_input]:h-9 [&_input]:py-0"
                        />
                        <AdminInput
                            v-model="cacheForm.stale_days"
                            :label="t('Stale (days)')"
                            type="number"
                            min="1"
                            max="30"
                            class="[&_input]:h-9 [&_input]:py-0"
                        />
                        <AdminInput
                            v-model="cacheForm.fresh_hours"
                            :label="t('Fresh (hours)')"
                            type="number"
                            min="1"
                            max="24"
                            class="[&_input]:h-9 [&_input]:py-0"
                        />
                        <label class="flex items-start gap-2 rounded-lg border border-slate-100 bg-slate-50/80 px-2.5 py-2 text-[11px] text-slate-700">
                            <input
                                v-model="cacheForm.swr_enabled"
                                type="checkbox"
                                class="mt-0.5 h-4 w-4 rounded border-slate-300 text-[#2f6db8] focus:ring-[#2f6db8]/30"
                            />
                            <span class="font-semibold text-slate-900">{{ t('SWR refresh') }}</span>
                        </label>
                        <label class="flex items-start gap-2 rounded-lg border border-slate-100 bg-slate-50/80 px-2.5 py-2 text-[11px] text-slate-700">
                            <input
                                v-model="cacheForm.async_miss_enabled"
                                type="checkbox"
                                class="mt-0.5 h-4 w-4 rounded border-slate-300 text-[#2f6db8] focus:ring-[#2f6db8]/30"
                            />
                            <span>
                                <span class="block font-semibold text-slate-900">{{ t('Async miss') }}</span>
                                <span class="mt-0.5 block leading-snug text-slate-500">{{ t('Return 202 immediately and fill cache after response.') }}</span>
                            </span>
                        </label>
                        <AdminInput
                            v-model="cacheForm.async_miss_poll_after_ms"
                            :label="t('Poll after (ms)')"
                            type="number"
                            min="200"
                            max="60000"
                            class="[&_input]:h-9 [&_input]:py-0"
                        />
                        <label class="flex items-start gap-2 rounded-lg border border-slate-100 bg-slate-50/80 px-2.5 py-2 text-[11px] text-slate-700">
                            <input
                                v-model="cacheForm.warm_enabled"
                                type="checkbox"
                                class="mt-0.5 h-4 w-4 rounded border-slate-300 text-[#2f6db8] focus:ring-[#2f6db8]/30"
                            />
                            <span>
                                <span class="block font-semibold text-slate-900">{{ t('Nightly warm') }}</span>
                                <span class="mt-0.5 block leading-snug text-slate-500">{{ t('Refill top routes every night (00:00). Needs scheduler + queue on server.') }}</span>
                            </span>
                        </label>
                        <AdminInput
                            v-model="cacheForm.warm_days"
                            :label="t('Warm horizon (days)')"
                            type="number"
                            min="1"
                            max="60"
                            class="[&_input]:h-9 [&_input]:py-0"
                        />
                        <label class="block text-[11px] font-medium text-slate-700">
                            {{ t('Warm routes') }}
                            <textarea
                                v-model="cacheForm.warm_routes_text"
                                rows="3"
                                class="mt-1 w-full rounded-lg border border-slate-200 px-2.5 py-2 font-mono text-[11px] text-slate-800 shadow-sm focus:border-[#2f6db8] focus:outline-none focus:ring-2 focus:ring-[#2f6db8]/20"
                                :placeholder="t('One per line: MJI|TUN')"
                            />
                        </label>
                        <p
                            v-if="searchTtlExceedsFresh"
                            class="rounded-lg border border-amber-200 bg-amber-50 px-2 py-1.5 text-[11px] text-amber-900"
                        >
                            {{ t('Search TTL is longer than freshness — entries will be served as stale for part of the TTL window.') }}
                        </p>
                        <AdminButton type="submit" size="sm" class="h-9 w-full" :processing="cacheForm.processing">
                            {{ t('Save cache') }}
                        </AdminButton>
                    </form>
                    <div class="space-y-1.5 border-t border-slate-100 pt-2 text-[11px] leading-snug text-slate-500">
                        <p class="font-semibold text-slate-700">{{ t('Server (read-only)') }}</p>
                        <p>{{ t('Cache store') }}: {{ cacheInfo.cache_store || '—' }}</p>
                        <p>{{ t('Queue') }}: {{ cacheInfo.queue_connection || queue.connection || '—' }}
                            <span v-if="pendingJobs > 0"> · {{ pendingJobs }} {{ t('pending jobs') }}</span>
                        </p>
                        <p>{{ t('Keep this page open while filling — jobs run automatically.') }}</p>
                    </div>
                    <div class="flex flex-col gap-2 border-t border-slate-100 pt-2">
                        <AdminButton
                            type="button"
                            size="sm"
                            variant="secondary"
                            class="h-9 w-full"
                            :processing="warmForm.processing"
                            :disabled="!cacheForm.warm_enabled"
                            @click="runWarmNow"
                        >
                            {{ t('Warm now') }}
                        </AdminButton>
                        <AdminButton
                            type="button"
                            size="sm"
                            variant="secondary"
                            class="h-9 w-full"
                            :processing="queueForm.processing"
                            :disabled="pendingJobs === 0 && !isFilling"
                            @click="runQueue"
                        >
                            {{ t('Continue now') }}
                        </AdminButton>
                    </div>
                </div>
            </aside>

            <!-- Mobile cache toggle -->
            <div class="fixed bottom-4 end-4 z-30 lg:hidden">
                <button
                    type="button"
                    class="rounded-full border border-slate-200 bg-white px-4 py-2 text-xs font-semibold text-slate-700 shadow-lg"
                    @click="toggleSettings"
                >
                    {{ settingsOpen ? t('Hide cache') : t('Cache') }}
                </button>
                <div
                    v-if="settingsOpen"
                    class="absolute bottom-12 end-0 max-h-[70vh] w-72 overflow-y-auto rounded-xl border border-slate-200 bg-white p-3 shadow-xl"
                >
                    <p class="mb-2 text-xs font-semibold text-slate-900">{{ t('Cache & queue') }}</p>
                    <form class="flex flex-col gap-2.5" @submit.prevent="saveCacheSettings">
                        <AdminInput
                            v-model="cacheForm.calendar_ttl_days"
                            :label="t('Calendar (days)')"
                            type="number"
                            min="1"
                            max="90"
                            class="[&_input]:h-9 [&_input]:py-0"
                        />
                        <AdminInput
                            v-model="cacheForm.search_ttl_hours"
                            :label="t('Search (hours)')"
                            type="number"
                            min="1"
                            max="72"
                            class="[&_input]:h-9 [&_input]:py-0"
                        />
                        <AdminInput
                            v-model="cacheForm.stale_days"
                            :label="t('Stale (days)')"
                            type="number"
                            min="1"
                            max="30"
                            class="[&_input]:h-9 [&_input]:py-0"
                        />
                        <AdminInput
                            v-model="cacheForm.fresh_hours"
                            :label="t('Fresh (hours)')"
                            type="number"
                            min="1"
                            max="24"
                            class="[&_input]:h-9 [&_input]:py-0"
                        />
                        <label class="flex items-start gap-2 rounded-lg border border-slate-100 bg-slate-50/80 px-2.5 py-2 text-[11px] text-slate-700">
                            <input
                                v-model="cacheForm.swr_enabled"
                                type="checkbox"
                                class="mt-0.5 h-4 w-4 rounded border-slate-300 text-[#2f6db8] focus:ring-[#2f6db8]/30"
                            />
                            <span class="font-semibold text-slate-900">{{ t('SWR refresh') }}</span>
                        </label>
                        <label class="flex items-start gap-2 rounded-lg border border-slate-100 bg-slate-50/80 px-2.5 py-2 text-[11px] text-slate-700">
                            <input
                                v-model="cacheForm.async_miss_enabled"
                                type="checkbox"
                                class="mt-0.5 h-4 w-4 rounded border-slate-300 text-[#2f6db8] focus:ring-[#2f6db8]/30"
                            />
                            <span>
                                <span class="block font-semibold text-slate-900">{{ t('Async miss') }}</span>
                                <span class="mt-0.5 block leading-snug text-slate-500">{{ t('Return 202 immediately and fill cache after response.') }}</span>
                            </span>
                        </label>
                        <AdminInput
                            v-model="cacheForm.async_miss_poll_after_ms"
                            :label="t('Poll after (ms)')"
                            type="number"
                            min="200"
                            max="60000"
                            class="[&_input]:h-9 [&_input]:py-0"
                        />
                        <label class="flex items-start gap-2 rounded-lg border border-slate-100 bg-slate-50/80 px-2.5 py-2 text-[11px] text-slate-700">
                            <input
                                v-model="cacheForm.warm_enabled"
                                type="checkbox"
                                class="mt-0.5 h-4 w-4 rounded border-slate-300 text-[#2f6db8] focus:ring-[#2f6db8]/30"
                            />
                            <span>
                                <span class="block font-semibold text-slate-900">{{ t('Nightly warm') }}</span>
                                <span class="mt-0.5 block leading-snug text-slate-500">{{ t('Refill top routes every night (00:00). Needs scheduler + queue on server.') }}</span>
                            </span>
                        </label>
                        <AdminInput
                            v-model="cacheForm.warm_days"
                            :label="t('Warm horizon (days)')"
                            type="number"
                            min="1"
                            max="60"
                            class="[&_input]:h-9 [&_input]:py-0"
                        />
                        <label class="block text-[11px] font-medium text-slate-700">
                            {{ t('Warm routes') }}
                            <textarea
                                v-model="cacheForm.warm_routes_text"
                                rows="3"
                                class="mt-1 w-full rounded-lg border border-slate-200 px-2.5 py-2 font-mono text-[11px] text-slate-800 shadow-sm focus:border-[#2f6db8] focus:outline-none focus:ring-2 focus:ring-[#2f6db8]/20"
                                :placeholder="t('One per line: MJI|TUN')"
                            />
                        </label>
                        <AdminButton type="submit" size="sm" class="h-9 w-full" :processing="cacheForm.processing">
                            {{ t('Save cache') }}
                        </AdminButton>
                    </form>
                    <div class="mt-2 space-y-1.5 border-t border-slate-100 pt-2 text-[11px] leading-snug text-slate-500">
                        <p class="font-semibold text-slate-700">{{ t('Server (read-only)') }}</p>
                        <p>{{ t('Cache store') }}: {{ cacheInfo.cache_store || '—' }}</p>
                        <p>{{ t('Queue') }}: {{ cacheInfo.queue_connection || queue.connection || '—' }}</p>
                        <p>{{ t('Keep this page open while filling — jobs run automatically.') }}</p>
                    </div>
                    <AdminButton
                        type="button"
                        size="sm"
                        variant="secondary"
                        class="mt-2 h-9 w-full"
                        :processing="warmForm.processing"
                        :disabled="!cacheForm.warm_enabled"
                        @click="runWarmNow"
                    >
                        {{ t('Warm now') }}
                    </AdminButton>
                    <AdminButton
                        type="button"
                        size="sm"
                        variant="secondary"
                        class="mt-2 h-9 w-full"
                        :processing="queueForm.processing"
                        :disabled="pendingJobs === 0 && !isFilling"
                        @click="runQueue"
                    >
                        {{ t('Continue now') }}
                    </AdminButton>
                </div>
            </div>
        </section>
    </AdminLayout>
</template>
