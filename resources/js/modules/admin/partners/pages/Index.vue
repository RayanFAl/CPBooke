<script setup>
import AdminLayout from '../../layouts/AdminLayout.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { reactive } from 'vue';
import { useAdminLocale } from '../../composables/useAdminLocale';

const props = defineProps({
    partners: { type: Object, required: true },
    filters: { type: Object, required: true },
    can_manage: { type: Boolean, default: false },
});

const { t } = useAdminLocale();

const filterForm = reactive({
    search: props.filters.search ?? '',
    status: props.filters.status ?? '',
});

const applyFilters = () => {
    router.get(route('admin.partners.index'), {
        ...(filterForm.search.trim() ? { search: filterForm.search.trim() } : {}),
        ...(filterForm.status ? { status: filterForm.status } : {}),
    }, { preserveState: true, preserveScroll: true, replace: true });
};

const openPartner = (partner) => {
    router.visit(route('admin.partners.show', partner.id));
};

const statusLabel = (status) => {
    const labels = {
        active: 'Active',
        inactive: 'Inactive',
    };

    return t(labels[status] || status);
};
</script>

<template>
    <AdminLayout
        title="Partners"
        description="Add partners, then open one to manage keys and order notifications."
    >
        <Head :title="t('Partners')" />

        <section class="space-y-6">
            <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <form class="flex flex-1 flex-col gap-3 rounded-3xl border border-slate-200 bg-white p-5 shadow-sm md:flex-row" @submit.prevent="applyFilters">
                    <input
                        v-model="filterForm.search"
                        type="search"
                        class="w-full rounded-xl border border-slate-300 px-3 py-2.5 text-sm"
                        :placeholder="t('Search name, slug, or email')"
                    >
                    <select v-model="filterForm.status" class="rounded-xl border border-slate-300 px-3 py-2.5 text-sm">
                        <option value="">{{ t('All statuses') }}</option>
                        <option value="active">{{ t('Active') }}</option>
                        <option value="inactive">{{ t('Inactive') }}</option>
                    </select>
                    <button type="submit" class="rounded-xl bg-[#2f6db8] px-4 py-2.5 text-sm font-medium text-white hover:bg-[#255991]">
                        {{ t('Search') }}
                    </button>
                </form>
                <Link
                    v-if="can_manage"
                    :href="route('admin.partners.create')"
                    class="inline-flex shrink-0 items-center justify-center rounded-xl bg-[#2f6db8] px-4 py-2.5 text-sm font-medium text-white hover:bg-[#255991]"
                >
                    {{ t('Add partner') }}
                </Link>
            </div>

            <div class="space-y-3 md:hidden">
                <button
                    v-for="partner in partners.data"
                    :key="`card-${partner.id}`"
                    type="button"
                    class="w-full rounded-2xl border border-slate-200 bg-white p-4 text-start shadow-sm"
                    @click="openPartner(partner)"
                >
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <p class="font-medium text-slate-950">{{ partner.name }}</p>
                            <p class="mt-1 text-xs text-slate-500" dir="ltr">{{ partner.slug }}</p>
                        </div>
                        <span class="text-sm text-slate-600">{{ statusLabel(partner.status) }}</span>
                    </div>
                    <p class="mt-2 text-xs text-slate-500">
                        {{ t('API keys') }}: {{ partner.api_keys_count }} · {{ t('Webhooks') }}: {{ partner.webhooks_count }}
                    </p>
                </button>
                <p v-if="!partners.data.length" class="rounded-2xl border border-slate-200 bg-white px-4 py-8 text-center text-sm text-slate-500">
                    {{ t('No partners yet.') }}
                </p>
            </div>

            <div class="hidden overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-sm md:block">
                <div class="overflow-x-auto">
                    <table class="admin-data-table min-w-full divide-y divide-slate-200 text-sm">
                    <thead class="bg-slate-50 text-xs font-semibold text-slate-500">
                        <tr>
                            <th class="px-4 py-3">{{ t('Partner') }}</th>
                            <th class="px-4 py-3">{{ t('Status') }}</th>
                            <th class="px-4 py-3">{{ t('API keys') }}</th>
                            <th class="px-4 py-3">{{ t('Webhooks') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <tr
                            v-for="partner in partners.data"
                            :key="partner.id"
                            class="cursor-pointer hover:bg-[#2f6db8]/5"
                            role="link"
                            tabindex="0"
                            @click="openPartner(partner)"
                            @keydown.enter.prevent="openPartner(partner)"
                        >
                            <td class="px-4 py-3">
                                <p class="font-medium text-slate-950">{{ partner.name }}</p>
                                <p class="text-xs text-slate-500" dir="ltr">{{ partner.slug }}</p>
                            </td>
                            <td class="px-4 py-3">{{ statusLabel(partner.status) }}</td>
                            <td class="px-4 py-3">{{ partner.api_keys_count }}</td>
                            <td class="px-4 py-3">{{ partner.webhooks_count }}</td>
                        </tr>
                        <tr v-if="!partners.data.length">
                            <td colspan="4" class="px-4 py-8 text-center text-slate-500">{{ t('No partners yet.') }}</td>
                        </tr>
                    </tbody>
                </table>
                </div>
            </div>
        </section>
    </AdminLayout>
</template>
