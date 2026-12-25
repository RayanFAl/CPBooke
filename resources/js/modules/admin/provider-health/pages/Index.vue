<script setup>
import AdminLayout from '../../layouts/AdminLayout.vue';
import { Head, Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import { useAdminLocale } from '../../composables/useAdminLocale';

const props = defineProps({
    dashboard: { type: Object, required: true },
    thresholds: { type: Object, required: true },
    weights: { type: Object, required: true },
});

const { t, isArabic, translateText, settlementStatusLabel } = useAdminLocale();

const bandTone = (band) => {
    if (band === 'excellent') return 'border-emerald-200 bg-emerald-50 text-emerald-800';
    if (band === 'watch') return 'border-amber-200 bg-amber-50 text-amber-900';
    return 'border-rose-200 bg-rose-50 text-rose-900';
};

const apiTone = (status) => {
    if (status === 'online') return 'bg-emerald-100 text-emerald-800';
    if (status === 'degraded') return 'bg-amber-100 text-amber-900';
    if (status === 'offline') return 'bg-rose-100 text-rose-900';
    return 'bg-slate-100 text-slate-700';
};

const severityDot = (severity) => (severity === 'critical' ? '🔴' : '🟡');

const sortedProviders = computed(() =>
    [...(props.dashboard.providers ?? [])].sort((a, b) => a.health_score - b.health_score),
);

const formatTime = (value) => {
    if (!value) return '—';
    const date = new Date(value);
    if (Number.isNaN(date.getTime())) return value;

    return new Intl.DateTimeFormat(isArabic.value ? 'ar-LY' : 'en-GB', {
        dateStyle: 'medium',
        timeStyle: 'short',
    }).format(date);
};

const bandLabel = (band) => {
    if (band === 'excellent') return t('Excellent');
    if (band === 'watch') return t('Needs attention');
    if (band === 'critical') return t('Critical');
    return t('Unknown');
};

const apiLabel = (status) => {
    const labels = {
        online: 'Online',
        degraded: 'Degraded',
        offline: 'Offline',
        unknown: 'Unknown',
    };

    return t(labels[status] || 'Unknown');
};

const integrationLabel = (status) => {
    const labels = {
        not_configured: 'Not configured',
        sandbox: 'Sandbox',
        live: 'Live',
        error: 'Error',
        paused: 'Paused',
    };

    return t(labels[status] || status || 'Unknown');
};

const minutesLabel = (count) => {
    const value = Number(count ?? 0);

    if (!isArabic.value) {
        return `${value} ${value === 1 ? t('minute') : t('minutes')}`;
    }

    if (value === 1) return 'دقيقة واحدة';
    if (value === 2) return 'دقيقتان';
    if (value >= 3 && value <= 10) return `${value} دقائق`;
    return `${value} دقيقة`;
};

const currencyLabel = (currency) => (
    currency === 'LYD' && isArabic.value ? 'د.ل' : (currency || '')
);

const alertText = (message) => {
    const text = String(message || '');
    const wallet = text.match(/^Wallet below (.+) (.+) \((.+)\)$/);
    if (wallet) {
        return t('Wallet below :limit :currency (:balance)', {
            limit: wallet[1],
            currency: currencyLabel(wallet[2]) || wallet[2],
            balance: wallet[3],
        });
    }

    const stale = text.match(/^API has not responded successfully for (\d+)\+ minutes\.$/);
    if (stale) {
        return t('API has not responded successfully for :minutes+ minutes.', { minutes: stale[1] });
    }

    const errorRate = text.match(/^Error rate (.+)% in the last hour\.$/);
    if (errorRate) {
        return t('Error rate :rate% in the last hour.', { rate: errorRate[1] });
    }

    const failed = text.match(/^Failed operations in 24h: (\d+)\.$/);
    if (failed) {
        return t('Failed operations in 24h: :count.', { count: failed[1] });
    }

    const pending = text.match(/^(\d+) pending approvals linked to this provider\.$/);
    if (pending) {
        return t(':count pending approvals linked to this provider.', { count: pending[1] });
    }

    return translateText(text);
};
</script>

<template>
    <AdminLayout
        title="Provider Health"
        description="See which providers need attention before customers notice."
    >
        <Head :title="t('Provider Health')" />

        <section class="space-y-6">
            <p class="text-xs text-slate-500">
                {{ t('Updated') }}: {{ formatTime(dashboard.generated_at) }}
            </p>

            <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-5">
                <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
                    <p class="text-xs font-medium text-slate-500">{{ t('Providers') }}</p>
                    <p class="mt-2 text-2xl font-semibold text-slate-950">{{ dashboard.summary.providers_total }}</p>
                </div>
                <div class="rounded-2xl border border-emerald-200 bg-emerald-50 p-4 shadow-sm">
                    <p class="text-xs font-medium text-emerald-700">{{ t('Excellent') }}</p>
                    <p class="mt-2 text-2xl font-semibold text-emerald-900">{{ dashboard.summary.excellent }}</p>
                </div>
                <div class="rounded-2xl border border-amber-200 bg-amber-50 p-4 shadow-sm">
                    <p class="text-xs font-medium text-amber-700">{{ t('Needs attention') }}</p>
                    <p class="mt-2 text-2xl font-semibold text-amber-900">{{ dashboard.summary.watch }}</p>
                </div>
                <div class="rounded-2xl border border-rose-200 bg-rose-50 p-4 shadow-sm">
                    <p class="text-xs font-medium text-rose-700">{{ t('Critical') }}</p>
                    <p class="mt-2 text-2xl font-semibold text-rose-900">{{ dashboard.summary.critical }}</p>
                </div>
                <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
                    <p class="text-xs font-medium text-slate-500">{{ t('Avg health score') }}</p>
                    <p class="mt-2 text-2xl font-semibold text-slate-950">{{ dashboard.summary.average_score ?? '—' }}</p>
                </div>
            </div>

            <div class="rounded-3xl border border-slate-200 bg-white p-6 shadow-sm">
                <div class="flex items-center justify-between gap-3">
                    <h3 class="text-sm font-semibold text-slate-950">{{ t('Active alerts') }}</h3>
                    <span class="text-xs text-slate-500">
                        {{ t('Critical') }}: {{ dashboard.summary.critical_alerts }} · {{ t('Total') }}: {{ dashboard.summary.active_alerts }}
                    </span>
                </div>
                <ul v-if="dashboard.alerts.length" class="mt-4 space-y-2">
                    <li
                        v-for="(alert, index) in dashboard.alerts"
                        :key="`${alert.provider_id}-${alert.code}-${index}`"
                        class="flex gap-3 rounded-2xl border px-4 py-3 text-sm"
                        :class="alert.severity === 'critical' ? 'border-rose-200 bg-rose-50 text-rose-950' : 'border-amber-200 bg-amber-50 text-amber-950'"
                    >
                        <span aria-hidden="true">{{ severityDot(alert.severity) }}</span>
                        <div>
                            <p class="font-medium">{{ alert.provider_name }}</p>
                            <p class="mt-0.5 text-sm opacity-90">{{ alertText(alert.message) }}</p>
                        </div>
                    </li>
                </ul>
                <p v-else class="mt-4 text-sm text-slate-500">{{ t('No active provider alerts.') }}</p>
            </div>

            <div class="grid gap-4 xl:grid-cols-2">
                <article
                    v-for="provider in sortedProviders"
                    :key="provider.id"
                    class="rounded-3xl border bg-white p-5 shadow-sm"
                    :class="bandTone(provider.health_band).split(' ').slice(0, 2).join(' ')"
                >
                    <div class="flex items-start justify-between gap-3">
                        <div>
                            <h3 class="text-lg font-semibold text-slate-950">{{ provider.name }}</h3>
                            <p class="text-xs text-slate-500"><bdi dir="ltr">{{ provider.key }}</bdi> · {{ integrationLabel(provider.integration_status) }}</p>
                        </div>
                        <div class="text-end">
                            <p class="text-3xl font-semibold tabular-nums text-slate-950">{{ provider.health_score }}</p>
                            <p class="text-xs font-medium text-slate-600">{{ bandLabel(provider.health_band) }}</p>
                        </div>
                    </div>

                    <div class="mt-4 flex flex-wrap gap-2">
                        <span class="rounded-full px-2.5 py-1 text-xs font-medium" :class="apiTone(provider.api_status)">
                            {{ t('API') }} · {{ apiLabel(provider.api_status) }}
                        </span>
                        <span class="rounded-full bg-white/70 px-2.5 py-1 text-xs text-slate-700">
                            {{ t('Latency') }}: <bdi dir="ltr">{{ provider.avg_latency_ms != null ? `${provider.avg_latency_ms} ${t('ms')}` : '—' }}</bdi>
                        </span>
                        <span class="rounded-full bg-white/70 px-2.5 py-1 text-xs text-slate-700">
                            {{ t('Errors 1h') }}: <bdi dir="ltr">{{ provider.error_rate_1h != null ? `${provider.error_rate_1h}%` : '—' }}</bdi>
                        </span>
                    </div>

                    <dl class="mt-4 grid grid-cols-2 gap-3 text-sm">
                        <div>
                            <dt class="text-xs font-medium text-slate-500">{{ t('Wallet') }}</dt>
                            <dd class="mt-1 font-medium text-slate-950">
                                <bdi dir="ltr">{{ provider.wallet.balance ?? '—' }} {{ currencyLabel(provider.wallet.currency) }}</bdi>
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium text-slate-500">{{ t('Credit remaining') }}</dt>
                            <dd class="mt-1 font-medium text-slate-950"><bdi dir="ltr">{{ provider.credit_remaining ?? '—' }}</bdi></dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium text-slate-500">{{ t('Last sync') }}</dt>
                            <dd class="mt-1 font-medium text-slate-950">{{ formatTime(provider.last_successful_sync_at) }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium text-slate-500">{{ t('Failed ops 24h') }}</dt>
                            <dd class="mt-1 font-medium text-slate-950">{{ provider.failed_operations_24h }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium text-slate-500">{{ t('Settlement') }}</dt>
                            <dd class="mt-1 font-medium text-slate-950">
                                <template v-if="provider.settlement.latest_id">
                                    #{{ provider.settlement.latest_id }} · {{ settlementStatusLabel(provider.settlement.latest_status) }}
                                </template>
                                <template v-else>—</template>
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium text-slate-500">{{ t('Pending approvals') }}</dt>
                            <dd class="mt-1 font-medium text-slate-950">{{ provider.pending_approvals }}</dd>
                        </div>
                    </dl>

                    <div class="mt-4 flex flex-wrap gap-2 text-xs">
                        <Link
                            v-if="provider.wallet.id"
                            :href="route('admin.provider-wallets.show', provider.wallet.id)"
                            class="rounded-lg bg-[#2f6db8] px-3 py-1.5 font-medium text-white hover:bg-[#255991]"
                        >
                            {{ t('Wallet') }}
                        </Link>
                        <Link
                            :href="route('admin.settlements.index', { provider_id: provider.id })"
                            class="rounded-lg border border-slate-300 bg-white px-3 py-1.5 font-medium text-slate-800 hover:bg-slate-50"
                        >
                            {{ t('Settlements') }}
                        </Link>
                        <Link
                            :href="route('admin.approvals.index', { status: 'pending' })"
                            class="rounded-lg border border-slate-300 bg-white px-3 py-1.5 font-medium text-slate-800 hover:bg-slate-50"
                        >
                            {{ t('Approvals') }}
                        </Link>
                    </div>

                    <ul v-if="provider.alerts.length" class="mt-4 space-y-1 border-t border-black/5 pt-3 text-xs">
                        <li v-for="(alert, idx) in provider.alerts" :key="idx">
                            {{ severityDot(alert.severity) }} {{ alertText(alert.message) }}
                        </li>
                    </ul>
                </article>
            </div>

            <p v-if="sortedProviders.length === 0" class="rounded-3xl border border-dashed border-slate-300 bg-white p-10 text-center text-slate-500">
                {{ t('No providers configured yet.') }}
            </p>

            <div class="rounded-3xl border border-slate-200 bg-slate-50 p-5 text-xs text-slate-600">
                <p class="font-semibold text-slate-800">{{ t('Health score weights') }}</p>
                <p class="mt-2">
                    {{ t('API') }} <bdi dir="ltr">{{ weights.api }}%</bdi> · {{ t('Wallet') }} <bdi dir="ltr">{{ weights.wallet }}%</bdi> · {{ t('Error rate') }} <bdi dir="ltr">{{ weights.error_rate }}%</bdi>
                    · {{ t('Settlement') }} <bdi dir="ltr">{{ weights.settlement }}%</bdi> · {{ t('Pending ops') }} <bdi dir="ltr">{{ weights.pending }}%</bdi>
                </p>
                <p class="mt-2">
                    {{ t('Critical wallet threshold') }}: <bdi dir="ltr">{{ thresholds.wallet_critical }}</bdi> ·
                    {{ t('Error rate warn') }}: <bdi dir="ltr">{{ thresholds.error_rate_warn }}%</bdi> ·
                    {{ t('API offline after') }}: {{ minutesLabel(thresholds.api_offline_minutes) }}
                </p>
            </div>
        </section>
    </AdminLayout>
</template>
