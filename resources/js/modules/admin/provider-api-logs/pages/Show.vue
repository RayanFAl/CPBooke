<script setup>
import AdminLayout from '../../layouts/AdminLayout.vue';
import { Head, Link } from '@inertiajs/vue3';
import { useAdminLocale } from '../../composables/useAdminLocale';

const props = defineProps({
    log: { type: Object, required: true },
});

const { t, locale, backArrow } = useAdminLocale();

const formatTime = (value) => {
    if (!value) return '—';
    const date = new Date(value);
    if (Number.isNaN(date.getTime())) return value;

    return new Intl.DateTimeFormat(locale.value === 'ar' ? 'ar-LY' : 'en-GB', {
        dateStyle: 'medium',
        timeStyle: 'short',
    }).format(date);
};

const pretty = (value) => {
    if (value == null) return '—';
    try {
        return JSON.stringify(value, null, 2);
    } catch {
        return String(value);
    }
};
</script>

<template>
    <AdminLayout
        title="Provider API Log Detail"
        description="Sanitized request and response details for this provider call."
    >
        <Head :title="`${t('Provider API Logs')} #${log.id}`" />

        <section class="space-y-6">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <Link
                    :href="route('admin.provider-api-logs.index')"
                    class="text-sm font-medium text-[#2f6db8] hover:text-[#255991]"
                >
                    {{ backArrow }} {{ t('Back to Provider API Logs') }}
                </Link>
                <span class="rounded-lg bg-slate-100 px-2 py-1 text-xs font-medium text-slate-600">
                    {{ t('Bodies are sanitized before display.') }}
                </span>
            </div>

            <div class="grid gap-4 rounded-3xl border border-slate-200 bg-white p-5 shadow-sm md:grid-cols-2 lg:grid-cols-4">
                <div>
                    <div class="text-xs font-semibold text-slate-500">{{ t('When') }}</div>
                    <div class="mt-1 font-medium text-slate-900">{{ formatTime(log.occurred_at) }}</div>
                </div>
                <div>
                    <div class="text-xs font-semibold text-slate-500">{{ t('Provider') }}</div>
                    <div class="mt-1 font-medium text-slate-900">{{ log.provider?.name || '—' }}</div>
                    <div class="text-xs text-slate-500">{{ log.provider?.key || '—' }}</div>
                </div>
                <div>
                    <div class="text-xs font-semibold text-slate-500">{{ t('Operation') }}</div>
                    <div class="mt-1 font-medium text-slate-900">{{ log.http_method }} {{ log.endpoint_path }}</div>
                    <div class="text-xs text-slate-500">{{ log.endpoint_key }} · {{ log.service }}</div>
                </div>
                <div>
                    <div class="text-xs font-semibold text-slate-500">{{ t('Status') }} / {{ t('Duration') }}</div>
                    <div class="mt-1 font-medium text-slate-900">
                        {{ log.status_code ?? '—' }} · {{ log.response_time_ms != null ? `${log.response_time_ms} ms` : '—' }}
                    </div>
                    <div class="text-xs text-slate-500">{{ log.success ? t('Success') : t('Failed') }}</div>
                </div>
            </div>

            <div class="grid gap-4 lg:grid-cols-2">
                <div class="rounded-3xl border border-slate-200 bg-white p-5 shadow-sm">
                    <div class="flex items-center justify-between gap-2">
                        <h2 class="text-sm font-semibold text-slate-900">{{ t('Request body') }}</h2>
                        <span v-if="log.request_truncated" class="text-xs font-medium text-amber-700">{{ t('Truncated') }}</span>
                    </div>
                    <pre class="mt-3 max-h-[36rem] overflow-auto rounded-2xl bg-slate-950 p-4 text-xs text-slate-100">{{ pretty(log.request_body) }}</pre>
                </div>
                <div class="rounded-3xl border border-slate-200 bg-white p-5 shadow-sm">
                    <div class="flex items-center justify-between gap-2">
                        <h2 class="text-sm font-semibold text-slate-900">{{ t('Response body') }}</h2>
                        <span v-if="log.response_truncated" class="text-xs font-medium text-amber-700">{{ t('Truncated') }}</span>
                    </div>
                    <pre class="mt-3 max-h-[36rem] overflow-auto rounded-2xl bg-slate-950 p-4 text-xs text-slate-100">{{ pretty(log.response_body) }}</pre>
                </div>
                <div class="rounded-3xl border border-slate-200 bg-white p-5 shadow-sm">
                    <div class="flex items-center justify-between gap-2">
                        <h2 class="text-sm font-semibold text-slate-900">{{ t('Context') }}</h2>
                        <span v-if="log.context_truncated" class="text-xs font-medium text-amber-700">{{ t('Truncated') }}</span>
                    </div>
                    <pre class="mt-3 max-h-[28rem] overflow-auto rounded-2xl bg-slate-950 p-4 text-xs text-slate-100">{{ pretty(log.context) }}</pre>
                </div>
                <div class="rounded-3xl border border-slate-200 bg-white p-5 shadow-sm">
                    <h2 class="text-sm font-semibold text-slate-900">{{ t('Error details') }}</h2>
                    <pre class="mt-3 max-h-[28rem] overflow-auto rounded-2xl bg-slate-950 p-4 text-xs text-slate-100">{{ log.error_message || '—' }}</pre>
                </div>
            </div>

            <div class="rounded-3xl border border-slate-200 bg-white p-5 shadow-sm">
                <h2 class="text-sm font-semibold text-slate-900">{{ t('Meta') }}</h2>
                <pre class="mt-3 overflow-auto rounded-2xl bg-slate-950 p-4 text-xs text-slate-100">{{ pretty({
                    correlation_id: log.correlation_id,
                    reference_type: log.reference_type,
                    reference_id: log.reference_id,
                    endpoint_label: log.endpoint_label,
                    bodies_sanitized: log.bodies_sanitized,
                }) }}</pre>
            </div>
        </section>
    </AdminLayout>
</template>
