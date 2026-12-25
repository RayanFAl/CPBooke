<script setup>
import AdminLayout from '../../layouts/AdminLayout.vue';
import AdminBadge from '../../components/AdminBadge.vue';
import AdminButton from '../../components/AdminButton.vue';
import AdminDrawer from '../../components/AdminDrawer.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { useAdminLocale } from '../../composables/useAdminLocale';
import { alertSeverityMap, healthStatusMap } from '../../config/statusPalette';

const props = defineProps({
    dashboard: { type: Object, required: true },
    can_manage: { type: Boolean, default: false },
});

const { t, locale } = useAdminLocale();

const activeTab = ref('status');
const alertFilter = ref('all');
const signalFilter = ref('all');
const historyFilter = ref('all');
const selectedEvent = ref(null);
const selectedService = ref(null);

const probesForm = useForm({});

const tabs = computed(() => [
    { id: 'status', label: t('Status') },
    { id: 'services', label: t('Services') },
    { id: 'alerts', label: t('Alerts') },
    { id: 'events', label: t('Recent issues') },
]);

const signalCards = [
    { key: 'queue_jobs', label: 'Queue Jobs', group: 'runtime' },
    { key: 'failed_jobs', label: 'Failed Jobs', group: 'runtime' },
    { key: 'exceptions_1h', label: 'Exceptions (1h)', group: 'runtime' },
    { key: 'slow_requests_1h', label: 'Slow Requests (1h)', group: 'runtime' },
    { key: 'api_errors_1h', label: 'API Errors (1h)', group: 'runtime' },
    { key: 'wallet_alerts', label: 'Wallet Alerts', group: 'ops' },
    { key: 'settlement_alerts', label: 'Settlement Alerts', group: 'ops' },
    { key: 'pending_approvals', label: 'Pending Approvals', group: 'ops' },
    { key: 'failed_approvals_24h', label: 'Failed Approvals (24h)', group: 'ops' },
    { key: 'email_failures_24h', label: 'Email Failures', group: 'channels' },
    { key: 'whatsapp_failures_24h', label: 'WhatsApp Failures', group: 'channels' },
    { key: 'sms_failures_24h', label: 'SMS Failures', group: 'channels' },
];

const overviewSignalKeys = [
    'failed_jobs',
    'exceptions_1h',
    'slow_requests_1h',
    'api_errors_1h',
    'pending_approvals',
    'wallet_alerts',
];

const criticalAlerts = computed(() =>
    (props.dashboard.alerts ?? []).filter((alert) => normalizeSeverity(alert.severity) === 'critical'),
);

const warningAlerts = computed(() =>
    (props.dashboard.alerts ?? []).filter((alert) => normalizeSeverity(alert.severity) === 'warning'),
);

const infoAlerts = computed(() =>
    (props.dashboard.alerts ?? []).filter((alert) => {
        const severity = normalizeSeverity(alert.severity);

        return severity !== 'critical' && severity !== 'warning';
    }),
);

const filteredAlerts = computed(() => {
    const alerts = props.dashboard.alerts ?? [];

    if (alertFilter.value === 'critical') {
        return alerts.filter((alert) => normalizeSeverity(alert.severity) === 'critical');
    }

    if (alertFilter.value === 'warning') {
        return alerts.filter((alert) => normalizeSeverity(alert.severity) === 'warning');
    }

    if (alertFilter.value === 'info') {
        return alerts.filter((alert) => {
            const severity = normalizeSeverity(alert.severity);

            return severity !== 'critical' && severity !== 'warning';
        });
    }

    return alerts;
});

const filteredSignals = computed(() => {
    if (signalFilter.value === 'all') {
        return signalCards;
    }

    return signalCards.filter((card) => card.group === signalFilter.value);
});

const overviewSignals = computed(() =>
    signalCards
        .filter((card) => overviewSignalKeys.includes(card.key))
        .map((card) => ({
            ...card,
            value: props.dashboard.signals?.[card.key] ?? 0,
        })),
);

