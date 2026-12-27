<script setup>
import ApplicationLogo from '@/Components/ApplicationLogo.vue';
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
        class="guest-shell min-h-screen bg-[#0B1424] text-slate-900"
        :dir="isArabic ? 'rtl' : 'ltr'"
    >
        <div class="grid min-h-screen lg:grid-cols-[minmax(0,1.05fr)_minmax(28rem,0.95fr)]">
            <section class="relative hidden overflow-hidden px-12 py-12 text-white lg:flex lg:flex-col lg:justify-between xl:px-16">
                <div class="pointer-events-none absolute inset-0" aria-hidden="true">
                    <div class="absolute -start-24 top-[-8rem] h-[28rem] w-[28rem] rounded-full bg-[#2f6db8]/25 blur-3xl" />
                    <div class="absolute -end-16 bottom-[-6rem] h-[22rem] w-[22rem] rounded-full bg-[#f0b429]/12 blur-3xl" />
                    <div class="absolute inset-x-0 top-0 h-1 bg-gradient-to-r from-[#2f6db8] via-[#5b93d1] to-[#f0b429]" />
                </div>

                <Link href="/" class="relative inline-flex items-center gap-3.5">
                    <ApplicationLogo class="h-12 w-12 rounded-2xl shadow-lg shadow-black/30" />
                    <span>
                        <span class="block text-lg font-semibold tracking-tight">{{ companyName }}</span>
                        <span class="mt-0.5 block text-sm text-[#F0B429]">{{ t('Control Panel') }}</span>
                    </span>
                </Link>

                <div class="relative max-w-lg">
                    <p class="text-sm font-semibold text-[#8ec5ff]">
                        {{ t('Staff access') }}
                    </p>
                    <h1 class="mt-3 text-4xl font-semibold leading-tight tracking-tight xl:text-[2.7rem]">
                        {{ t('Run Booke from a single professional dashboard.') }}
                    </h1>
                    <p class="mt-5 max-w-md text-base leading-7 text-slate-300">
                        {{ t('Sign in to manage bookings, finance, providers, and support with the same clarity your team expects in production.') }}
                    </p>
                </div>

                <p class="relative text-sm text-slate-400">
                    {{ t('Authorized staff only. All admin actions are audited.') }}
                </p>
            </section>

            <section class="flex min-h-screen flex-col bg-[#F4F7FB] px-4 py-6 sm:px-8 lg:px-10 lg:py-8">
                <div class="mb-6 flex items-center justify-between gap-3 lg:mb-8">
                    <Link href="/" class="inline-flex min-w-0 items-center gap-3 lg:hidden">
                        <ApplicationLogo class="h-11 w-11 rounded-2xl" />
                        <span class="min-w-0">
                            <span class="block truncate text-base font-semibold text-slate-950">{{ companyName }}</span>
                            <span class="block text-sm text-slate-500">{{ t('Control Panel') }}</span>
                        </span>
                    </Link>
                    <div class="ms-auto">
                        <AdminLocaleToggle tone="light" compact />
                    </div>
                </div>

                <div class="flex flex-1 flex-col justify-center">
                    <div class="mx-auto w-full max-w-[26.5rem] rounded-[1.35rem] border border-slate-200/80 bg-white p-6 shadow-[0_18px_50px_-32px_rgba(15,23,42,0.45)] sm:p-8">
                        <slot />
                    </div>
                </div>

                <p class="mt-6 text-center text-sm text-slate-500">
                    {{ t('Staff only. Every action is recorded.') }}
                </p>
            </section>
        </div>
    </div>
</template>
