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
        title="API Traffic Detail"
        description="Full request and response details for this customer app call."
    >
        <Head :title="`${t('API Traffic')} #${log.id}`" />

        <section class="space-y-6">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <Link
                    :href="route('admin.api-traffic.index')"
                    class="text-sm font-medium text-[#2f6db8] hover:text-[#255991]"
                >
                    {{ backArrow }} {{ t('Back to API Traffic') }}
                </Link>
            </div>

            <div class="grid gap-4 rounded-3xl border border-slate-200 bg-white p-5 shadow-sm md:grid-cols-2 lg:grid-cols-4">
                <div>
                    <div class="text-xs font-semibold text-slate-500">{{ t('When') }}</div>
                    <div class="mt-1 font-medium text-slate-900">{{ formatTime(log.occurred_at) }}</div>
                </div>
                <div>
                    <div class="text-xs font-semibold text-slate-500">{{ t('User') }}</div>
                    <div class="mt-1 font-medium text-slate-900">{{ log.user?.name || t('Guest') }}</div>
                    <div class="text-xs text-slate-500">{{ log.user?.email || '—' }}</div>
                </div>
                <div>
                    <div class="text-xs font-semibold text-slate-500">{{ t('Request') }}</div>
                    <div class="mt-1 font-medium text-slate-900">{{ log.method }} {{ log.path }}</div>
                    <div class="text-xs text-slate-500">{{ log.route_name || '—' }}</div>
                </div>
                <div>
                    <div class="text-xs font-semibold text-slate-500">{{ t('Status') }} / {{ t('Duration') }}</div>
                    <div class="mt-1 font-medium text-slate-900">
                        {{ log.status_code ?? '—' }} · {{ log.duration_ms != null ? `${log.duration_ms} ms` : '—' }}
                    </div>
                    <div class="text-xs text-slate-500">{{ log.ip_address || '—' }}</div>
                </div>
            </div>

            <div class="grid gap-4 lg:grid-cols-2">
                <div class="rounded-3xl border border-slate-200 bg-white p-5 shadow-sm">
                    <h2 class="text-sm font-semibold text-slate-900">{{ t('Request headers') }}</h2>
                    <pre class="mt-3 max-h-[28rem] overflow-auto rounded-2xl bg-slate-950 p-4 text-xs text-slate-100">{{ pretty(log.request_headers) }}</pre>
                </div>
                <div class="rounded-3xl border border-slate-200 bg-white p-5 shadow-sm">
                    <h2 class="text-sm font-semibold text-slate-900">{{ t('Query') }}</h2>
                    <pre class="mt-3 max-h-[28rem] overflow-auto rounded-2xl bg-slate-950 p-4 text-xs text-slate-100">{{ pretty(log.request_query) }}</pre>
                </div>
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
            </div>

            <div class="rounded-3xl border border-slate-200 bg-white p-5 shadow-sm">
                <h2 class="text-sm font-semibold text-slate-900">{{ t('Meta') }}</h2>
                <pre class="mt-3 overflow-auto rounded-2xl bg-slate-950 p-4 text-xs text-slate-100">{{ pretty({
                    correlation_id: log.correlation_id,
                    user_agent: log.user_agent,
                    user_id: log.user_id,
                    phone: log.user?.phone,
                }) }}</pre>
            </div>
        </section>
    </AdminLayout>
</template>
