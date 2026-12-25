<script setup>
import AdminLayout from '../../layouts/AdminLayout.vue';
import AdminButton from '../../components/AdminButton.vue';
import AdminInput from '../../components/AdminInput.vue';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { useAdminLocale } from '../../composables/useAdminLocale';

const props = defineProps({
    filters: { type: Object, required: true },
    listing: {
        type: Object,
        default: () => ({
            supported: false,
            store: 'database',
            total: 0,
            entries: [],
            message: null,
        }),
    },
    cacheInfo: { type: Object, default: () => ({}) },
});

const { t, locale, translateText } = useAdminLocale();
const page = usePage();
const flashSuccess = computed(() => page.props.flash?.success || '');
const flashError = computed(() => page.props.flash?.error || '');

const q = ref(props.filters.q || '');
const busyKey = ref('');

const applyFilter = () => {
    router.get(
        route('admin.flight-calendar.search-cache'),
        { q: q.value || undefined },
        { preserveState: true, replace: true },
    );
};

const refreshForm = useForm({ cache_key: '' });
const forgetForm = useForm({ cache_key: '' });

const refreshEntry = (cacheKey) => {
    busyKey.value = cacheKey;
    refreshForm.cache_key = cacheKey;
    refreshForm.post(route('admin.flight-calendar.search-cache.refresh'), {
        preserveScroll: true,
        onFinish: () => {
            busyKey.value = '';
        },
    });
};

const forgetEntry = (cacheKey) => {
    if (!window.confirm(t('Delete this search-cache entry?'))) {
        return;
    }
    busyKey.value = cacheKey;
    forgetForm.cache_key = cacheKey;
    forgetForm.post(route('admin.flight-calendar.search-cache.forget'), {
        preserveScroll: true,
        onFinish: () => {
            busyKey.value = '';
        },
    });
};

const statusClass = (status) => {
    if (status === 'fresh') return 'bg-emerald-50 text-emerald-700';
    if (status === 'stale') return 'bg-amber-50 text-amber-800';
    if (status === 'expired') return 'bg-rose-50 text-rose-700';
    return 'bg-slate-100 text-slate-600';
};

const formatWhen = (iso) => {
    if (!iso) return '—';
    try {
        return new Intl.DateTimeFormat(locale.value === 'ar' ? 'ar' : 'en', {
            dateStyle: 'medium',
            timeStyle: 'short',
        }).format(new Date(iso));
    } catch {
        return iso;
    }
};

const formatAge = (label) => {
    if (!label || label === '—') return '—';
    const seconds = String(label).match(/^(\d+)s$/);
    if (seconds) return t(':count s', { count: seconds[1] });
    const minutes = String(label).match(/^(\d+)m$/);
    if (minutes) return t(':count m', { count: minutes[1] });
    const hoursOnly = String(label).match(/^(\d+)h$/);
    if (hoursOnly) return t(':count h', { count: hoursOnly[1] });
    const hoursMinutes = String(label).match(/^(\d+)h (\d+)m$/);
    if (hoursMinutes) return t(':hours h :mins m', { hours: hoursMinutes[1], mins: hoursMinutes[2] });
    return label;
};

const ttlLabel = (label) => {
    if (!label) return '—';
    const days = String(label).match(/^(\d+) days?$/);
    if (days) return t(days[1] === '1' ? ':count day' : ':count days', { count: days[1] });
    const hours = String(label).match(/^(\d+) hours?$/);
    if (hours) return t(hours[1] === '1' ? ':count hour' : ':count hours', { count: hours[1] });
    return translateText(label);
};
</script>

