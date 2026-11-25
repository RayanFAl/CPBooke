<script setup>
import AdminLayout from '../../layouts/AdminLayout.vue';
import DashboardTiltCard from '../components/DashboardTiltCard.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, defineAsyncComponent, ref } from 'vue';
import { useAdminLocale } from '../../composables/useAdminLocale';
import { usePlatformCurrency } from '../../composables/usePlatformCurrency';
import { useAdminNavigation } from '../../composables/useAdminNavigation';

const DashboardEChart = defineAsyncComponent(() => import('../components/DashboardEChart.vue'));

const props = defineProps({
    dashboard: {
        type: Object,
        required: true,
    },
});

const activeView = ref('ops');
const refreshing = ref(false);

const { locale, t, isArabic } = useAdminLocale();
const { defaultCurrency } = usePlatformCurrency();
const { navigating } = useAdminNavigation();

const overviewCards = computed(() => props.dashboard.overview ?? []);
const spotlightCards = computed(() => props.dashboard.spotlights ?? []);
const latestOrders = computed(() => (props.dashboard.latest_orders ?? []).slice(0, 5));
const appPulse = computed(() => props.dashboard.app_pulse ?? {});
const appPulseCards = computed(() => appPulse.value.cards ?? []);
const appPulseSpotlights = computed(() => appPulse.value.spotlights ?? []);

const dashboardViews = computed(() => [
    { id: 'ops', label: t('Operations') },
    { id: 'app', label: t('App pulse') },
]);

const orderTrend = computed(() => props.dashboard.charts?.orders_trend ?? []);
const revenueTrend = computed(() => props.dashboard.charts?.revenue_trend ?? []);
const statusBreakdown = computed(() => props.dashboard.charts?.status_breakdown ?? []);
const serviceBreakdown = computed(() => props.dashboard.charts?.service_breakdown ?? []);
const supportBreakdown = computed(() => props.dashboard.charts?.support_breakdown ?? []);
const downloadsTrend = computed(() => appPulse.value.charts?.downloads_trend ?? []);
const searchesTrend = computed(() => appPulse.value.charts?.searches_trend ?? []);
const signupsTrend = computed(() => appPulse.value.charts?.signups_trend ?? []);
const platformMix = computed(() => appPulse.value.charts?.platform_mix ?? []);
const topRoutes = computed(() => appPulse.value.charts?.top_routes ?? []);

const conversion = computed(() => appPulse.value.conversion ?? {
    searched: 0,
    viewed_price: 0,
    booked: 0,
    search_to_price_rate: 0,
    search_to_book_rate: 0,
    price_to_book_rate: 0,
});

const conversionMax = computed(() => Math.max(
    conversion.value.searched,
    conversion.value.viewed_price,
    conversion.value.booked,
    1,
));

const maxPlatformValue = computed(() => Math.max(...platformMix.value.map((item) => item.value), 1));
const maxRouteValue = computed(() => Math.max(...topRoutes.value.map((item) => item.value), 1));
const generatedAtLabel = computed(() => formatDateTime(props.dashboard.generated_at));

const chartText = '#94A3B8';
const chartMuted = 'rgba(148,163,184,0.18)';
const chartColors = ['#3B82F6', '#22D3EE', '#8B5CF6', '#10B981', '#F59E0B', '#EF4444'];

const kpiAccentMap = {
    emerald: {
        border: 'border-emerald-400/30',
        glow: 'from-emerald-400/25 via-emerald-500/5 to-transparent',
        value: 'text-emerald-200',
        spark: '#34D399',
    },
    sky: {
        border: 'border-sky-400/30',
        glow: 'from-sky-400/25 via-cyan-500/5 to-transparent',
        value: 'text-sky-200',
        spark: '#38BDF8',
    },
    amber: {
        border: 'border-amber-400/30',
        glow: 'from-amber-400/25 via-amber-500/5 to-transparent',
        value: 'text-amber-200',
        spark: '#FBBF24',
    },
    rose: {
        border: 'border-rose-400/30',
        glow: 'from-rose-400/25 via-rose-500/5 to-transparent',
        value: 'text-rose-200',
        spark: '#FB7185',
    },
};

const bookingTotal = computed(() =>
    serviceBreakdown.value.reduce((sum, item) => sum + Number(item.value ?? 0), 0),
);

const isSingleBookingCategory = computed(() => serviceBreakdown.value.length === 1);

const spotlightToneMap = {
    good: 'bg-emerald-500/15 text-emerald-300 ring-emerald-400/20',
    warn: 'bg-amber-500/15 text-amber-300 ring-amber-400/20',
    critical: 'bg-rose-500/15 text-rose-300 ring-rose-400/20',
};

const statusBadgeTone = (status) => {
    const value = String(status || '').toLowerCase();

    if (['completed', 'paid', 'confirmed', 'resolved', 'closed'].includes(value)) {
        return 'bg-emerald-500/15 text-emerald-300';
    }

    if (['failed', 'cancelled', 'canceled', 'refunded'].includes(value)) {
        return 'bg-rose-500/15 text-rose-300';
    }

    if (['pending', 'processing', 'in_progress', 'open', 'waiting_customer'].includes(value)) {
        return 'bg-amber-500/15 text-amber-300';
    }

    return 'bg-slate-500/20 text-slate-300';
};

