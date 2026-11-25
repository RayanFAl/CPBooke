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
        return 'BOOKE';
    }

    return name.toUpperCase();
});
</script>

<template>
    <div
        class="guest-shell relative min-h-screen overflow-hidden bg-[#0B1424] text-slate-900"
        :dir="isArabic ? 'rtl' : 'ltr'"
    >
        <div class="pointer-events-none absolute inset-0" aria-hidden="true">
            <div class="guest-glow guest-glow--blue absolute -start-[18%] top-[-12%] h-[38rem] w-[38rem] rounded-full bg-[#2f6db8]/34 blur-3xl" />
            <div class="guest-glow guest-glow--gold absolute -end-[10%] bottom-[-20%] h-[30rem] w-[30rem] rounded-full bg-[#f0b429]/14 blur-3xl" />
            <div class="guest-glow guest-glow--navy absolute start-[35%] top-[40%] h-[22rem] w-[22rem] rounded-full bg-[#16355f]/35 blur-3xl" />
            <div class="guest-grid absolute inset-0" />
            <div class="absolute inset-0 bg-[radial-gradient(ellipse_at_top,_rgba(11,20,36,0.15)_10%,_rgba(11,20,36,0.88)_78%)]" />
            <div class="absolute inset-x-0 bottom-0 h-40 bg-gradient-to-t from-[#070e18] to-transparent" />
        </div>

        <div class="relative mx-auto flex min-h-screen max-w-6xl flex-col lg:grid lg:grid-cols-[1.15fr_0.85fr]">
            <section class="flex flex-1 flex-col justify-between px-6 py-7 text-[#F8FAFC] sm:px-10 lg:px-12 lg:py-11 xl:px-14">
                <div class="flex items-center justify-between gap-4">
                    <Link href="/" class="guest-brand inline-flex items-center gap-3.5">
                        <span class="guest-logo-frame inline-flex rounded-2xl p-1.5">
                            <ApplicationLogo class="h-10 w-10 rounded-xl object-contain sm:h-11 sm:w-11" />
                        </span>
                        <div class="min-w-0">
                            <p class="truncate text-[0.68rem] font-semibold uppercase tracking-[0.28em] text-[#F0B429]">
                                {{ companyName }}
                            </p>
                            <p class="mt-1 text-lg font-semibold tracking-tight text-[#F8FAFC] sm:text-xl">
                                {{ t('Control Panel') }}
                            </p>
                        </div>
                    </Link>

                    <AdminLocaleToggle tone="dark" class="lg:hidden" />
                </div>

                <div class="guest-copy hidden max-w-lg lg:block">
                    <div class="guest-copy-panel rounded-3xl border border-white/10 p-7 xl:p-8">
                        <h1 class="text-[2.45rem] font-semibold leading-[1.12] tracking-tight text-[#F8FAFC] xl:text-[2.85rem]">
                            {{ t('Run Booke from a single professional dashboard.') }}
                        </h1>
                        <p class="mt-5 max-w-md text-base leading-7 text-[#A8B5C7]">
                            {{ t('Authorized staff only. All admin actions are audited.') }}
                        </p>
                    </div>
                </div>

                <p class="mt-8 hidden text-sm text-[#6B7C93] lg:block">
                    {{ isArabic ? 'مجموعة مدين · 2026' : 'Median Group · 2026' }}
                </p>
            </section>

            <section class="flex flex-col justify-center px-5 pb-8 sm:px-8 lg:px-10 lg:py-11">
                <div class="mb-5 hidden justify-end lg:flex">
                    <AdminLocaleToggle tone="dark" />
                </div>

                <div class="guest-panel w-full max-w-[26rem] self-center p-6 sm:p-8 lg:self-end">
                    <slot />
                </div>

                <p class="mt-6 text-center text-xs text-[#6B7C93] lg:hidden">
                    {{ isArabic ? 'مجموعة مدين · 2026' : 'Median Group · 2026' }}
                </p>
            </section>
        </div>
    </div>
</template>

<style scoped>
.guest-shell {
    font-family: Figtree, var(--font-ar), 'Segoe UI', sans-serif;
    animation: guest-fade 420ms ease-out;
}

.guest-grid {
    opacity: 0.08;
    background-image:
        linear-gradient(rgba(248, 250, 252, 0.45) 1px, transparent 1px),
        linear-gradient(90deg, rgba(248, 250, 252, 0.45) 1px, transparent 1px);
    background-size: 48px 48px;
    mask-image: radial-gradient(ellipse at center, black 35%, transparent 85%);
}

.guest-logo-frame {
    border: 1px solid rgba(255, 255, 255, 0.12);
    background:
        linear-gradient(160deg, rgba(255, 255, 255, 0.14), rgba(255, 255, 255, 0.03)),
        rgba(15, 23, 42, 0.45);
    box-shadow:
        inset 0 1px 0 rgba(255, 255, 255, 0.12),
        0 14px 30px -18px rgba(0, 0, 0, 0.7);
    backdrop-filter: blur(10px);
}

.guest-copy-panel {
    background:
        linear-gradient(165deg, rgba(255, 255, 255, 0.09), rgba(255, 255, 255, 0.02) 45%, rgba(15, 23, 42, 0.25)),
        rgba(11, 20, 36, 0.35);
    box-shadow:
        inset 0 1px 0 rgba(255, 255, 255, 0.1),
        0 24px 50px -30px rgba(0, 0, 0, 0.65);
    backdrop-filter: blur(14px);
}

.guest-panel {
    position: relative;
    overflow: hidden;
    border-radius: 1.35rem;
    border: 1px solid rgba(255, 255, 255, 0.55);
    background:
        linear-gradient(180deg, rgba(255, 255, 255, 0.98), rgba(248, 250, 252, 0.94));
    box-shadow:
        inset 0 1px 0 rgba(255, 255, 255, 0.95),
        0 1px 0 rgba(47, 109, 184, 0.08),
        0 28px 70px -34px rgba(0, 0, 0, 0.78);
    animation: guest-rise 620ms cubic-bezier(0.22, 1, 0.36, 1) 60ms both;
}

.guest-panel::before {
    content: '';
    position: absolute;
    inset-inline: 0;
    top: 0;
    height: 3px;
    background: linear-gradient(90deg, transparent, #2f6db8 20%, #5b93d1 50%, #f0b429 80%, transparent);
    opacity: 0.9;
}

.guest-panel::after {
    content: '';
    pointer-events: none;
    position: absolute;
    inset: 0;
    background:
        radial-gradient(circle at top right, rgba(47, 109, 184, 0.08), transparent 42%),
        radial-gradient(circle at bottom left, rgba(240, 180, 41, 0.06), transparent 40%);
}

.guest-panel > :deep(*) {
    position: relative;
    z-index: 1;
}

.guest-brand,
.guest-copy {
    animation: guest-rise 560ms cubic-bezier(0.22, 1, 0.36, 1);
}

.guest-glow {
    animation: guest-drift 12s ease-in-out infinite alternate;
}

.guest-glow--gold {
    animation-delay: -4s;
}

.guest-glow--navy {
    animation-delay: -7s;
}

@keyframes guest-fade {
    from { opacity: 0; }
    to { opacity: 1; }
}

@keyframes guest-rise {
    from {
        opacity: 0;
        transform: translateY(14px);
    }
    to {
        opacity: 1;
        transform: translateY(0);
    }
}

@keyframes guest-drift {
    from { transform: translate3d(0, 0, 0) scale(1); }
    to { transform: translate3d(2%, 3%, 0) scale(1.05); }
}
</style>
