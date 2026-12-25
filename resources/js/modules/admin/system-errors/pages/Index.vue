<script setup>
import AdminLayout from '../../layouts/AdminLayout.vue';
import AdminButton from '../../components/AdminButton.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { computed } from 'vue';
import { useAdminLocale } from '../../composables/useAdminLocale';

const props = defineProps({
    log_entries: { type: Array, default: () => [] },
    fill_errors: { type: Array, default: () => [] },
    fill_progress: { type: Object, default: null },
    failed_jobs: { type: Array, default: () => [] },
    meta: { type: Object, default: () => ({}) },
    provider_logs_url: { type: String, default: '' },
    api_traffic_url: { type: String, default: '' },
    flight_calendar_url: { type: String, default: '' },
});

const { t } = useAdminLocale();

const refresh = () => {
    router.get(route('admin.system-errors.index'), {}, {
        preserveScroll: true,
        replace: true,
    });
};

const levelClass = (level) => {
    const value = String(level || '').toUpperCase();
    if (['ERROR', 'CRITICAL', 'ALERT', 'EMERGENCY'].includes(value)) {
        return 'bg-rose-50 text-rose-800 ring-1 ring-rose-200';
    }
    if (value === 'WARNING') {
        return 'bg-amber-50 text-amber-900 ring-1 ring-amber-200';
    }
    return 'bg-slate-50 text-slate-700 ring-1 ring-slate-200';
};

const fillSummary = computed(() => {
    if (!props.fill_progress) return null;
    return {
        status: props.fill_progress.status || '—',
        done: props.fill_progress.done || 0,
        failed: props.fill_progress.failed || 0,
        message: props.fill_progress.message || '',
        route: [props.fill_progress.origin, props.fill_progress.destination].filter(Boolean).join(' → ') || '—',
        month: props.fill_progress.month || '—',
    };
});

const staffLogMessage = (value) => String(value || '')
    .replace(/(^|[\s"'([])\/(?:[^/\s"'()\]]+\/)+[^/\s"'()\]]+/g, '$1[…]');

const formatBytes = (value) => {
    const n = Number(value || 0);
    if (n < 1024) return `${n} B`;
    if (n < 1024 * 1024) return `${(n / 1024).toFixed(1)} KB`;
    return `${(n / (1024 * 1024)).toFixed(1)} MB`;
};
</script>

