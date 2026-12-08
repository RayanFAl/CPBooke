<script setup>
import AdminLayout from '../../layouts/AdminLayout.vue';
import AdminEmptyState from '../../components/AdminEmptyState.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { reactive } from 'vue';
import { useAdminLocale } from '../../composables/useAdminLocale';

const props = defineProps({
    logs: { type: Object, required: true },
    filters: { type: Object, required: true },
    overview: { type: Object, required: true },
    providers: { type: Array, default: () => [] },
    services: { type: Array, default: () => [] },
    retention_days: { type: Number, default: 30 },
    coverage_note: { type: String, default: '' },
});

const { t } = useAdminLocale();

const form = reactive({
    provider_id: props.filters.provider_id ?? '',
    status_code: props.filters.status_code ?? '',
    success: props.filters.success === true ? 'success' : (props.filters.success === false ? 'failed' : ''),
    service: props.filters.service || '',
    endpoint: props.filters.endpoint || '',
    correlation_id: props.filters.correlation_id || '',
    date_from: props.filters.date_from || '',
    date_to: props.filters.date_to || '',
});

const applyFilters = () => {
    router.get(route('admin.provider-api-logs.index'), {
        ...(form.provider_id !== '' ? { provider_id: form.provider_id } : {}),
        ...(form.status_code !== '' ? { status_code: form.status_code } : {}),
        ...(form.success ? { success: form.success } : {}),
        ...(form.service ? { service: form.service } : {}),
        ...(form.endpoint ? { endpoint: form.endpoint } : {}),
        ...(form.correlation_id ? { correlation_id: form.correlation_id } : {}),
        ...(form.date_from ? { date_from: form.date_from } : {}),
        ...(form.date_to ? { date_to: form.date_to } : {}),
    }, { preserveState: true, replace: true });
};

const formatTime = (value) => {
    if (!value) return '—';
    try {
        return new Date(value).toLocaleString();
    } catch {
        return value;
    }
};

const statusClass = (code) => {
    if (!code) return 'bg-slate-50 text-slate-700';
    if (code >= 500) return 'bg-rose-50 text-rose-700';
    if (code >= 400) return 'bg-amber-50 text-amber-700';
    return 'bg-emerald-50 text-emerald-700';
};
</script>