const kpiSparklineFor = (key) => {
    if (key === 'revenue') {
        return revenueTrend.value;
    }

    if (key === 'orders') {
        return orderTrend.value;
    }

    return [];
};

const kpiSparkOption = (points, color = '#22D3EE') => {
    const values = points.map((point) => Number(point.value ?? 0));

    return {
        animationDuration: 420,
        grid: { left: 0, right: 0, top: 2, bottom: 0 },
        xAxis: { type: 'category', show: false, data: points.map((point) => point.label) },
        yAxis: { type: 'value', show: false, min: 0, scale: false },
        series: [
            {
                type: 'line',
                data: values,
                smooth: true,
                symbol: 'none',
                lineStyle: { width: 1.75, color },
                areaStyle: {
                    color: {
                        type: 'linear',
                        x: 0,
                        y: 0,
                        x2: 0,
                        y2: 1,
                        colorStops: [
                            { offset: 0, color: `${color}55` },
                            { offset: 1, color: `${color}05` },
                        ],
                    },
                },
            },
        ],
    };
};

const baseTooltip = computed(() => ({
    trigger: 'axis',
    backgroundColor: 'rgba(17,28,48,0.96)',
    borderColor: 'rgba(148,163,184,0.18)',
    textStyle: { color: '#F8FAFC', fontSize: 12 },
    extraCssText: 'border-radius:12px;backdrop-filter:blur(8px);',
}));

const revenueChartOption = computed(() => {
    const revenueValues = revenueTrend.value.map((point) => Number(point.value ?? 0));
    const orderValues = orderTrend.value.map((point) => Number(point.value ?? 0));
    const labels = (revenueTrend.value.length ? revenueTrend.value : orderTrend.value)
        .map((point) => point.label);

    return {
        animationDuration: 650,
        color: ['#3B82F6', '#22D3EE'],
        textStyle: { color: chartText },
        grid: { left: 8, right: 8, top: 36, bottom: 12, containLabel: true },
        tooltip: {
            ...baseTooltip.value,
            formatter: (params) => {
                if (!Array.isArray(params) || !params.length) {
                    return '';
                }

                const lines = [`<div style="margin-bottom:4px;font-weight:600">${params[0].axisValueLabel}</div>`];

                params.forEach((item) => {
                    const isRevenue = item.seriesName === t('Revenue');
                    const formatted = isRevenue
                        ? metricValue(item.value, 'currency')
                        : metricValue(item.value, 'number');

                    lines.push(`${item.marker} ${item.seriesName}: <strong>${formatted}</strong>`);
                });

                return lines.join('<br/>');
            },
        },
        legend: {
            top: 0,
            right: isArabic.value ? 'auto' : 0,
            left: isArabic.value ? 0 : 'auto',
            itemGap: 16,
            textStyle: { color: chartText, fontSize: 12 },
            data: [t('Revenue'), t('Orders')],
        },
        xAxis: {
            type: 'category',
            boundaryGap: false,
            data: labels,
            axisLabel: { color: chartText, fontSize: 11, margin: 10 },
            axisLine: { lineStyle: { color: chartMuted } },
            axisTick: { show: false },
        },
        yAxis: [
            {
                type: 'value',
                min: 0,
                scale: false,
                axisLabel: {
                    color: chartText,
                    fontSize: 11,
                    formatter: (value) => metricValue(value, 'currency'),
                },
                splitLine: { lineStyle: { color: chartMuted, type: 'dashed' } },
                axisLine: { show: false },
            },
            {
                type: 'value',
                min: 0,
                scale: false,
                splitNumber: 4,
                axisLabel: {
                    color: '#67E8F9',
                    fontSize: 11,
                    formatter: (value) => metricValue(value, 'number'),
                },
                splitLine: { show: false },
                axisLine: { show: false },
            },
        ],
        series: [
            {
                name: t('Revenue'),
                type: 'line',
                smooth: true,
                showSymbol: revenueValues.some((value) => value > 0),
                symbol: 'circle',
                symbolSize: 6,
                data: revenueValues,
                lineStyle: { width: 2.75, color: '#3B82F6' },
                itemStyle: { color: '#60A5FA' },
                areaStyle: {
                    color: {
                        type: 'linear',
                        x: 0,
                        y: 0,
                        x2: 0,
                        y2: 1,
                        colorStops: [
                            { offset: 0, color: 'rgba(59,130,246,0.38)' },
                            { offset: 1, color: 'rgba(59,130,246,0.02)' },
                        ],
                    },
                },
            },
            {
                name: t('Orders'),
                type: 'line',
                yAxisIndex: 1,
                smooth: true,
                showSymbol: orderValues.some((value) => value > 0),
                symbol: 'circle',
                symbolSize: 5,
                data: orderValues,
                lineStyle: { width: 2, color: '#22D3EE' },
                itemStyle: { color: '#67E8F9' },
            },
        ],
    };
});