const alertHistory = computed(() => {
    const exceptions = (props.dashboard.recent_exceptions ?? []).map((event) => ({
        ...event,
        history_type: 'exceptions',
        history_label: t('Exceptions'),
    }));
    const slow = (props.dashboard.recent_slow_requests ?? []).map((event) => ({
        ...event,
        history_type: 'slow',
        history_label: t('Slow requests'),
    }));
    const apiErrors = (props.dashboard.recent_api_errors ?? []).map((event) => ({
        ...event,
        history_type: 'api',
        history_label: t('API errors'),
    }));

    const merged = [...exceptions, ...slow, ...apiErrors]
        .sort((a, b) => new Date(b.created_at || 0) - new Date(a.created_at || 0));

    if (historyFilter.value === 'all') {
        return merged;
    }

    return merged.filter((event) => event.history_type === historyFilter.value);
});

const systemTone = computed(() => {
    if (Number(props.dashboard.summary?.services_fail) > 0 || criticalAlerts.value.length > 0) {
        return {
            label: t('Critical'),
            className: 'border-rose-200 bg-rose-50 text-rose-950',
            badge: 'error',
        };
    }

    if (Number(props.dashboard.summary?.services_warn) > 0 || warningAlerts.value.length > 0) {
        return {
            label: t('Warnings'),
            className: 'border-amber-200 bg-amber-50 text-amber-950',
            badge: 'warning',
        };
    }

    if (infoAlerts.value.length > 0) {
        return {
            label: t('Informational'),
            className: 'border-sky-200 bg-sky-50 text-sky-950',
            badge: 'info',
        };
    }

    return {
        label: t('Healthy'),
        className: 'border-emerald-200 bg-emerald-50 text-emerald-950',
        badge: 'success',
    };
});

const showProviderHealthHint = computed(() => (
    Number(props.dashboard.signals?.wallet_alerts ?? 0) > 0
    || Number(props.dashboard.signals?.settlement_alerts ?? 0) > 0
));

const healthBadge = (status) => healthStatusMap[status] ?? healthStatusMap.fail;

const alertBadge = (severity) => {
    const key = normalizeSeverity(severity);

    if (alertSeverityMap[key]) {
        return alertSeverityMap[key];
    }

    if (key === 'info' || key === 'informational') {
        return { variant: 'info', label: 'Informational' };
    }

    return alertSeverityMap.warning;
};

const normalizeSeverity = (severity) => String(severity ?? '').toLowerCase();

const statusTone = (status) => {
    if (status === 'ok') {
        return 'border-emerald-200 bg-emerald-50 text-emerald-900';
    }

    if (status === 'warn') {
        return 'border-amber-200 bg-amber-50 text-amber-950';
    }

    return 'border-rose-200 bg-rose-50 text-rose-950';
};

const alertRowTone = (severity) => {
    const key = normalizeSeverity(severity);

    if (key === 'critical') {
        return 'border-rose-200 bg-rose-50 text-rose-950';
    }

    if (key === 'info' || key === 'informational') {
        return 'border-sky-200 bg-sky-50 text-sky-950';
    }

    return 'border-amber-200 bg-amber-50 text-amber-950';
};

const signalValueTone = (key, value) => {
    const count = Number(value ?? 0);

    if (['failed_jobs', 'exceptions_1h', 'api_errors_1h', 'wallet_alerts', 'settlement_alerts', 'failed_approvals_24h'].includes(key) && count > 0) {
        return 'text-rose-700';
    }

    if (['slow_requests_1h', 'email_failures_24h', 'whatsapp_failures_24h', 'sms_failures_24h', 'pending_approvals'].includes(key) && count > 0) {
        return 'text-amber-700';
    }

    return 'text-slate-950';
};

const formatTime = (value) => {
    if (!value) {
        return '—';
    }

    const date = new Date(value);
    if (Number.isNaN(date.getTime())) {
        return value;
    }

    return new Intl.DateTimeFormat(locale.value === 'ar' ? 'ar-LY' : 'en-GB', {
        dateStyle: 'medium',
        timeStyle: 'short',
    }).format(date);
};

