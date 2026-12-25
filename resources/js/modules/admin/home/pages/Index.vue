<script setup>
import AdminLayout from '../../layouts/AdminLayout.vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import { useAdminLocale } from '../../composables/useAdminLocale';
import { useAdminConfirm } from '../../composables/useAdminConfirm';

const props = defineProps({
    tab: { type: String, default: 'banners' },
    banners: { type: Array, default: () => [] },
    offers: { type: Array, default: () => [] },
});

const { t, isArabic, translateText } = useAdminLocale();
const { confirm } = useAdminConfirm();
const page = usePage();
const flashSuccess = computed(() => page.props.flash?.success ?? null);

const switchTab = (tab) => {
    router.get(route('admin.home.index'), { tab }, { preserveState: true, replace: true });
};

const destroyBanner = async (banner) => {
    if (!await confirm({
        title: 'Confirm action',
        message: t('Delete this banner?'),
        confirmLabel: 'Delete',
        variant: 'danger',
    })) {
        return;
    }

    router.delete(route('admin.home.banners.destroy', banner.id));
};

const destroyOffer = async (offer) => {
    if (!await confirm({
        title: 'Confirm action',
        message: t('Delete this offer?'),
        confirmLabel: 'Delete',
        variant: 'danger',
    })) {
        return;
    }

    router.delete(route('admin.home.offers.destroy', offer.id));
};

const actionLabel = (item) => t(`home.action.${item.action_type}`);

const displayTitle = (item) => (
    isArabic.value
        ? (item.title_ar || item.title_en)
        : (item.title_en || item.title_ar)
);

const displayBadge = (offer) => (
    isArabic.value
        ? (offer.badge_ar || offer.badge_en || offer.public_id)
        : (offer.badge_en || offer.public_id)
);
</script>

