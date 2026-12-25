<script setup>
import AdminLayout from '../../layouts/AdminLayout.vue';
import AdminEmptyState from '../../components/AdminEmptyState.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { reactive } from 'vue';
import { useAdminLocale } from '../../composables/useAdminLocale';

const props = defineProps({
    logs: { type: Object, required: true },
    filters: { type: Object, required: true },
    logging_enabled: { type: Boolean, default: true },
    retention_days: { type: Number, default: 30 },
});

const { t, locale, paginationLabel } = useAdminLocale();

const form = reactive({
    search: props.filters.search || '',
    user_id: props.filters.user_id || '',
    method: props.filters.method || '',
    path: props.filters.path || '',
    status_code: props.filters.status_code || '',
});

const applyFilters = () => {
    router.get(route('admin.api-traffic.index'), {
        ...(form.search ? { search: form.search } : {}),
        ...(form.user_id ? { user_id: form.user_id } : {}),
        ...(form.method ? { method: form.method } : {}),
        ...(form.path ? { path: form.path } : {}),
        ...(form.status_code ? { status_code: form.status_code } : {}),
    }, { preserveState: true, replace: true });
};

const formatTime = (value) => {
    if (!value) return '—';
    const date = new Date(value);
    if (Number.isNaN(date.getTime())) return value;

    return new Intl.DateTimeFormat(locale.value === 'ar' ? 'ar-LY' : 'en-GB', {
        dateStyle: 'medium',
        timeStyle: 'short',
    }).format(date);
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
        title="API Traffic"
        description="See customer app requests and responses. Sensitive fields stay hidden."
    >
        <Head :title="t('API Traffic')" />

        <section class="space-y-6">
            <div
                v-if="!logging_enabled"
                class="rounded-2xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900"
            >
                {{ t('User API logging is currently disabled.') }}
            </div>

            <div class="rounded-2xl border border-slate-200 bg-slate-50 px-4 py-3 text-sm text-slate-700">
                {{ t('Customer API movement logs are kept for :days days only.', { days: retention_days }) }}
            </div>

            <form class="grid gap-3 rounded-3xl border border-slate-200 bg-white p-4 shadow-sm md:grid-cols-6" @submit.prevent="applyFilters">
                <input
                    v-model="form.search"
                    type="search"
                    class="rounded-xl border border-slate-200 px-3 py-2 text-sm md:col-span-2"
                    :placeholder="t('Search path, IP, or request id')"
                >
                <input
                    v-model="form.user_id"
                    type="number"
                    min="1"
                    class="rounded-xl border border-slate-200 px-3 py-2 text-sm"
                    :placeholder="t('User ID')"
                >
                <select v-model="form.method" class="rounded-xl border border-slate-200 px-3 py-2 text-sm">
                    <option value="">{{ t('All methods') }}</option>
                    <option value="GET">GET</option>
                    <option value="POST">POST</option>
                    <option value="PUT">PUT</option>
                    <option value="PATCH">PATCH</option>
                    <option value="DELETE">DELETE</option>
                </select>
                <input
                    v-model="form.status_code"
                    type="number"
                    min="100"
                    max="599"
                    class="rounded-xl border border-slate-200 px-3 py-2 text-sm"
                    :placeholder="t('Status')"
                >
                <button type="submit" class="rounded-xl bg-[#2f6db8] px-4 py-2 text-sm font-medium text-white hover:bg-[#255991]">
                    {{ t('Filter') }}
                </button>
            </form>

            <div class="overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-sm">
                <div class="overflow-x-auto">
                    <table class="admin-data-table min-w-full divide-y divide-slate-200 text-sm">
                        <thead class="bg-slate-50 text-start text-xs font-semibold text-slate-500">
                            <tr>
                                <th class="px-4 py-3">{{ t('When') }}</th>
                                <th class="px-4 py-3">{{ t('User') }}</th>
                                <th class="px-4 py-3">{{ t('Request') }}</th>
                                <th class="px-4 py-3">{{ t('Status') }}</th>
                                <th class="px-4 py-3">{{ t('Duration') }}</th>
                                <th class="px-4 py-3"></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="log in logs.data" :key="log.id" class="align-top hover:bg-slate-50/80">
                                <td class="px-4 py-3 text-slate-600">
                                    <div>{{ formatTime(log.occurred_at) }}</div>
                                    <div class="mt-1 text-xs text-slate-400">{{ log.ip_address || '—' }}</div>
                                </td>
                                <td class="px-4 py-3">
                                    <div class="font-medium text-slate-900">{{ log.user?.name || t('Guest') }}</div>
                                    <div class="text-xs text-slate-500">{{ log.user?.email || (log.user_id ? `#${log.user_id}` : '—') }}</div>
                                </td>
                                <td class="px-4 py-3">
                                    <div class="font-medium text-slate-900">
                                        <span class="me-2 rounded bg-slate-100 px-1.5 py-0.5 text-xs font-semibold">{{ log.method }}</span>
                                        {{ log.path }}
                                    </div>
                                    <div class="mt-1 text-xs text-slate-500">{{ log.route_name || '—' }}</div>
                                </td>
                                <td class="px-4 py-3">
                                    <span class="rounded-lg px-2 py-1 text-xs font-semibold" :class="statusClass(log.status_code)">
                                        {{ log.status_code ?? '—' }}
                                    </span>
                                </td>
                                <td class="px-4 py-3 text-slate-600">
                                    {{ log.duration_ms != null ? `${log.duration_ms} ms` : '—' }}
                                </td>
                                <td class="px-4 py-3 text-end">
                                    <Link
                                        :href="route('admin.api-traffic.show', log.id)"
                                        class="text-sm font-medium text-[#2f6db8] hover:text-[#255991]"
                                    >
                                        {{ t('Details') }}
                                    </Link>
                                </td>
                            </tr>
                            <tr v-if="!logs.data?.length">
                                <td colspan="6" class="px-4 py-6">
                                    <AdminEmptyState
                                        title="No customer app request logs found for the current filters."
                                        description="Make an API call from the app, then refresh this page."
                                    />
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <div
                    v-if="logs.last_page > 1"
                    class="flex flex-col gap-3 border-t border-slate-200 px-4 py-3 sm:flex-row sm:items-center sm:justify-between"
                >
                    <p class="text-sm text-slate-500">
                        {{ t('Showing') }} {{ logs.from ?? 0 }} {{ t('to') }} {{ logs.to ?? 0 }} {{ t('of') }} {{ logs.total }} {{ t('logs.') }}
                    </p>
                    <nav class="flex flex-wrap gap-2">
                        <component
                            :is="link.url ? Link : 'span'"
                            v-for="link in logs.links"
                            :key="`${link.label}-${link.url}`"
                            :href="link.url"
                            class="rounded-xl px-3 py-2 text-sm font-medium transition"
                            :class="link.active ? 'bg-[#2f6db8] text-white' : 'border border-slate-200 text-slate-600 hover:bg-slate-50'"
                            v-html="paginationLabel(link.label)"
                        />
                    </nav>
                </div>
            </div>
        </section>
    </AdminLayout>
</template>