const localizeHealthText = (value) => {
    if (!value) {
        return '—';
    }

    const text = String(value);
    const direct = t(text);
    if (direct !== text) {
        return direct;
    }

    const queue = text.match(/^Queue pending=(\d+), failed=(\d+)$/);
    if (queue) {
        return t('Queue pending :pending, failed :failed', { pending: queue[1], failed: queue[2] });
    }

    const failedJobs = text.match(/^Failed jobs: (\d+)$/);
    if (failedJobs) {
        return t('Failed jobs: :count', { count: failedJobs[1] });
    }

    const wallets = text.match(/^(\d+) provider wallet\(s\) below threshold$/);
    if (wallets) {
        return t(':count provider wallet(s) below threshold', { count: wallets[1] });
    }

    const settlements = text.match(/^(\d+) past settlement period\(s\) still open$/);
    if (settlements) {
        return t(':count past settlement period(s) still open', { count: settlements[1] });
    }

    const emailFailures = text.match(/^Email failures \(24h\): (\d+)$/);
    if (emailFailures) {
        return t('Email failures (24h): :count', { count: emailFailures[1] });
    }

    const whatsappFailures = text.match(/^WhatsApp failures \(24h\): (\d+)$/);
    if (whatsappFailures) {
        return t('WhatsApp failures (24h): :count', { count: whatsappFailures[1] });
    }

    const exceptions = text.match(/^Exceptions in last hour: (\d+)$/);
    if (exceptions) {
        return t('Exceptions in last hour: :count', { count: exceptions[1] });
    }

    const integration = text.match(/^(.+) integration status: (.+)$/);
    if (integration) {
        return t(':label integration status: :status', { label: t(integration[1]), status: t(integration[2]) });
    }

    const labeled = text.match(/^([^:]+): (.+)$/);
    if (labeled) {
        return `${t(labeled[1].trim())}: ${localizeHealthText(labeled[2])}`;
    }

    const notConfigured = text.match(/^(.+) not configured(?:; (\d+) failures in 24h)?$/);
    if (notConfigured) {
        const base = t(':label not configured', { label: t(notConfigured[1]) });
        return notConfigured[2] ? `${base}; ${t(':count failures in 24h', { count: notConfigured[2] })}` : base;
    }

    const configured = text.match(/^(.+) configured(?:; (\d+) failures in 24h)?$/);
    if (configured) {
        const base = t(':label configured', { label: t(configured[1]) });
        return configured[2] ? `${base}; ${t(':count failures in 24h', { count: configured[2] })}` : base;
    }

    const providerMissing = text.match(/^(.+) provider not configured yet$/);
    if (providerMissing) {
        return t(':label provider not configured yet', { label: t(providerMissing[1]) });
    }

    const live = text.match(/^(.+) live$/);
    if (live) {
        return t(':label live', { label: t(live[1]) });
    }

    const apiFailures = text.match(/^(.+) has (\d+) API failures in 1h$/);
    if (apiFailures) {
        return t(':label has :count API failures in 1h', { label: t(apiFailures[1]), count: apiFailures[2] });
    }

    return text;
};

const changeTab = (tabId) => {
    activeTab.value = tabId;
};

const runProbes = () => {
    if (!props.can_manage || probesForm.processing) {
        return;
    }

    probesForm.post(route('admin.monitoring.run-probes'), {
        preserveScroll: true,
    });
};

const openEvent = (event, source) => {
    selectedEvent.value = { ...event, source };
};

const closeEventDrawer = () => {
    selectedEvent.value = null;
};

const openService = (service) => {
    selectedService.value = service;
};

const closeServiceDrawer = () => {
    selectedService.value = null;
};

const signalRelatedEvents = (key) => {
    if (key === 'exceptions_1h') {
        return props.dashboard.recent_exceptions ?? [];
    }

    if (key === 'slow_requests_1h') {
        return props.dashboard.recent_slow_requests ?? [];
    }

    if (key === 'api_errors_1h') {
        return props.dashboard.recent_api_errors ?? [];
    }

    return [];
};
</script>