const bookingDonutOption = computed(() => {
    const single = isSingleBookingCategory.value;
    const total = bookingTotal.value;

    return {
        animationDuration: 650,
        color: chartColors,
        title: {
            text: metricValue(total, 'number'),
            subtext: t('Bookings'),
            left: 'center',
            top: single ? '36%' : '34%',
            textStyle: {
                color: '#F8FAFC',
                fontSize: 28,
                fontWeight: 700,
                lineHeight: 32,
            },
            subtextStyle: {
                color: '#94A3B8',
                fontSize: 12,
                fontWeight: 500,
            },
        },
        tooltip: {
            trigger: 'item',
            backgroundColor: 'rgba(17,28,48,0.96)',
            borderColor: 'rgba(148,163,184,0.18)',
            textStyle: { color: '#F8FAFC', fontSize: 12 },
            formatter: (params) => {
                const count = metricValue(params.value, 'number');
                const percent = Number(params.percent ?? 0).toFixed(1);

                return [
                    `<div style="font-weight:600;margin-bottom:4px">${params.name}</div>`,
                    `${t('Count')}: <strong>${count}</strong>`,
                    `${t('Share')}: <strong>${percent}%</strong>`,
                ].join('<br/>');
            },
        },
        legend: {
            bottom: 0,
            type: 'scroll',
            itemGap: 14,
            itemWidth: 10,
            itemHeight: 10,
            textStyle: { color: chartText, fontSize: 12, padding: [0, 0, 0, 2] },
            formatter: (name) => {
                const match = serviceBreakdown.value.find((item) => formatLabel(item.label) === name);
                if (!match) {
                    return name;
                }

                return `${name}  ${metricValue(match.value, 'number')}`;
            },
        },
        series: [
            {
                type: 'pie',
                radius: single ? ['54%', '74%'] : ['50%', '72%'],
                center: ['50%', '42%'],
                avoidLabelOverlap: true,
                padAngle: single ? 0 : 2,
                itemStyle: {
                    borderRadius: single ? 10 : 8,
                    borderColor: '#111C30',
                    borderWidth: 3,
                },
                label: {
                    show: !single,
                    color: '#E2E8F0',
                    fontSize: 11,
                    formatter: '{d}%',
                },
                labelLine: {
                    show: !single,
                    length: 10,
                    length2: 8,
                },
                data: serviceBreakdown.value.map((item) => ({
                    name: formatLabel(item.label),
                    value: Number(item.value ?? 0),
                })),
            },
        ],
    };
});

const operationsBarOption = computed(() => ({
    animationDuration: 700,
    color: ['#3B82F6'],
    grid: { left: 8, right: 16, top: 8, bottom: 8, containLabel: true },
    tooltip: {
        ...baseTooltip.value,
        trigger: 'axis',
        axisPointer: { type: 'shadow' },
    },
    xAxis: {
        type: 'value',
        axisLabel: { color: chartText },
        splitLine: { lineStyle: { color: chartMuted } },
        axisLine: { show: false },
    },
    yAxis: {
        type: 'category',
        data: statusBreakdown.value.map((item) => formatLabel(item.label)),
        axisLabel: { color: chartText },
        axisLine: { show: false },
        axisTick: { show: false },
    },
    series: [
        {
            type: 'bar',
            data: statusBreakdown.value.map((item) => Number(item.value ?? 0)),
            barWidth: 16,
            itemStyle: {
                borderRadius: [0, 8, 8, 0],
                color: {
                    type: 'linear',
                    x: 0,
                    y: 0,
                    x2: 1,
                    y2: 0,
                    colorStops: [
                        { offset: 0, color: '#2563EB' },
                        { offset: 1, color: '#22D3EE' },
                    ],
                },
            },
        },
    ],
}));

const supportBarOption = computed(() => ({
    animationDuration: 700,
    grid: { left: 8, right: 16, top: 8, bottom: 8, containLabel: true },
    tooltip: {
        ...baseTooltip.value,
        trigger: 'axis',
        axisPointer: { type: 'shadow' },
    },
    xAxis: {
        type: 'value',
        axisLabel: { color: chartText },
        splitLine: { lineStyle: { color: chartMuted } },
        axisLine: { show: false },
    },
    yAxis: {
        type: 'category',
        data: supportBreakdown.value.map((item) => formatLabel(item.label)),
        axisLabel: { color: chartText },
        axisLine: { show: false },
        axisTick: { show: false },
    },
    series: [
        {
            type: 'bar',
            data: supportBreakdown.value.map((item) => Number(item.value ?? 0)),
            barWidth: 14,
            itemStyle: {
                borderRadius: [0, 8, 8, 0],
                color: {
                    type: 'linear',
                    x: 0,
                    y: 0,
                    x2: 1,
                    y2: 0,
                    colorStops: [
                        { offset: 0, color: '#8B5CF6' },
                        { offset: 1, color: '#22D3EE' },
                    ],
                },
            },
        },
    ],
}));

const sparklineChartOption = (points, color = '#3B82F6') => ({
    animationDuration: 500,
    grid: { left: 0, right: 0, top: 8, bottom: 0 },
    xAxis: { type: 'category', show: false, data: points.map((point) => point.label) },
    yAxis: { type: 'value', show: false, min: 0 },
    tooltip: {
        trigger: 'axis',
        backgroundColor: 'rgba(17,28,48,0.96)',
        borderColor: 'rgba(148,163,184,0.18)',
        textStyle: { color: '#F8FAFC', fontSize: 12 },
    },
    series: [
        {
            type: 'line',
            data: points.map((point) => Number(point.value ?? 0)),
            smooth: true,
            symbol: 'none',
            lineStyle: { width: 2, color },
            areaStyle: {
                color: {
                    type: 'linear',
                    x: 0,
                    y: 0,
                    x2: 0,
                    y2: 1,
                    colorStops: [
                        { offset: 0, color: `${color}66` },
                        { offset: 1, color: `${color}05` },
                    ],
                },
            },
        },
    ],
});

