<script setup>
import AdminLayout from '../../layouts/AdminLayout.vue';
import AdminEmptyState from '../../components/AdminEmptyState.vue';
import AdminButton from '../../components/AdminButton.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { reactive } from 'vue';
import { useAdminLocale } from '../../composables/useAdminLocale';

const props = defineProps({
    settlements: { type: Object, required: true },
    filters: { type: Object, required: true },
    providers: { type: Array, default: () => [] },
    can_manage: { type: Boolean, default: false },
});

const { t, forwardArrow, settlementStatusLabel, formatMoney } = useAdminLocale();

const filterForm = reactive({
    status: props.filters.status ?? '',
    provider_id: props.filters.provider_id ?? '',
});

const applyFilters = () => {
    router.get(route('admin.settlements.index'), {
        ...(filterForm.status ? { status: filterForm.status } : {}),
        ...(filterForm.provider_id ? { provider_id: filterForm.provider_id } : {}),
    }, { preserveState: true, preserveScroll: true, replace: true });
};

const openSettlement = (row) => {
    router.visit(route('admin.settlements.show', row.id));
};
</script>

<template>
    <AdminLayout
        title="Settlements"
        description="Match supplier invoices with Booke costs for each period."
    >
        <Head :title="t('Settlements')" />

        <section class="space-y-6">
            <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <form class="flex flex-1 flex-col gap-3 rounded-3xl border border-slate-200 bg-white p-5 shadow-sm md:flex-row" @submit.prevent="applyFilters">
                    <select v-model="filterForm.provider_id" class="rounded-xl border border-slate-300 px-3 py-2.5 text-sm">
                        <option value="">{{ t('All providers') }}</option>
                        <option v-for="provider in providers" :key="provider.id" :value="provider.id">
                            {{ provider.name }}
                        </option>
                    </select>
                    <select v-model="filterForm.status" class="rounded-xl border border-slate-300 px-3 py-2.5 text-sm">
                        <option value="">{{ t('All statuses') }}</option>
                        <option value="draft">{{ settlementStatusLabel('draft') }}</option>
                        <option value="open">{{ settlementStatusLabel('open') }}</option>
                        <option value="pending_review">{{ settlementStatusLabel('pending_review') }}</option>
                        <option value="approved">{{ settlementStatusLabel('approved') }}</option>
                        <option value="closed">{{ settlementStatusLabel('closed') }}</option>
                        <option value="reopened">{{ settlementStatusLabel('reopened') }}</option>
                    </select>
                    <button type="submit" class="rounded-xl bg-[#2f6db8] px-4 py-2.5 text-sm font-medium text-white hover:bg-[#255991]">
                        {{ t('Filter') }}
                    </button>
                </form>
                <Link
                    v-if="can_manage"
                    :href="route('admin.settlements.create')"
                    class="inline-flex shrink-0 items-center justify-center rounded-xl bg-[#2f6db8] px-4 py-2.5 text-sm font-medium text-white hover:bg-[#255991]"
                >
                    {{ t('Create period') }}
                </Link>
            </div>

            <div class="space-y-3 md:hidden">
                <button
                    v-for="row in settlements.data"
                    :key="`mobile-${row.id}`"
                    type="button"
                    class="w-full rounded-2xl border border-slate-200 bg-white p-4 text-start shadow-sm"
                    @click="openSettlement(row)"
                >
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <p class="font-medium text-slate-950">{{ row.provider_name }}</p>
                            <p class="mt-1 text-sm text-slate-600">{{ row.period_start }} {{ forwardArrow }} {{ row.period_end }}</p>
                        </div>
                        <span class="shrink-0 rounded-full bg-slate-100 px-2.5 py-1 text-xs font-medium text-slate-700">
                            {{ settlementStatusLabel(row.status) }}
                        </span>
                    </div>
                    <p class="mt-3 text-sm text-slate-700">{{ t('Difference') }}: {{ formatMoney(row.difference, row.currency) }}</p>
                    <p class="mt-1 text-sm text-slate-500">{{ t('Need review') }}: {{ row.review_count }}</p>
                </button>
                <div v-if="settlements.data.length === 0" class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
                    <AdminEmptyState
                        title="No settlements yet."
                        description="Create a settlement when you are ready to reconcile provider invoices."
                    >
                        <template v-if="can_manage" #action>
                            <Link :href="route('admin.settlements.create')">
                                <AdminButton size="sm">{{ t('Create period') }}</AdminButton>
                            </Link>
                        </template>
                    </AdminEmptyState>
                </div>
            </div>

            <div class="hidden overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-sm md:block">
                <div class="overflow-x-auto">
                    <table class="admin-data-table min-w-full divide-y divide-slate-200 text-sm">
                        <thead class="bg-slate-50 text-xs font-semibold text-slate-500">
                            <tr>
                                <th class="px-4 py-3">{{ t('Provider') }}</th>
                                <th class="px-4 py-3">{{ t('Period') }}</th>
                                <th class="px-4 py-3">{{ t('Difference') }}</th>
                                <th class="px-4 py-3">{{ t('Need review') }}</th>
                                <th class="px-4 py-3">{{ t('Status') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr
                                v-for="row in settlements.data"
                                :key="row.id"
                                class="cursor-pointer hover:bg-[#2f6db8]/5"
                                role="link"
                                tabindex="0"
                                @click="openSettlement(row)"
                                @keydown.enter.prevent="openSettlement(row)"
                                @keydown.space.prevent="openSettlement(row)"
                            >
                                <td class="px-4 py-3">
                                    <p class="font-medium text-slate-950">{{ row.provider_name }}</p>
                                    <p class="text-xs text-slate-500">{{ row.currency }}</p>
                                </td>
                                <td class="px-4 py-3 text-slate-700">{{ row.period_start }} {{ forwardArrow }} {{ row.period_end }}</td>
                                <td class="px-4 py-3" :class="Number(row.difference) !== 0 ? 'font-medium text-amber-700' : 'text-slate-700'">
                                    {{ formatMoney(row.difference, row.currency) }}
                                </td>
                                <td class="px-4 py-3">{{ row.review_count }}</td>
                                <td class="px-4 py-3">
                                    <span class="rounded-full bg-slate-100 px-2.5 py-1 text-xs font-medium text-slate-700">
                                        {{ settlementStatusLabel(row.status) }}
                                    </span>
                                </td>
                            </tr>
                            <tr v-if="settlements.data.length === 0">
                                <td colspan="5" class="px-4 py-6">
                                    <AdminEmptyState
                                        title="No settlements yet."
                                        description="Create a settlement when you are ready to reconcile provider invoices."
                                    >
                                        <template v-if="can_manage" #action>
                                            <Link :href="route('admin.settlements.create')">
                                                <AdminButton size="sm">{{ t('Create period') }}</AdminButton>
                                            </Link>
                                        </template>
                                    </AdminEmptyState>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </section>
    </AdminLayout>
</template>