<template>
    <Head :title="t('System health')" />

    <AdminLayout title="System health">
        <section class="space-y-4">
            <div class="rounded-2xl border border-slate-200 bg-white shadow-sm">
                <div class="flex flex-col gap-3 border-b border-slate-200 px-4 py-4 sm:flex-row sm:items-center sm:justify-between sm:px-5">
                    <div class="flex flex-wrap items-center gap-2">
                        <AdminBadge :variant="systemTone.badge" :label="systemTone.label" />
                        <p class="text-sm text-slate-500">
                            {{ t('Updated') }}: {{ formatTime(dashboard.generated_at) }}
                        </p>
                    </div>

                    <AdminButton
                        v-if="can_manage"
                        size="sm"
                        variant="secondary"
                        :processing="probesForm.processing"
                        :disabled="probesForm.processing"
                        @click="runProbes"
                    >
                        {{ probesForm.processing ? t('Running probes…') : t('Run check') }}
                    </AdminButton>
                </div>

                <div class="px-3 py-3 sm:px-4">
                    <nav class="flex gap-1 overflow-x-auto" aria-label="System health">
                        <button
                            v-for="tab in tabs"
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

            <!-- Status -->
            <div v-show="activeTab === 'status'" class="space-y-4">
                <div class="grid gap-3 sm:grid-cols-3">
                    <div class="rounded-2xl border border-emerald-200 bg-emerald-50 px-4 py-4">
                        <p class="text-sm text-emerald-700">{{ t('Healthy') }}</p>
                        <p class="mt-1 text-2xl font-semibold tabular-nums text-emerald-950">{{ dashboard.summary.services_ok }}</p>
                    </div>
                    <div class="rounded-2xl border border-amber-200 bg-amber-50 px-4 py-4">
                        <p class="text-sm text-amber-700">{{ t('Warnings') }}</p>
                        <p class="mt-1 text-2xl font-semibold tabular-nums text-amber-950">{{ dashboard.summary.services_warn }}</p>
                    </div>
                    <div class="rounded-2xl border border-rose-200 bg-rose-50 px-4 py-4">
                        <p class="text-sm text-rose-700">{{ t('Critical') }}</p>
                        <p class="mt-1 text-2xl font-semibold tabular-nums text-rose-950">{{ dashboard.summary.services_fail }}</p>
                    </div>
                </div>

                <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:p-5">
                    <div class="flex items-center justify-between gap-2">
                        <h2 class="text-base font-semibold text-slate-950">{{ t('Key counters') }}</h2>
                        <button
                            type="button"
                            class="text-sm font-medium text-[#2f6db8] hover:text-[#255991]"
                            @click="changeTab('alerts')"
                        >
                            {{ t('All counters') }}
                        </button>
                    </div>

                    <div class="mt-3 grid gap-2 sm:grid-cols-2 xl:grid-cols-3">
                        <div
                            v-for="signal in overviewSignals"
                            :key="`overview-${signal.key}`"
                            class="rounded-xl border border-slate-200 px-3.5 py-3"
                        >
                            <p class="text-sm text-slate-500">{{ t(signal.label) }}</p>
                            <p class="mt-1 text-xl font-semibold tabular-nums" :class="signalValueTone(signal.key, signal.value)">
                                {{ signal.value }}
                            </p>
                        </div>
                    </div>

                    <p
                        v-if="showProviderHealthHint"
                        class="mt-3 rounded-xl border border-amber-200 bg-amber-50 px-3.5 py-3 text-sm text-amber-950"
                    >
                        {{ t('Provider wallets or settlements need attention.') }}
                        <Link
                            :href="route('admin.provider-health.index')"
                            class="ms-1 font-semibold text-[#255991] underline"
                        >
                            {{ t('Open Provider Health') }}
                        </Link>
                    </p>
                </div>

                <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:p-5">
                    <div class="flex items-center justify-between gap-2">
                        <h2 class="text-base font-semibold text-slate-950">{{ t('Active Alerts') }}</h2>
                        <button
                            type="button"
                            class="text-sm font-medium text-[#2f6db8] hover:text-[#255991]"
                            @click="changeTab('alerts')"
                        >
                            {{ t('View all') }}
                        </button>
                    </div>

                    <ul v-if="criticalAlerts.length" class="mt-3 space-y-2">
                        <li
                            v-for="(alert, index) in criticalAlerts.slice(0, 5)"
                            :key="`critical-${alert.code}-${index}`"
                            class="flex flex-wrap items-center gap-2 rounded-xl border border-rose-200 bg-rose-50 px-3.5 py-3 text-sm text-rose-950"
                        >
                            <AdminBadge
                                :variant="alertBadge(alert.severity).variant"
                                :label="alertBadge(alert.severity).label"
                            />
                            <span>{{ localizeHealthText(alert.message) }}</span>
                        </li>
                    </ul>
                    <p v-else class="mt-3 text-sm text-emerald-700">{{ t('No critical alerts.') }}</p>
                </div>
            </div>

            <!-- Services -->
            <div v-show="activeTab === 'services'" class="space-y-4">
                <div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
                    <div class="hidden md:block">
                        <table class="min-w-full divide-y divide-slate-200 text-sm">
                            <thead class="bg-slate-50 text-start text-xs font-semibold text-slate-500">
                                <tr>
                                    <th class="px-4 py-3">{{ t('Service') }}</th>
                                    <th class="px-4 py-3">{{ t('Status') }}</th>
                                    <th class="px-4 py-3">{{ t('Latency') }}</th>
                                    <th class="px-4 py-3">{{ t('Message') }}</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <tr
                                    v-for="service in dashboard.services"
                                    :key="service.key"
                                    class="cursor-pointer align-top transition hover:bg-slate-50/80"
                                    @click="openService(service)"
                                >
                                    <td class="px-4 py-3.5 font-medium text-slate-950">{{ t(service.label) }}</td>
                                    <td class="px-4 py-3.5">
                                        <AdminBadge
                                            :variant="healthBadge(service.status).variant"
                                            :label="healthBadge(service.status).label"
                                        />
                                    </td>
                                    <td class="px-4 py-3.5 tabular-nums text-slate-600">
                                        {{ service.latency_ms != null ? `${service.latency_ms} ms` : '—' }}
                                    </td>
                                    <td class="px-4 py-3.5 text-slate-600">
                                        <p class="line-clamp-1 max-w-md">{{ localizeHealthText(service.message) }}</p>
                                    </td>
                                </tr>
                                <tr v-if="!(dashboard.services ?? []).length">
                                    <td colspan="4" class="px-4 py-10 text-center text-slate-500">
                                        {{ t('No service checks available.') }}
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <div class="divide-y divide-slate-100 md:hidden">
                        <button
                            v-for="service in dashboard.services"
                            :key="`mobile-${service.key}`"
                            type="button"
                            class="block w-full px-4 py-4 text-start"
                            @click="openService(service)"
                        >
                            <div class="flex items-start justify-between gap-3">
                                <div class="min-w-0">
                                    <p class="font-semibold text-slate-950">{{ t(service.label) }}</p>
                                    <p class="mt-1 line-clamp-2 text-sm text-slate-600">{{ localizeHealthText(service.message) }}</p>
                                </div>
                                <AdminBadge
                                    :variant="healthBadge(service.status).variant"
                                    :label="healthBadge(service.status).label"
                                />
                            </div>
                            <p class="mt-2 text-xs tabular-nums text-slate-500">
                                {{ service.latency_ms != null ? `${service.latency_ms} ms` : t('No latency') }}
                            </p>
                        </button>

                        <p v-if="!(dashboard.services ?? []).length" class="px-4 py-10 text-center text-sm text-slate-500">
                            {{ t('No service checks available.') }}
                        </p>
                    </div>
                </div>
            </div>

            <!-- Alerts + counters -->
            <div v-show="activeTab === 'alerts'" class="space-y-4">
                <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:p-5">
                    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                        <h2 class="text-base font-semibold text-slate-950">{{ t('Active Alerts') }}</h2>
                        <div class="inline-flex flex-wrap rounded-xl bg-slate-100 p-1">
                            <button
                                v-for="option in [
                                    { id: 'all', label: t('All') },
                                    { id: 'critical', label: t('Critical') },
                                    { id: 'warning', label: t('Warnings') },
                                    { id: 'info', label: t('Informational') },
                                ]"
                                :key="option.id"
                                type="button"
                                class="rounded-lg px-3 py-1.5 text-xs font-semibold transition"
                                :class="alertFilter === option.id ? 'bg-white text-slate-950 shadow-sm' : 'text-slate-500'"
                                @click="alertFilter = option.id"
                            >
                                {{ option.label }}
                            </button>
                        </div>
                    </div>

                    <ul v-if="filteredAlerts.length" class="mt-4 space-y-2">
                        <li
                            v-for="(alert, index) in filteredAlerts"
                            :key="`alert-${alert.code}-${index}`"
                            class="flex flex-wrap items-center gap-2 rounded-xl border px-3.5 py-3 text-sm"
                            :class="alertRowTone(alert.severity)"
                        >
                            <AdminBadge
                                :variant="alertBadge(alert.severity).variant"
                                :label="alertBadge(alert.severity).label"
                            />
                            <span>{{ localizeHealthText(alert.message) }}</span>
                            <Link
                                v-if="alert.code === 'wallet_alerts' || alert.code === 'settlement_alerts'"
                                :href="route('admin.provider-health.index')"
                                class="ms-auto text-xs font-semibold text-[#255991] underline"
                            >
                                {{ t('Provider Health') }}
                            </Link>
                        </li>
                    </ul>
                    <p v-else class="mt-4 text-sm text-slate-500">{{ t('No active alerts.') }}</p>
                </div>

                <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:p-5">
                    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                        <h2 class="text-base font-semibold text-slate-950">{{ t('Counters') }}</h2>
                        <div class="inline-flex flex-wrap rounded-xl bg-slate-100 p-1">
                            <button
                                v-for="option in [
                                    { id: 'all', label: t('All') },
                                    { id: 'runtime', label: t('Runtime') },
                                    { id: 'channels', label: t('Channels') },
                                    { id: 'ops', label: t('Ops') },
                                ]"
                                :key="option.id"
                                type="button"
                                class="rounded-lg px-3 py-1.5 text-xs font-semibold transition"
                                :class="signalFilter === option.id ? 'bg-white text-slate-950 shadow-sm' : 'text-slate-500'"
                                @click="signalFilter = option.id"
                            >
                                {{ option.label }}
                            </button>
                        </div>
                    </div>

                    <div class="mt-4 grid gap-2 sm:grid-cols-2 xl:grid-cols-3">
                        <div
                            v-for="card in filteredSignals"
                            :key="card.key"
                            class="rounded-xl border border-slate-200 px-3.5 py-3"
                        >
                            <div class="flex items-start justify-between gap-3">
                                <p class="text-sm text-slate-600">{{ t(card.label) }}</p>
                                <p
                                    class="text-lg font-semibold tabular-nums"
                                    :class="signalValueTone(card.key, dashboard.signals?.[card.key])"
                                >
                                    {{ dashboard.signals?.[card.key] ?? 0 }}
                                </p>
                            </div>
                            <button
                                v-if="signalRelatedEvents(card.key).length"
                                type="button"
                                class="mt-2 text-xs font-semibold text-[#2f6db8] hover:underline"
                                @click="changeTab('events'); historyFilter = card.key === 'exceptions_1h' ? 'exceptions' : (card.key === 'slow_requests_1h' ? 'slow' : 'api')"
                            >
                                {{ t('Recent issues') }}
                            </button>
                            <Link
                                v-else-if="(card.key === 'wallet_alerts' || card.key === 'settlement_alerts') && Number(dashboard.signals?.[card.key]) > 0"
                                :href="route('admin.provider-health.index')"
                                class="mt-2 inline-block text-xs font-semibold text-[#2f6db8] hover:underline"
                            >
                                {{ t('Open Provider Health') }}
                            </Link>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Recent issues -->
            <div v-show="activeTab === 'events'" class="space-y-4">
                <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:p-5">
                    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                        <h2 class="text-base font-semibold text-slate-950">{{ t('Recent issues') }}</h2>
                        <div class="inline-flex flex-wrap rounded-xl bg-slate-100 p-1">
                            <button
                                v-for="option in [
                                    { id: 'all', label: t('All') },
                                    { id: 'exceptions', label: t('Exceptions') },
                                    { id: 'slow', label: t('Slow requests') },
                                    { id: 'api', label: t('API errors') },
                                ]"
                                :key="option.id"
                                type="button"
                                class="rounded-lg px-3 py-1.5 text-xs font-semibold transition"
                                :class="historyFilter === option.id ? 'bg-white text-slate-950 shadow-sm' : 'text-slate-500'"
                                @click="historyFilter = option.id"
                            >
                                {{ option.label }}
                            </button>
                        </div>
                    </div>

                    <ul v-if="alertHistory.length" class="mt-4 divide-y divide-slate-100 rounded-xl border border-slate-200">
                        <li
                            v-for="event in alertHistory"
                            :key="`history-${event.history_type}-${event.id}`"
                        >
                            <button
                                type="button"
                                class="flex w-full flex-col gap-1 px-3.5 py-3 text-start transition hover:bg-slate-50 sm:flex-row sm:items-center sm:justify-between"
                                @click="openEvent(event, event.history_label)"
                            >
                                <div class="min-w-0">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <span class="rounded-md bg-slate-100 px-2 py-0.5 text-[11px] font-semibold text-slate-600">
                                            {{ event.history_label }}
                                        </span>
                                    </div>
                                    <p class="mt-1 truncate text-sm font-medium text-slate-900">{{ localizeHealthText(event.message) }}</p>
                                </div>
                                <p class="shrink-0 text-xs text-slate-500">{{ formatTime(event.created_at) }}</p>
                            </button>
                        </li>
                    </ul>
                    <p v-else class="mt-4 text-sm text-slate-500">{{ t('No historical events yet.') }}</p>
                </div>
            </div>
        </section>

        <AdminDrawer
            :show="Boolean(selectedEvent)"
            :title="t('Event details')"
            :subtitle="selectedEvent?.source || t('System health')"
            size="md"
            @close="closeEventDrawer"
        >
            <div v-if="selectedEvent" class="space-y-4 text-sm">
                <div class="rounded-xl border border-slate-200 bg-slate-50 px-3.5 py-3">
                    <p class="font-medium text-slate-950">{{ localizeHealthText(selectedEvent.message) }}</p>
                    <p class="mt-2 text-xs text-slate-500">{{ formatTime(selectedEvent.created_at) }}</p>
                </div>
                <dl class="space-y-2">
                    <div class="flex justify-between gap-3">
                        <dt class="text-slate-500">{{ t('ID') }}</dt>
                        <dd class="font-mono text-slate-900">{{ selectedEvent.id }}</dd>
                    </div>
                    <div v-if="selectedEvent.severity" class="flex justify-between gap-3">
                        <dt class="text-slate-500">{{ t('Severity') }}</dt>
                        <dd class="text-slate-900">{{ t(selectedEvent.severity) }}</dd>
                    </div>
                    <div v-if="selectedEvent.source" class="flex justify-between gap-3">
                        <dt class="text-slate-500">{{ t('Source') }}</dt>
                        <dd class="text-slate-900">{{ selectedEvent.source }}</dd>
                    </div>
                    <div v-if="selectedEvent.level" class="flex justify-between gap-3">
                        <dt class="text-slate-500">{{ t('Level') }}</dt>
                        <dd class="text-slate-900">{{ t(selectedEvent.level) }}</dd>
                    </div>
                    <div v-if="selectedEvent.context" class="space-y-1">
                        <dt class="text-slate-500">{{ t('Context') }}</dt>
                        <dd class="overflow-x-auto rounded-lg bg-slate-950 px-3 py-2 font-mono text-xs text-slate-100">
                            {{ typeof selectedEvent.context === 'string' ? selectedEvent.context : JSON.stringify(selectedEvent.context, null, 2) }}
                        </dd>
                    </div>
                </dl>
            </div>
        </AdminDrawer>

        <AdminDrawer
            :show="Boolean(selectedService)"
            :title="selectedService?.label ? t(selectedService.label) : t('Service')"
            :subtitle="t('Service details')"
            size="md"
            @close="closeServiceDrawer"
        >
            <div v-if="selectedService" class="space-y-4 text-sm">
                <div
                    class="rounded-xl border px-3.5 py-3"
                    :class="statusTone(selectedService.status)"
                >
                    <div class="flex items-center justify-between gap-3">
                        <AdminBadge
                            :variant="healthBadge(selectedService.status).variant"
                            :label="healthBadge(selectedService.status).label"
                        />
                        <span class="tabular-nums">
                            {{ selectedService.latency_ms != null ? `${selectedService.latency_ms} ms` : '—' }}
                        </span>
                    </div>
                    <p class="mt-3">{{ localizeHealthText(selectedService.message) }}</p>
                </div>
                <pre
                    v-if="selectedService.meta && Object.keys(selectedService.meta).length"
                    class="overflow-x-auto rounded-xl bg-slate-950 px-3 py-2 font-mono text-xs leading-5 text-slate-100"
                >{{ JSON.stringify(selectedService.meta, null, 2) }}</pre>
            </div>
        </AdminDrawer>
    </AdminLayout>
</template>