<template>
    <AdminLayout
        title="System Errors"
        description="See recent server errors, failed jobs, and calendar fill failures without opening the server."
    >
        <Head :title="t('System Errors')" />

        <section class="space-y-6">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h2 class="text-lg font-semibold text-slate-950">{{ t('System Errors') }}</h2>
                    <p class="mt-1 text-sm text-slate-600">
                        {{ t('See production failures here without opening the server.') }}
                    </p>
                </div>
                <AdminButton variant="secondary" size="sm" @click="refresh">
                    {{ t('Refresh') }}
                </AdminButton>
            </div>

            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                <div class="rounded-2xl border border-slate-200 bg-white px-4 py-3">
                    <p class="text-xs font-semibold text-slate-500">{{ t('Log errors') }}</p>
                    <p class="mt-1 text-2xl font-semibold text-slate-950">{{ log_entries.length }}</p>
                </div>
                <div class="rounded-2xl border border-slate-200 bg-white px-4 py-3">
                    <p class="text-xs font-semibold text-slate-500">{{ t('Fill errors') }}</p>
                    <p class="mt-1 text-2xl font-semibold text-slate-950">{{ fill_errors.length }}</p>
                </div>
                <div class="rounded-2xl border border-slate-200 bg-white px-4 py-3">
                    <p class="text-xs font-semibold text-slate-500">{{ t('Failed jobs') }}</p>
                    <p class="mt-1 text-2xl font-semibold text-slate-950">{{ failed_jobs.length }}</p>
                </div>
                <div class="rounded-2xl border border-slate-200 bg-white px-4 py-3">
                    <p class="text-xs font-semibold text-slate-500">{{ t('Log file') }}</p>
                    <p class="mt-1 text-sm font-medium text-slate-900">{{ t('Server error log') }}</p>
                    <p class="mt-0.5 text-xs text-slate-500">
                        {{ meta.log_exists ? formatBytes(meta.log_size_bytes) : t('Missing') }}
                    </p>
                </div>
            </div>

            <div class="flex flex-wrap gap-2 text-sm">
                <Link
                    v-if="provider_logs_url"
                    :href="provider_logs_url"
                    class="rounded-xl border border-slate-200 bg-white px-3 py-2 text-slate-700 hover:bg-slate-50"
                >
                    {{ t('Provider API Logs') }}
                </Link>
                <Link
                    v-if="api_traffic_url"
                    :href="api_traffic_url"
                    class="rounded-xl border border-slate-200 bg-white px-3 py-2 text-slate-700 hover:bg-slate-50"
                >
                    {{ t('API Traffic') }}
                </Link>
                <Link
                    v-if="flight_calendar_url"
                    :href="flight_calendar_url"
                    class="rounded-xl border border-slate-200 bg-white px-3 py-2 text-slate-700 hover:bg-slate-50"
                >
                    {{ t('Flight Calendar') }}
                </Link>
            </div>

            <div class="admin-panel overflow-hidden">
                <div class="border-b border-slate-100 px-4 py-3 sm:px-5">
                    <h3 class="text-sm font-semibold text-slate-950">{{ t('Flight calendar fill errors') }}</h3>
                    <p v-if="fillSummary" class="mt-1 text-xs text-slate-500">
                        {{ fillSummary.route }} · {{ fillSummary.month }} · {{ t(fillSummary.status) }}
                        · {{ fillSummary.done }} {{ t('ok with price') }}
                        · {{ fillSummary.failed }} {{ t('no fare') }}
                    </p>
                </div>
                <div v-if="fill_errors.length" class="max-h-72 overflow-y-auto divide-y divide-slate-100">
                    <div
                        v-for="(err, idx) in fill_errors"
                        :key="`${err.date}-${err.code}-${idx}`"
                        class="px-4 py-3 sm:px-5"
                    >
                        <div class="flex flex-wrap items-center gap-2 text-xs">
                            <span class="font-medium tabular-nums text-slate-900">{{ err.date || '—' }}</span>
                            <span class="rounded-md bg-rose-50 px-2 py-0.5 font-mono text-rose-800 ring-1 ring-rose-200">
                                {{ err.code || 'unknown' }}
                            </span>
                            <span v-if="err.at" class="text-slate-400">{{ err.at }}</span>
                        </div>
                        <p class="mt-1 break-all text-sm text-slate-700">{{ err.error || t('No details') }}</p>
                    </div>
                </div>
                <p v-else class="px-4 py-8 text-center text-sm text-slate-500 sm:px-5">
                    {{ t('No recent calendar fill errors.') }}
                </p>
            </div>

            <div class="admin-panel overflow-hidden">
                <div class="border-b border-slate-100 px-4 py-3 sm:px-5">
                    <h3 class="text-sm font-semibold text-slate-950">{{ t('Laravel log (errors & warnings)') }}</h3>
                    <p class="mt-1 text-xs text-slate-500">
                        {{ t('Newest first. Secrets are redacted.') }}
                    </p>
                </div>
                <div v-if="log_entries.length" class="max-h-[32rem] overflow-y-auto divide-y divide-slate-100">
                    <div
                        v-for="(entry, idx) in log_entries"
                        :key="`${entry.timestamp}-${entry.level}-${idx}`"
                        class="px-4 py-3 sm:px-5"
                    >
                        <div class="flex flex-wrap items-center gap-2 text-xs">
                            <span class="tabular-nums text-slate-500">{{ entry.timestamp || '—' }}</span>
                            <span
                                class="rounded-md px-2 py-0.5 text-[11px] font-semibold"
                                :class="levelClass(entry.level)"
                            >
                                {{ t(entry.level) }}
                            </span>
                            <span v-if="entry.env" class="text-slate-400">{{ t(entry.env) }}</span>
                        </div>
                        <pre class="mt-2 whitespace-pre-wrap break-all font-mono text-[12px] leading-5 text-slate-800">{{ staffLogMessage(entry.message) }}</pre>
                    </div>
                </div>
                <p v-else class="px-4 py-8 text-center text-sm text-slate-500 sm:px-5">
                    {{ meta.log_exists ? t('No ERROR/WARNING lines in the scanned log tail.') : t('Log file not found on this server.') }}
                </p>
            </div>

            <div class="admin-panel overflow-hidden">
                <div class="border-b border-slate-100 px-4 py-3 sm:px-5">
                    <h3 class="text-sm font-semibold text-slate-950">{{ t('Failed queue jobs') }}</h3>
                </div>
                <div v-if="failed_jobs.length" class="max-h-72 overflow-y-auto divide-y divide-slate-100">
                    <div
                        v-for="job in failed_jobs"
                        :key="job.id"
                        class="px-4 py-3 sm:px-5"
                    >
                        <div class="flex flex-wrap items-center gap-2 text-xs text-slate-500">
                            <span class="font-medium text-slate-900">#{{ job.id }}</span>
                            <span>{{ job.queue }}</span>
                            <span v-if="job.failed_at">{{ job.failed_at }}</span>
                        </div>
                        <p class="mt-1 break-all font-mono text-[12px] text-rose-800">{{ staffLogMessage(job.exception) }}</p>
                    </div>
                </div>
                <p v-else class="px-4 py-8 text-center text-sm text-slate-500 sm:px-5">
                    {{ t('No failed jobs.') }}
                </p>
            </div>
        </section>
    </AdminLayout>
</template>