<template>
    <AdminLayout
        title="Provider API Logs"
        description="Sanitized provider sync and connection-test logs for technical review."
    >
        <Head :title="t('Provider API Logs')" />

        <section class="space-y-6">
            <div class="rounded-2xl border border-slate-200 bg-slate-50 px-4 py-3 text-sm text-slate-700">
                {{ t('Provider API logs are kept for :days days only.', { days: retention_days }) }}
            </div>

            <div
                v-if="coverage_note"
                class="rounded-2xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900"
            >
                {{ t(coverage_note) }}
            </div>

            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
                    <div class="text-xs uppercase tracking-wide text-slate-500">{{ t('Total requests') }}</div>
                    <div class="mt-1 text-2xl font-semibold text-slate-900">{{ overview.total ?? 0 }}</div>
                </div>
                <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
                    <div class="text-xs uppercase tracking-wide text-slate-500">{{ t('Success rate') }}</div>
                    <div class="mt-1 text-2xl font-semibold text-slate-900">{{ overview.success_rate ?? 0 }}%</div>
                </div>
                <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
                    <div class="text-xs uppercase tracking-wide text-slate-500">{{ t('Failures') }}</div>
                    <div class="mt-1 text-2xl font-semibold text-slate-900">{{ overview.failures ?? 0 }}</div>
                </div>
                <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
                    <div class="text-xs uppercase tracking-wide text-slate-500">{{ t('Avg response time') }}</div>
                    <div class="mt-1 text-2xl font-semibold text-slate-900">
                        {{ overview.avg_response_time_ms != null ? `${overview.avg_response_time_ms} ms` : '—' }}
                    </div>
                </div>
            </div>

            <form class="grid gap-3 rounded-3xl border border-slate-200 bg-white p-4 shadow-sm md:grid-cols-4 lg:grid-cols-8" @submit.prevent="applyFilters">
                <select v-model="form.provider_id" class="rounded-xl border border-slate-200 px-3 py-2 text-sm">
                    <option value="">{{ t('All providers') }}</option>
                    <option v-for="provider in providers" :key="provider.id" :value="provider.id">
                        {{ provider.name }}
                    </option>
                </select>
                <select v-model="form.service" class="rounded-xl border border-slate-200 px-3 py-2 text-sm">
                    <option value="">{{ t('All services') }}</option>
                    <option v-for="service in services" :key="service" :value="service">{{ service }}</option>
                </select>
                <input
                    v-model="form.endpoint"
                    type="search"
                    class="rounded-xl border border-slate-200 px-3 py-2 text-sm"
                    :placeholder="t('Endpoint')"
                >
                <select v-model="form.success" class="rounded-xl border border-slate-200 px-3 py-2 text-sm">
                    <option value="">{{ t('All results') }}</option>
                    <option value="success">{{ t('Success') }}</option>
                    <option value="failed">{{ t('Failed') }}</option>
                </select>
                <input
                    v-model="form.status_code"
                    type="number"
                    min="100"
                    max="599"
                    class="rounded-xl border border-slate-200 px-3 py-2 text-sm"
                    :placeholder="t('Status')"
                >
                <input
                    v-model="form.correlation_id"
                    type="search"
                    class="rounded-xl border border-slate-200 px-3 py-2 text-sm"
                    :placeholder="t('Correlation ID')"
                >
                <input v-model="form.date_from" type="date" class="rounded-xl border border-slate-200 px-3 py-2 text-sm">
                <input v-model="form.date_to" type="date" class="rounded-xl border border-slate-200 px-3 py-2 text-sm">
                <button type="submit" class="rounded-xl bg-slate-950 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 md:col-span-4 lg:col-span-8 lg:w-40">
                    {{ t('Filter') }}
                </button>
            </form>

            <div class="overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-sm">
                <div class="overflow-x-auto">
                    <table class="admin-data-table min-w-full divide-y divide-slate-200 text-sm">
                        <thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-500">
                            <tr>
                                <th class="px-4 py-3">{{ t('When') }}</th>
                                <th class="px-4 py-3">{{ t('Provider') }}</th>
                                <th class="px-4 py-3">{{ t('Operation') }}</th>
                                <th class="px-4 py-3">{{ t('Status') }}</th>
                                <th class="px-4 py-3">{{ t('Duration') }}</th>
                                <th class="px-4 py-3">{{ t('Result') }}</th>
                                <th class="px-4 py-3"></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="log in logs.data" :key="log.id" class="align-top hover:bg-slate-50/80">
                                <td class="px-4 py-3 text-slate-600">
                                    <div>{{ formatTime(log.occurred_at) }}</div>
                                    <div class="mt-1 text-xs text-slate-400">{{ log.correlation_id || '—' }}</div>
                                </td>
                                <td class="px-4 py-3">
                                    <div class="font-medium text-slate-900">{{ log.provider?.name || '—' }}</div>
                                    <div class="text-xs text-slate-500">{{ log.provider?.key || `#${log.provider_id}` }}</div>
                                </td>
                                <td class="px-4 py-3">
                                    <div class="font-medium text-slate-900">
                                        <span class="mr-2 rounded bg-slate-100 px-1.5 py-0.5 text-xs font-semibold">{{ log.http_method }}</span>
                                        {{ log.endpoint_label || log.endpoint_key }}
                                    </div>
                                    <div class="mt-1 text-xs text-slate-500">{{ log.service }} · {{ log.endpoint_path }}</div>
                                </td>
                                <td class="px-4 py-3">
                                    <span class="rounded-lg px-2 py-1 text-xs font-semibold" :class="statusClass(log.status_code)">
                                        {{ log.status_code ?? '—' }}
                                    </span>
                                </td>
                                <td class="px-4 py-3 text-slate-600">
                                    {{ log.response_time_ms != null ? `${log.response_time_ms} ms` : '—' }}
                                </td>
                                <td class="px-4 py-3">
                                    <span
                                        class="rounded-lg px-2 py-1 text-xs font-semibold"
                                        :class="log.success ? 'bg-emerald-50 text-emerald-700' : 'bg-rose-50 text-rose-700'"
                                    >
                                        {{ log.success ? t('Success') : t('Failed') }}
                                    </span>
                                    <div v-if="log.error_summary" class="mt-1 max-w-xs truncate text-xs text-rose-600">
                                        {{ log.error_summary }}
                                    </div>
                                </td>
                                <td class="px-4 py-3 text-right">
                                    <Link
                                        :href="route('admin.provider-api-logs.show', log.id)"
                                        class="text-sm font-medium text-[#2f6db8] hover:text-[#255991]"
                                    >
                                        {{ t('Details') }}
                                    </Link>
                                </td>
                            </tr>
                            <tr v-if="!logs.data?.length">
                                <td colspan="7" class="px-4 py-6">
                                    <AdminEmptyState
                                        title="No provider API logs found for the current filters."
                                        description="Sync an order or run a provider connection test, then refresh this page."
                                    />
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </section>
    </AdminLayout>
</template>
