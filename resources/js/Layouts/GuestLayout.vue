<script setup>
import AdminLocaleToggle from '../modules/admin/components/AdminLocaleToggle.vue';
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import { useAdminLocale } from '../modules/admin/composables/useAdminLocale';

const page = usePage();
const { isArabic, t } = useAdminLocale();

const companyName = computed(() => {
    const name = String(page.props.platform?.company_name ?? '').trim();

    if (!name || ['BookNow', 'Booke', 'بوكي', 'CPBooke', 'Laravel'].includes(name)) {
        return 'Booke';
    }

    return name;
});
</script>

<template>
    <div
        class="guest-shell min-h-screen bg-slate-100 text-slate-900"
        :dir="isArabic ? 'rtl' : 'ltr'"
    >
        <div class="mx-auto flex min-h-screen w-full max-w-md flex-col justify-center px-4 py-8 sm:px-6">
            <div class="mb-6 flex items-center justify-between gap-3">
                <Link href="/" class="inline-flex min-w-0 items-center gap-3">
                    <img
                        src="/images/app_logo.png"
                        alt=""
                        class="h-11 w-11 rounded-xl object-contain"
                    >
                    <span class="min-w-0">
                        <span class="block truncate text-base font-semibold text-slate-950">{{ companyName }}</span>
                        <span class="block text-sm text-slate-500">{{ t('Control Panel') }}</span>
                    </span>
                </Link>
                <AdminLocaleToggle tone="light" compact />
            </div>

            <div class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm sm:p-8">
                <slot />
            </div>

            <p class="mt-6 text-center text-sm text-slate-500">
                {{ t('Staff only. Every action is recorded.') }}
            </p>
        </div>
    </div>
</template>