function metricValue(value, format) {
    if (format === 'currency') {
        return new Intl.NumberFormat(locale.value, {
            style: 'currency',
            currency: defaultCurrency.value || 'LYD',
            maximumFractionDigits: 0,
        }).format(Number(value ?? 0));
    }

    if (format === 'percent') {
        return `${Number(value ?? 0).toFixed(1)}%`;
    }

    return new Intl.NumberFormat(locale.value).format(Number(value ?? 0));
}

function formatLabel(value) {
    if (!value) {
        return t('Unknown');
    }

    const normalizedValue = String(value)
        .replaceAll('_', ' ')
        .replace(/\b\w/g, (letter) => letter.toUpperCase());

    return t(normalizedValue) ?? normalizedValue;
}

function formatMoney(value, currency = null) {
    return new Intl.NumberFormat(locale.value, {
        style: 'currency',
        currency: currency || defaultCurrency.value || 'LYD',
        maximumFractionDigits: 0,
    }).format(Number(value ?? 0));
}

function formatDateTime(value) {
    if (!value) {
        return t('Not available');
    }

    return new Intl.DateTimeFormat(locale.value, {
        dateStyle: 'medium',
        timeStyle: 'short',
    }).format(new Date(value));
}

function barWidth(value, maxValue) {
    return `${Math.max((Number(value ?? 0) / Math.max(maxValue, 1)) * 100, 6)}%`;
}

const refreshDashboard = () => {
    if (refreshing.value) {
        return;
    }

    refreshing.value = true;

    router.reload({
        only: ['dashboard'],
        preserveScroll: true,
        onFinish: () => {
            refreshing.value = false;
        },
    });
};

const openOrdersDesk = () => {
    router.visit(route('admin.orders.index'));
};

const openFinanceDesk = () => {
    router.visit(route('admin.finance.index'));
};

const onRevenueChartClick = () => {
    openFinanceDesk();
};

const onOrdersChartClick = () => {
    openOrdersDesk();
};
</script>