<template>
    <AdminLayout
        title="Products"
        description="Manage mobile home hero banners and special offer cards."
    >
        <Head :title="t('Products')" />

        <section class="space-y-6">
            <div
                v-if="flashSuccess"
                class="rounded-2xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800"
            >
                {{ translateText(flashSuccess) }}
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <button
                    type="button"
                    class="rounded-full px-4 py-2 text-sm font-medium"
                    :class="tab === 'banners' ? 'bg-[#2f6db8] text-white' : 'bg-slate-100 text-slate-700'"
                    @click="switchTab('banners')"
                >
                    {{ t('Banners') }} ({{ banners.length }})
                </button>
                <button
                    type="button"
                    class="rounded-full px-4 py-2 text-sm font-medium"
                    :class="tab === 'offers' ? 'bg-[#2f6db8] text-white' : 'bg-slate-100 text-slate-700'"
                    @click="switchTab('offers')"
                >
                    {{ t('Offers') }} ({{ offers.length }})
                </button>

                <div class="ms-auto">
                    <Link
                        v-if="tab === 'banners'"
                        :href="route('admin.home.banners.create')"
                        class="inline-flex rounded-xl bg-[#2f6db8] px-4 py-2.5 text-sm font-medium text-white transition hover:bg-[#255991]"
                    >
                        {{ t('Add banner') }}
                    </Link>
                    <Link
                        v-else
                        :href="route('admin.home.offers.create')"
                        class="inline-flex rounded-xl bg-[#2f6db8] px-4 py-2.5 text-sm font-medium text-white transition hover:bg-[#255991]"
                    >
                        {{ t('Add offer') }}
                    </Link>
                </div>
            </div>

            <div v-if="tab === 'banners'" class="space-y-3">
                <div class="space-y-3 md:hidden">
                    <article
                        v-for="banner in banners"
                        :key="`m-banner-${banner.id}`"
                        class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm"
                    >
                        <div class="flex gap-3">
                            <img
                                v-if="banner.image_url"
                                :src="banner.image_url"
                                alt=""
                                class="h-14 w-20 shrink-0 rounded-lg object-cover"
                            >
                            <div class="min-w-0 flex-1">
                                <p class="font-medium text-slate-950">{{ displayTitle(banner) }}</p>
                                <p class="mt-1 text-xs text-slate-500"><span>{{ actionLabel(banner) }}</span><bdi v-if="banner.action_value" dir="ltr" class="ms-1 whitespace-nowrap">{{ banner.action_value }}</bdi></p>
                                <p class="mt-2 text-xs" :class="banner.is_active ? 'text-emerald-700' : 'text-slate-400'">
                                    {{ banner.is_active ? t('Active') : t('Inactive') }}
                                    · {{ t('Sort order') }} {{ banner.sort_order }}
                                </p>
                            </div>
                        </div>
                        <div class="mt-3 flex gap-4 text-sm">
                            <Link :href="route('admin.home.banners.edit', banner.id)" class="font-medium text-[#2f6db8] hover:underline">
                                {{ t('Edit') }}
                            </Link>
                            <button type="button" class="font-medium text-rose-600 hover:underline" @click="destroyBanner(banner)">
                                {{ t('Delete') }}
                            </button>
                        </div>
                    </article>
                    <p v-if="banners.length === 0" class="rounded-2xl border border-dashed border-slate-200 bg-white px-4 py-10 text-center text-sm text-slate-500">
                        {{ t('No banners yet.') }}
                    </p>
                </div>

                <div class="hidden overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm md:block">
                    <div class="overflow-x-auto">
                        <table class="admin-data-table min-w-full divide-y divide-slate-200 text-sm">
                            <thead class="bg-slate-50 text-xs font-semibold text-slate-500">
                                <tr class="text-start">
                                    <th class="w-[6.5rem] px-4 py-3 text-start">{{ t('Preview') }}</th>
                                    <th class="w-[24%] px-4 py-3 text-start">{{ t('Title') }}</th>
                                    <th class="w-[30%] px-4 py-3 text-start">{{ t('Action') }}</th>
                                    <th class="w-20 px-4 py-3 text-start">{{ t('Sort order') }}</th>
                                    <th class="w-24 px-4 py-3 text-start">{{ t('Status') }}</th>
                                    <th class="w-36 px-4 py-3 text-start">{{ t('Actions') }}</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <tr v-for="banner in banners" :key="banner.id">
                                    <td class="px-4 py-3">
                                        <img
                                            v-if="banner.image_url"
                                            :src="banner.image_url"
                                            alt=""
                                            class="h-12 w-20 rounded-lg object-cover"
                                        >
                                        <span v-else class="text-slate-400">—</span>
                                    </td>
                                    <td class="px-4 py-3">
                                        <p class="font-medium text-slate-950">{{ displayTitle(banner) }}</p>
                                        <p class="text-xs text-slate-500">{{ banner.public_id }}</p>
                                    </td>
                                    <td class="px-4 py-3 text-slate-600"><span>{{ actionLabel(banner) }}</span><bdi v-if="banner.action_value" dir="ltr" class="ms-1 whitespace-nowrap">{{ banner.action_value }}</bdi></td>
                                    <td class="px-4 py-3 tabular-nums">{{ banner.sort_order }}</td>
                                    <td class="px-4 py-3">
                                        <span :class="banner.is_active ? 'text-emerald-700' : 'text-slate-400'">
                                            {{ banner.is_active ? t('Active') : t('Inactive') }}
                                        </span>
                                    </td>
                                    <td class="admin-table-actions px-4 py-3">
                                        <div class="inline-flex flex-wrap items-center justify-end gap-3">
                                            <Link :href="route('admin.home.banners.edit', banner.id)" class="text-[#2f6db8] hover:underline">
                                                {{ t('Edit') }}
                                            </Link>
                                            <button type="button" class="text-rose-600 hover:underline" @click="destroyBanner(banner)">
                                                {{ t('Delete') }}
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                                <tr v-if="banners.length === 0">
                                    <td colspan="6" class="px-4 py-10 text-center text-slate-500">
                                        {{ t('No banners yet.') }}
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div v-else class="space-y-3">
                <div class="space-y-3 md:hidden">
                    <article
                        v-for="offer in offers"
                        :key="`m-offer-${offer.id}`"
                        class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm"
                    >
                        <div class="flex gap-3">
                            <img
                                v-if="offer.image_url"
                                :src="offer.image_url"
                                alt=""
                                class="h-14 w-20 shrink-0 rounded-lg object-cover"
                            >
                            <div class="min-w-0 flex-1">
                                <p class="font-medium text-slate-950">{{ displayTitle(offer) }}</p>
                                <p class="mt-1 text-xs text-slate-500">{{ t(offer.category) }} · <span>{{ actionLabel(offer) }}</span><bdi v-if="offer.action_value" dir="ltr" class="ms-1 whitespace-nowrap">{{ offer.action_value }}</bdi></p>
                                <p class="mt-2 text-xs" :class="offer.is_active ? 'text-emerald-700' : 'text-slate-400'">
                                    {{ offer.is_active ? t('Active') : t('Inactive') }}
                                    · {{ t('Sort order') }} {{ offer.sort_order }}
                                </p>
                            </div>
                        </div>
                        <div class="mt-3 flex gap-4 text-sm">
                            <Link :href="route('admin.home.offers.edit', offer.id)" class="font-medium text-[#2f6db8] hover:underline">
                                {{ t('Edit') }}
                            </Link>
                            <button type="button" class="font-medium text-rose-600 hover:underline" @click="destroyOffer(offer)">
                                {{ t('Delete') }}
                            </button>
                        </div>
                    </article>
                    <p v-if="offers.length === 0" class="rounded-2xl border border-dashed border-slate-200 bg-white px-4 py-10 text-center text-sm text-slate-500">
                        {{ t('No offers yet.') }}
                    </p>
                </div>

                <div class="hidden overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm md:block">
                    <div class="overflow-x-auto">
                        <table class="admin-data-table min-w-full divide-y divide-slate-200 text-sm">
                            <thead class="bg-slate-50 text-xs font-semibold text-slate-500">
                                <tr class="text-start">
                                    <th class="w-[6.5rem] px-4 py-3 text-start">{{ t('Preview') }}</th>
                                    <th class="w-[22%] px-4 py-3 text-start">{{ t('Title') }}</th>
                                    <th class="w-[12%] px-4 py-3 text-start">{{ t('Category') }}</th>
                                    <th class="w-[24%] px-4 py-3 text-start">{{ t('Action') }}</th>
                                    <th class="w-20 px-4 py-3 text-start">{{ t('Sort order') }}</th>
                                    <th class="w-24 px-4 py-3 text-start">{{ t('Status') }}</th>
                                    <th class="w-36 px-4 py-3 text-start">{{ t('Actions') }}</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <tr v-for="offer in offers" :key="offer.id">
                                    <td class="px-4 py-3">
                                        <img
                                            v-if="offer.image_url"
                                            :src="offer.image_url"
                                            alt=""
                                            class="h-12 w-20 rounded-lg object-cover"
                                        >
                                        <span v-else class="text-slate-400">—</span>
                                    </td>
                                    <td class="px-4 py-3">
                                        <p class="font-medium text-slate-950">{{ displayTitle(offer) }}</p>
                                        <p class="text-xs text-slate-500">{{ displayBadge(offer) }}</p>
                                    </td>
                                    <td class="px-4 py-3">{{ t(offer.category) }}</td>
                                    <td class="px-4 py-3 text-slate-600"><span>{{ actionLabel(offer) }}</span><bdi v-if="offer.action_value" dir="ltr" class="ms-1 whitespace-nowrap">{{ offer.action_value }}</bdi></td>
                                    <td class="px-4 py-3 tabular-nums">{{ offer.sort_order }}</td>
                                    <td class="px-4 py-3">
                                        <span :class="offer.is_active ? 'text-emerald-700' : 'text-slate-400'">
                                            {{ offer.is_active ? t('Active') : t('Inactive') }}
                                        </span>
                                    </td>
                                    <td class="admin-table-actions px-4 py-3">
                                        <div class="inline-flex flex-wrap items-center justify-end gap-3">
                                            <Link :href="route('admin.home.offers.edit', offer.id)" class="text-[#2f6db8] hover:underline">
                                                {{ t('Edit') }}
                                            </Link>
                                            <button type="button" class="text-rose-600 hover:underline" @click="destroyOffer(offer)">
                                                {{ t('Delete') }}
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                                <tr v-if="offers.length === 0">
                                    <td colspan="7" class="px-4 py-10 text-center text-slate-500">
                                        {{ t('No offers yet.') }}
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </section>
    </AdminLayout>
</template>