<template>
    <AdminLayout
        title="Flight Search Cache"
        description="Browse search-cache entries, timestamps, and force refresh from the agency."
    >
        <Head :title="t('Flight Search Cache')" />

        <section class="mx-auto max-w-6xl space-y-4">
            <div
                v-if="flashSuccess"
                class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-2.5 text-sm text-emerald-800"
            >
                {{ translateText(flashSuccess) }}
            </div>
            <div
                v-if="flashError"
                class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-2.5 text-sm text-rose-800"
            >
                {{ translateText(flashError) }}
            </div>

            <div class="admin-panel flex flex-wrap items-center justify-between gap-3 p-4 sm:p-5">
                <div>
                    <p class="text-sm font-semibold text-slate-900">{{ t('Flight Search Cache') }}</p>
                    <p class="mt-0.5 text-xs text-slate-500">
                        {{ t('Store') }}: {{ t(listing.store) }}
                        · {{ listing.total }} {{ t('entries') }}
                        · TTL {{ ttlLabel(cacheInfo.search_ttl_label) }}
                        · {{ t('Fresh') }} {{ ttlLabel(cacheInfo.fresh_label) }}
                    </p>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <Link
                        :href="route('admin.flight-calendar.index')"
                        class="text-sm font-medium text-[#2f6db8] hover:underline"
                    >
                        {{ locale === 'ar' ? '→' : '←' }} {{ t('Flight Calendar') }}
                    </Link>
                    <AdminButton
                        type="button"
                        variant="secondary"
                        @click="router.reload({ only: ['listing', 'cacheInfo'] })"
                    >
                        {{ t('Reload list') }}
                    </AdminButton>
                </div>
            </div>

            <div class="admin-panel p-4 sm:p-5">
                <form class="flex flex-wrap items-end gap-3" @submit.prevent="applyFilter">
                    <div class="min-w-[220px] flex-1">
                        <AdminInput
                            v-model="q"
                            :label="t('Filter')"
                            :placeholder="t('e.g. MJI|TUN or 2026-12-17')"
                        />
                    </div>
                    <AdminButton type="submit" variant="primary">
                        {{ t('Show') }}
                    </AdminButton>
                </form>
                <p
                    v-if="listing.message"
                    class="mt-3 text-sm text-amber-800"
                >
                    {{ translateText(listing.message) }}
                </p>
            </div>

            <div class="admin-panel overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="min-w-full text-start text-sm">
                        <thead class="border-b border-slate-200 bg-slate-50/80 text-xs text-slate-500">
                            <tr>
                                <th class="px-4 py-3 font-medium">{{ t('Route / dates') }}</th>
                                <th class="px-4 py-3 font-medium">{{ t('Status') }}</th>
                                <th class="px-4 py-3 font-medium">{{ t('Offers') }}</th>
                                <th class="px-4 py-3 font-medium">{{ t('Cached at') }}</th>
                                <th class="px-4 py-3 font-medium">{{ t('Expires at') }}</th>
                                <th class="px-4 py-3 font-medium">{{ t('Age') }}</th>
                                <th class="px-4 py-3 font-medium text-end">{{ t('Actions') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-if="!listing.entries?.length">
                                <td colspan="7" class="px-4 py-8 text-center text-slate-500">
                                    {{ t('No search-cache entries found.') }}
                                </td>
                            </tr>
                            <tr
                                v-for="row in listing.entries"
                                :key="row.cache_key"
                                class="border-b border-slate-100 align-top last:border-0"
                            >
                                <td class="px-4 py-3">
                                    <p class="font-medium text-slate-900">
                                        {{ row.origin }} {{ locale === 'ar' ? '←' : '→' }} {{ row.destination }}
                                    </p>
                                    <p class="mt-0.5 text-xs text-slate-500">
                                        {{ row.date }}
                                        <template v-if="row.return_date">→ {{ row.return_date }}</template>
                                        · {{ t(row.cabin_class) }}
                                        · {{ row.adults }}A
                                    </p>
                                    <p class="mt-1 font-mono text-[11px] text-slate-400">
                                        {{ row.cache_key }}
                                    </p>
                                </td>
                                <td class="px-4 py-3">
                                    <span
                                        class="inline-flex rounded-full px-2 py-0.5 text-xs font-medium"
                                        :class="statusClass(row.status)"
                                    >
                                        {{ t(row.status) }}
                                    </span>
                                </td>
                                <td class="px-4 py-3 tabular-nums text-slate-700">
                                    {{ row.offers_count }}
                                </td>
                                <td class="px-4 py-3 text-xs text-slate-600">
                                    {{ formatWhen(row.cached_at) }}
                                </td>
                                <td class="px-4 py-3 text-xs text-slate-600">
                                    {{ formatWhen(row.expires_at) }}
                                </td>
                                <td class="px-4 py-3 tabular-nums text-slate-600">
                                    {{ formatAge(row.age_label) }}
                                </td>
                                <td class="px-4 py-3">
                                    <div class="flex flex-wrap justify-end gap-2">
                                        <AdminButton
                                            type="button"
                                            variant="primary"
                                            size="sm"
                                            :disabled="busyKey === row.cache_key"
                                            :processing="busyKey === row.cache_key && refreshForm.processing"
                                            @click="refreshEntry(row.cache_key)"
                                        >
                                            {{ t('Refresh') }}
                                        </AdminButton>
                                        <AdminButton
                                            type="button"
                                            variant="secondary"
                                            size="sm"
                                            :disabled="busyKey === row.cache_key"
                                            :processing="busyKey === row.cache_key && forgetForm.processing"
                                            @click="forgetEntry(row.cache_key)"
                                        >
                                            {{ t('Delete') }}
                                        </AdminButton>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <p class="border-t border-slate-100 px-4 py-3 text-xs text-slate-500">
                    {{ t('Refresh calls the agency now (may take up to ~1 minute). Delete removes the entry only.') }}
                </p>
            </div>
        </section>
    </AdminLayout>
</template>