<template>
    <Head :title="t('Dashboard')" />

    <AdminLayout
        title="Dashboard"
        description="Orders, revenue, support, and app activity."
    >
        <section class="dashboard-premium relative overflow-hidden rounded-[1.5rem] border border-cyan-400/10 bg-[#080D19] p-4 text-slate-100 shadow-[inset_0_1px_0_rgba(148,163,184,0.08)] sm:p-5 lg:p-6">
            <div class="pointer-events-none absolute -start-24 -top-28 h-72 w-72 rounded-full bg-[#3B82F6]/25 blur-3xl" />
            <div class="pointer-events-none absolute -end-20 top-10 h-64 w-64 rounded-full bg-[#22D3EE]/16 blur-3xl" />
            <div class="pointer-events-none absolute bottom-[-2rem] start-1/3 h-56 w-56 rounded-full bg-[#8B5CF6]/14 blur-3xl" />
            <div class="pointer-events-none absolute inset-x-1/4 top-1/2 h-40 rounded-full bg-[#2563EB]/10 blur-[70px]" />

            <div class="relative space-y-5">
                <header class="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
                    <div class="flex flex-wrap items-center gap-2">
                        <span
                            v-for="item in spotlightCards"
                            :key="item.label"
                            class="inline-flex items-center gap-2 rounded-2xl border border-white/10 bg-[#111C30]/90 px-3 py-2 shadow-[0_10px_30px_-18px_rgba(59,130,246,0.65)] backdrop-blur"
                        >
                            <span class="text-xs font-medium text-slate-400">{{ t(item.label) }}</span>
                            <span class="text-sm font-semibold text-slate-50">{{ metricValue(item.value, item.format) }}</span>
                            <span
                                class="rounded-md px-1.5 py-0.5 text-[10px] font-semibold uppercase ring-1"
                                :class="spotlightToneMap[item.tone] || spotlightToneMap.good"
                            >
                                {{ formatLabel(item.tone) }}
                            </span>
                        </span>
                        <span v-if="!spotlightCards.length" class="text-sm text-slate-400">
                            {{ t('Last sync:') }} {{ generatedAtLabel }}
                        </span>
                    </div>

                    <div class="flex flex-wrap items-center gap-2">
                        <span v-if="spotlightCards.length" class="text-sm text-slate-400">
                            {{ t('Last sync:') }} {{ generatedAtLabel }}
                        </span>
                        <button
                            type="button"
                            class="rounded-xl border border-white/10 bg-[#111C30] px-3.5 py-2 text-sm font-medium text-slate-200 transition hover:border-cyan-400/30 hover:bg-[#16243A] disabled:opacity-60"
                            :disabled="refreshing"
                            @click="refreshDashboard"
                        >
                            {{ refreshing ? t('Refreshing…') : t('Refresh') }}
                        </button>
                        <Link
                            :href="route('admin.orders.index')"
                            class="rounded-xl bg-gradient-to-r from-[#2563EB] to-[#0891B2] px-3.5 py-2 text-sm font-semibold text-white shadow-[0_12px_28px_-14px_rgba(34,211,238,0.8)] transition hover:brightness-110"
                        >
                            {{ t('Open desk') }}
                        </Link>
                    </div>
                </header>

                <div v-if="navigating" class="space-y-4" aria-hidden="true">
                    <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                        <div
                            v-for="index in 4"
                            :key="`kpi-skel-${index}`"
                            class="h-36 animate-pulse rounded-[1.15rem] border border-white/10 bg-[#111C30]"
                        />
                    </div>
                    <div class="grid gap-4 lg:grid-cols-2">
                        <div
                            v-for="index in 2"
                            :key="`chart-skel-${index}`"
                            class="h-72 animate-pulse rounded-[1.25rem] border border-white/10 bg-[#111C30]"
                        />
                    </div>
                </div>

                <template v-else>
                    <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                        <DashboardTiltCard
                            v-for="card in overviewCards"
                            :key="card.key"
                            :intensity="5.5"
                        >
                            <article
                                class="dashboard-glass relative flex min-h-[10.75rem] min-w-0 flex-col overflow-hidden rounded-[1.15rem] border p-4 shadow-[0_20px_44px_-30px_rgba(15,23,42,0.95)]"
                                :class="(kpiAccentMap[card.accent] || kpiAccentMap.sky).border"
                            >
                                <div
                                    class="pointer-events-none absolute inset-0 bg-gradient-to-br opacity-95"
                                    :class="(kpiAccentMap[card.accent] || kpiAccentMap.sky).glow"
                                />
                                <div class="pointer-events-none absolute inset-x-0 top-0 h-px bg-gradient-to-r from-transparent via-white/25 to-transparent" />
                                <div class="relative flex min-h-0 flex-1 flex-col">
                                    <p class="text-[0.7rem] font-medium uppercase tracking-[0.18em] text-slate-400">
                                        {{ t(card.label) }}
                                    </p>
                                    <p
                                        class="mt-2.5 break-words text-[1.85rem] font-bold leading-none tracking-tight sm:text-[2rem]"
                                        :class="(kpiAccentMap[card.accent] || kpiAccentMap.sky).value"
                                    >
                                        {{ metricValue(card.value, card.format) }}
                                    </p>
                                    <p v-if="card.helper" class="mt-2.5 line-clamp-2 text-xs leading-5 text-slate-400/90">
                                        {{ card.helper }}
                                    </p>
                                    <div
                                        v-if="kpiSparklineFor(card.key).length"
                                        class="mt-auto pt-3"
                                    >
                                        <DashboardEChart
                                            :option="kpiSparkOption(
                                                kpiSparklineFor(card.key),
                                                (kpiAccentMap[card.accent] || kpiAccentMap.sky).spark,
                                            )"
                                            height="42px"
                                            :empty="false"
                                        />
                                    </div>
                                </div>
                            </article>
                        </DashboardTiltCard>
                    </div>

                    <div class="flex flex-wrap gap-2">
                        <button
                            v-for="view in dashboardViews"
                            :key="view.id"
                            type="button"
                            class="rounded-xl px-3.5 py-2 text-sm font-medium transition"
                            :class="activeView === view.id
                                ? 'bg-gradient-to-r from-[#2563EB] to-[#0891B2] text-white shadow-[0_10px_24px_-14px_rgba(34,211,238,0.9)]'
                                : 'border border-white/10 bg-[#111C30] text-slate-300 hover:border-cyan-400/20 hover:bg-[#16243A]'"
                            @click="activeView = view.id"
                        >
                            {{ view.label }}
                        </button>
                    </div>

                    <section
                        v-if="activeView === 'app'"
                        class="space-y-4 rounded-[1.25rem] border border-white/10 bg-[#0D1526]/90 p-4 shadow-[0_24px_60px_-40px_rgba(15,23,42,1)] backdrop-blur sm:p-5"
                    >
                        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                            <div>
                                <h2 class="text-lg font-semibold text-slate-50">{{ t('App pulse') }}</h2>
                                <p class="mt-0.5 text-sm text-slate-400">{{ t('Downloads, installs, and in-app searches.') }}</p>
                            </div>
                            <div class="flex flex-wrap gap-2">
                                <Link
                                    :href="route('admin.mobile-app.index')"
                                    class="rounded-xl border border-white/10 bg-[#111C30] px-3 py-1.5 text-sm font-medium text-slate-200 hover:bg-[#16243A]"
                                >
                                    {{ t('Mobile app releases') }}
                                </Link>
                                <Link
                                    :href="route('admin.customers.index')"
                                    class="rounded-xl border border-white/10 bg-[#111C30] px-3 py-1.5 text-sm font-medium text-slate-200 hover:bg-[#16243A]"
                                >
                                    {{ t('Open customers') }}
                                </Link>
                            </div>
                        </div>

                        <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                            <article
                                v-for="card in appPulseCards"
                                :key="card.key"
                                class="rounded-2xl border border-white/10 bg-[#111C30] p-4"
                            >
                                <div class="flex items-start justify-between gap-3">
                                    <p class="text-xs font-medium uppercase tracking-[0.14em] text-slate-400">{{ t(card.label) }}</p>
                                    <span class="mt-1 inline-flex h-2 w-2 rounded-full bg-cyan-400 shadow-[0_0_0_4px_rgba(34,211,238,0.15)]" />
                                </div>
                                <p class="mt-2 text-2xl font-semibold text-slate-50">
                                    {{ metricValue(card.value, 'number') }}
                                </p>
                                <p class="mt-1 text-xs text-slate-400">
                                    <span class="font-semibold text-cyan-300">{{ metricValue(card.delta, 'number') }}</span>
                                    {{ t(card.delta_label) }}
                                </p>
                            </article>
                        </div>

                        <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                            <article
                                v-for="item in appPulseSpotlights"
                                :key="item.label"
                                class="rounded-2xl border border-white/10 bg-[#111C30]/80 px-4 py-3"
                            >
                                <p class="text-xs font-medium text-slate-400">{{ t(item.label) }}</p>
                                <p class="mt-1 text-xl font-semibold text-slate-50">
                                    {{ metricValue(item.value, 'number') }}
                                </p>
                            </article>
                        </div>

                        <article class="rounded-2xl border border-white/10 bg-[#111C30] p-4">
                            <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                                <h3 class="font-semibold text-slate-50">{{ t('Search → price → book') }}</h3>
                                <p class="text-sm text-slate-400">
                                    <span class="font-semibold text-cyan-300">{{ metricValue(conversion.search_to_book_rate, 'percent') }}</span>
                                    {{ t('search to book') }}
                                </p>
                            </div>
                            <div class="mt-4 grid gap-4 md:grid-cols-3">
                                <div class="space-y-2">
                                    <div class="flex justify-between text-sm">
                                        <span class="text-slate-400">{{ t('Searched') }}</span>
                                        <span class="font-semibold text-slate-100">{{ metricValue(conversion.searched, 'number') }}</span>
                                    </div>
                                    <div class="h-2 overflow-hidden rounded-full bg-white/5">
                                        <div class="h-full rounded-full bg-[#3B82F6]" :style="{ width: barWidth(conversion.searched, conversionMax) }" />
                                    </div>
                                </div>
                                <div class="space-y-2">
                                    <div class="flex justify-between gap-2 text-sm">
                                        <span class="text-slate-400">{{ t('Saw a price') }}</span>
                                        <span class="font-semibold text-slate-100">{{ metricValue(conversion.viewed_price, 'number') }} · {{ metricValue(conversion.search_to_price_rate, 'percent') }}</span>
                                    </div>
                                    <div class="h-2 overflow-hidden rounded-full bg-white/5">
                                        <div class="h-full rounded-full bg-[#F59E0B]" :style="{ width: barWidth(conversion.viewed_price, conversionMax) }" />
                                    </div>
                                </div>
                                <div class="space-y-2">
                                    <div class="flex justify-between gap-2 text-sm">
                                        <span class="text-slate-400">{{ t('Booked') }}</span>
                                        <span class="font-semibold text-slate-100">{{ metricValue(conversion.booked, 'number') }} · {{ metricValue(conversion.price_to_book_rate, 'percent') }}</span>
                                    </div>
                                    <div class="h-2 overflow-hidden rounded-full bg-white/5">
                                        <div class="h-full rounded-full bg-[#10B981]" :style="{ width: barWidth(conversion.booked, conversionMax) }" />
                                    </div>
                                </div>
                            </div>
                        </article>

                        <div class="grid gap-4 lg:grid-cols-2">
                            <article class="rounded-2xl border border-white/10 bg-[#111C30] p-4">
                                <div class="mb-3 flex items-center justify-between">
                                    <h3 class="font-semibold text-slate-50">{{ t('APK downloads') }}</h3>
                                    <span class="text-xs font-medium text-slate-400">{{ t('Last 7 days') }}</span>
                                </div>
                                <DashboardEChart
                                    :option="sparklineChartOption(downloadsTrend, '#3B82F6')"
                                    height="140px"
                                    :empty="downloadsTrend.length === 0"
                                    :empty-label="t('No installed devices recorded yet.')"
                                />
                            </article>

                            <article class="rounded-2xl border border-white/10 bg-[#111C30] p-4">
                                <div class="mb-3 flex items-center justify-between">
                                    <h3 class="font-semibold text-slate-50">{{ t('In-app flight searches') }}</h3>
                                    <span class="text-xs font-medium text-slate-400">{{ t('Last 7 days') }}</span>
                                </div>
                                <DashboardEChart
                                    :option="sparklineChartOption(searchesTrend, '#22D3EE')"
                                    height="140px"
                                    :empty="searchesTrend.length === 0"
                                    :empty-label="t('No in-app searches recorded yet.')"
                                />
                            </article>
                        </div>

                        <article class="rounded-2xl border border-white/10 bg-[#111C30] p-4">
                            <div class="mb-3 flex items-center justify-between">
                                <h3 class="font-semibold text-slate-50">{{ t('App signups') }}</h3>
                                <span class="text-xs font-medium text-slate-400">{{ t('Last 7 days') }}</span>
                            </div>
                            <div class="grid grid-cols-7 gap-2">
                                <div
                                    v-for="point in signupsTrend"
                                    :key="`su-${point.label}`"
                                    class="rounded-xl border border-white/5 bg-[#16243A]/70 px-1 py-2.5 text-center"
                                >
                                    <p class="text-base font-semibold text-slate-50">{{ point.value }}</p>
                                    <p class="mt-0.5 text-[10px] text-slate-400">{{ point.label }}</p>
                                </div>
                            </div>
                        </article>

                        <div class="grid gap-4 lg:grid-cols-2">
                            <article class="rounded-2xl border border-white/10 bg-[#111C30] p-4">
                                <h3 class="mb-4 font-semibold text-slate-50">{{ t('Installed platforms') }}</h3>
                                <div class="space-y-3">
                                    <div v-for="item in platformMix" :key="item.label" class="space-y-1.5">
                                        <div class="flex justify-between text-sm">
                                            <span class="text-slate-400">{{ t(item.label) }}</span>
                                            <span class="font-semibold text-slate-100">{{ metricValue(item.value, 'number') }}</span>
                                        </div>
                                        <div class="h-2 overflow-hidden rounded-full bg-white/5">
                                            <div class="h-full rounded-full bg-[#3B82F6]" :style="{ width: barWidth(item.value, maxPlatformValue) }" />
                                        </div>
                                    </div>
                                    <p v-if="platformMix.length === 0" class="text-sm text-slate-400">{{ t('No installed devices recorded yet.') }}</p>
                                </div>
                            </article>

                            <article class="rounded-2xl border border-white/10 bg-[#111C30] p-4">
                                <h3 class="mb-4 font-semibold text-slate-50">{{ t('Top routes') }}</h3>
                                <div class="space-y-3">
                                    <div v-for="item in topRoutes" :key="item.label" class="space-y-1.5">
                                        <div class="flex justify-between gap-3 text-sm">
                                            <span class="truncate text-slate-400">{{ item.label }}</span>
                                            <span class="shrink-0 font-semibold text-slate-100">{{ metricValue(item.value, 'number') }}</span>
                                        </div>
                                        <div class="h-2 overflow-hidden rounded-full bg-white/5">
                                            <div class="h-full rounded-full bg-[#8B5CF6]" :style="{ width: barWidth(item.value, maxRouteValue) }" />
                                        </div>
                                    </div>
                                    <p v-if="topRoutes.length === 0" class="text-sm text-slate-400">{{ t('No in-app searches recorded yet.') }}</p>
                                </div>
                            </article>
                        </div>
                    </section>

                    <div
                        v-else
                        class="grid gap-4 xl:grid-cols-[minmax(0,1.55fr)_minmax(0,0.9fr)]"
                    >
                        <div class="grid gap-4">
                            <DashboardTiltCard :intensity="3.5">
                                <article class="dashboard-glass rounded-[1.25rem] border border-white/10 p-4 shadow-[0_24px_50px_-36px_rgba(59,130,246,0.55)]">
                                    <div class="mb-2 flex items-center justify-between gap-3">
                                        <div>
                                            <h3 class="font-semibold text-slate-50">{{ t('Revenue Trend') }}</h3>
                                            <p class="mt-0.5 text-xs text-slate-400">{{ t('Last 7 days') }}</p>
                                        </div>
                                        <button
                                            type="button"
                                            class="text-sm font-medium text-cyan-300 hover:text-cyan-200"
                                            @click="openFinanceDesk"
                                        >
                                            {{ t('Finance') }}
                                        </button>
                                    </div>
                                    <DashboardEChart
                                        :option="revenueChartOption"
                                        height="268px"
                                        compact-empty
                                        :empty="revenueTrend.length === 0 && orderTrend.length === 0"
                                        :empty-label="t('No revenue or order trend data for this period yet.')"
                                        @chart-click="onRevenueChartClick"
                                    >
                                        <template #emptyAction>
                                            <button
                                                type="button"
                                                class="rounded-lg border border-white/10 bg-[#16243A] px-3 py-1.5 text-xs font-medium text-cyan-300 hover:bg-[#1b2c46]"
                                                @click="openFinanceDesk"
                                            >
                                                {{ t('Finance') }}
                                            </button>
                                        </template>
                                    </DashboardEChart>
                                </article>
                            </DashboardTiltCard>

                            <div class="grid gap-4 lg:grid-cols-2">
                                <article class="dashboard-glass rounded-[1.25rem] border border-white/10 p-4">
                                    <div class="mb-2 flex items-center justify-between gap-3">
                                        <h3 class="font-semibold text-slate-50">{{ t('What customers buy') }}</h3>
                                        <Link
                                            :href="route('admin.orders.index')"
                                            class="text-sm font-medium text-cyan-300 hover:text-cyan-200"
                                        >
                                            {{ t('View orders') }}
                                        </Link>
                                    </div>
                                    <DashboardEChart
                                        :option="bookingDonutOption"
                                        height="260px"
                                        compact-empty
                                        :empty="serviceBreakdown.length === 0"
                                        :empty-label="t('No service mix data yet.')"
                                        @chart-click="onOrdersChartClick"
                                    >
                                        <template #emptyAction>
                                            <Link
                                                :href="route('admin.orders.index')"
                                                class="rounded-lg border border-white/10 bg-[#16243A] px-3 py-1.5 text-xs font-medium text-cyan-300 hover:bg-[#1b2c46]"
                                            >
                                                {{ t('View orders') }}
                                            </Link>
                                        </template>
                                    </DashboardEChart>
                                </article>

                                <article class="dashboard-glass rounded-[1.25rem] border border-white/10 p-4">
                                    <div class="mb-2 flex items-center justify-between gap-3">
                                        <h3 class="font-semibold text-slate-50">{{ t('Order distribution') }}</h3>
                                        <span class="text-xs text-slate-400">{{ t('Operations') }}</span>
                                    </div>
                                    <DashboardEChart
                                        :option="operationsBarOption"
                                        height="260px"
                                        compact-empty
                                        :empty="statusBreakdown.length === 0"
                                        :empty-label="t('No order distribution data yet.')"
                                        @chart-click="onOrdersChartClick"
                                    >
                                        <template #emptyAction>
                                            <Link
                                                :href="route('admin.orders.index')"
                                                class="rounded-lg border border-white/10 bg-[#16243A] px-3 py-1.5 text-xs font-medium text-cyan-300 hover:bg-[#1b2c46]"
                                            >
                                                {{ t('Open desk') }}
                                            </Link>
                                        </template>
                                    </DashboardEChart>
                                </article>
                            </div>
                        </div>

                        <div class="grid gap-4">
                            <article class="dashboard-glass rounded-[1.25rem] border border-white/10 p-4">
                                <div class="mb-2 flex items-center justify-between gap-3">
                                    <h3 class="font-semibold text-slate-50">{{ t('Inbox balance') }}</h3>
                                    <Link
                                        :href="route('admin.support.index')"
                                        class="text-sm font-medium text-cyan-300 hover:text-cyan-200"
                                    >
                                        {{ t('Open inbox') }}
                                    </Link>
                                </div>
                                <DashboardEChart
                                    :option="supportBarOption"
                                    height="200px"
                                    compact-empty
                                    :empty="supportBreakdown.length === 0"
                                    :empty-label="t('No support tickets recorded yet.')"
                                >
                                    <template #emptyAction>
                                        <Link
                                            :href="route('admin.support.index')"
                                            class="rounded-lg border border-white/10 bg-[#16243A] px-3 py-1.5 text-xs font-medium text-cyan-300 hover:bg-[#1b2c46]"
                                        >
                                            {{ t('Open inbox') }}
                                        </Link>
                                    </template>
                                </DashboardEChart>
                            </article>

                            <article class="dashboard-glass rounded-[1.25rem] border border-white/10 p-4">
                                <div class="mb-4 flex items-center justify-between gap-3">
                                    <h3 class="font-semibold text-slate-50">{{ t('Newest Orders') }}</h3>
                                    <Link
                                        :href="route('admin.orders.index')"
                                        class="text-sm font-medium text-cyan-300 hover:text-cyan-200"
                                    >
                                        {{ t('View all') }}
                                    </Link>
                                </div>

                                <div class="space-y-2.5">
                                    <Link
                                        v-for="order in latestOrders"
                                        :key="order.id"
                                        :href="route('admin.orders.show', order.id)"
                                        class="block rounded-2xl border border-white/10 bg-[#16243A]/55 px-3.5 py-3 transition hover:border-cyan-400/30 hover:bg-[#16243A]"
                                    >
                                        <div class="flex items-start justify-between gap-3">
                                            <div class="min-w-0">
                                                <p class="truncate font-semibold text-slate-50">{{ order.reference }}</p>
                                                <p class="mt-0.5 truncate text-sm text-slate-400">{{ order.customer_name }}</p>
                                            </div>
                                            <div class="shrink-0 text-end">
                                                <p class="text-sm font-semibold text-slate-50">{{ formatMoney(order.amount, order.currency) }}</p>
                                                <p class="mt-0.5 text-xs text-slate-500">{{ formatDateTime(order.created_at) }}</p>
                                            </div>
                                        </div>
                                        <div class="mt-2 flex flex-wrap gap-1.5">
                                            <span
                                                class="rounded-md px-2 py-0.5 text-[11px] font-medium"
                                                :class="statusBadgeTone(order.status)"
                                            >
                                                {{ formatLabel(order.status) }}
                                            </span>
                                            <span
                                                v-if="order.payment_status"
                                                class="rounded-md px-2 py-0.5 text-[11px] font-medium"
                                                :class="statusBadgeTone(order.payment_status)"
                                            >
                                                {{ formatLabel(order.payment_status) }}
                                            </span>
                                        </div>
                                    </Link>

                                    <div
                                        v-if="latestOrders.length === 0"
                                        class="rounded-2xl border border-white/5 bg-white/[0.025] px-4 py-5 text-center"
                                    >
                                        <p class="text-sm text-slate-400">
                                            {{ t('No recent orders available yet.') }}
                                        </p>
                                        <Link
                                            :href="route('admin.orders.index')"
                                            class="mt-3 inline-flex rounded-lg border border-white/10 bg-[#16243A] px-3 py-1.5 text-xs font-medium text-cyan-300 hover:bg-[#1b2c46]"
                                        >
                                            {{ t('View orders') }}
                                        </Link>
                                    </div>
                                </div>
                            </article>
                        </div>
                    </div>
                </template>
            </div>
        </section>
    </AdminLayout>
</template>

<style scoped>
.dashboard-premium {
    isolation: isolate;
}

.dashboard-glass {
    background:
        linear-gradient(180deg, rgba(22, 36, 58, 0.72), rgba(17, 28, 48, 0.92)),
        rgba(17, 28, 48, 0.88);
    backdrop-filter: blur(14px);
    box-shadow:
        inset 0 1px 0 rgba(148, 163, 184, 0.08),
        0 18px 40px -28px rgba(8, 13, 25, 0.9);
}

@media (prefers-reduced-motion: reduce) {
    .dashboard-premium :deep(.dashboard-tilt) {
        transform: none !important;
        transition: none !important;
    }
}
</style>
