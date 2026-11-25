<script setup>
import { computed, reactive, ref, watch } from 'vue';
import { useAdminLocale } from '../../composables/useAdminLocale';

const props = defineProps({
    initialSettings: {
        type: Object,
        default: null,
    },
    canManage: {
        type: Boolean,
        default: false,
    },
    updateUrl: {
        type: String,
        default: '',
    },
});

const emit = defineEmits(['saved']);

const { t, isArabic } = useAdminLocale();

const defaultPromo = () => ({
    enabled: true,
    require_active_level: true,
    title_ar: 'استمتع برحلتك أكثر',
    title_en: 'Enjoy your trip more',
    body_ar: 'يمكنك توفير {percent}% لأنك في {level}',
    body_en: 'You can save {percent}% because you are {level}',
    cta_ar: 'اعرض المزايا',
    cta_en: 'View benefits',
    action_type: 'route',
    action_value: '/loyalty',
    flights: {
        body_ar: 'يمكنك توفير {percent}% على الرحلات لأنك في {level}',
        body_en: 'You can save {percent}% on flights because you are {level}',
    },
    hotels: {
        body_ar: 'يمكنك توفير {percent}% على الفنادق لأنك في {level}',
        body_en: 'You can save {percent}% on hotels because you are {level}',
    },
});

const normalizePromo = (promo) => {
    const base = defaultPromo();
    const source = promo && typeof promo === 'object' ? promo : {};

    return {
        enabled: Boolean(source.enabled ?? base.enabled),
        require_active_level: Boolean(source.require_active_level ?? base.require_active_level),
        title_ar: String(source.title_ar ?? base.title_ar),
        title_en: String(source.title_en ?? base.title_en),
        body_ar: String(source.body_ar ?? base.body_ar),
        body_en: String(source.body_en ?? base.body_en),
        cta_ar: String(source.cta_ar ?? base.cta_ar),
        cta_en: String(source.cta_en ?? base.cta_en),
        action_type: String(source.action_type ?? base.action_type),
        action_value: String(source.action_value ?? base.action_value),
        flights: {
            body_ar: String(source.flights?.body_ar ?? base.flights.body_ar),
            body_en: String(source.flights?.body_en ?? base.flights.body_en),
        },
        hotels: {
            body_ar: String(source.hotels?.body_ar ?? base.hotels.body_ar),
            body_en: String(source.hotels?.body_en ?? base.hotels.body_en),
        },
    };
};

const form = reactive(normalizePromo(props.initialSettings?.results_promo));
const isSubmitting = ref(false);
const errorMessage = ref('');
const successMessage = ref('');
const showMore = ref(false);
const previewContext = ref('default');

watch(
    () => props.initialSettings?.results_promo,
    (promo) => {
        Object.assign(form, normalizePromo(promo));
    },
    { deep: true },
);

const needsActionValue = computed(() => ['route', 'url'].includes(form.action_type));

const actionTypes = computed(() => ([
    { value: 'route', label: t('App route') },
    { value: 'url', label: t('External URL') },
    { value: 'search_flights', label: t('Search flights') },
    { value: 'search_hotels', label: t('Search hotels') },
    { value: 'search_insurance', label: t('Search insurance') },
    { value: 'search_esim', label: t('Search eSIM') },
]));

const samplePercent = '12';
const sampleLevel = computed(() => (isArabic.value ? 'ذهبي' : 'Gold'));

const fillTokens = (text) => String(text || '')
    .replaceAll('{percent}', samplePercent)
    .replaceAll('{level}', sampleLevel.value);

const previewTitle = computed(() => (
    isArabic.value ? form.title_ar : form.title_en
));

const previewBodySource = computed(() => {
    if (previewContext.value === 'flights') {
        return isArabic.value ? form.flights.body_ar : form.flights.body_en;
    }

    if (previewContext.value === 'hotels') {
        return isArabic.value ? form.hotels.body_ar : form.hotels.body_en;
    }

    return isArabic.value ? form.body_ar : form.body_en;
});

const previewBody = computed(() => fillTokens(previewBodySource.value));

const previewBodyParts = computed(() => {
    const percentToken = `${samplePercent}%`;
    const levelToken = sampleLevel.value;
    const escapedLevel = levelToken.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
    const splitter = new RegExp(`(${percentToken}|${escapedLevel})`, 'g');

    return previewBody.value.split(splitter).filter((part) => part !== '');
});

const previewCta = computed(() => (
    isArabic.value ? form.cta_ar : form.cta_en
));

const previewContexts = computed(() => ([
    { id: 'default', label: t('Default') },
    { id: 'flights', label: t('Flights') },
    { id: 'hotels', label: t('Hotels') },
]));

const actionTypeLabel = computed(() => {
    const match = actionTypes.value.find((option) => option.value === form.action_type);

    return match?.label ?? form.action_type;
});

const inputClass = 'w-full rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-sm text-slate-900 outline-none transition focus:border-[#2f6db8] focus:ring-2 focus:ring-[#2f6db8]/20 disabled:opacity-60';
const labelClass = 'mb-1.5 block text-[11px] font-semibold uppercase tracking-[0.14em] text-slate-500';

const csrfToken = () => {
    if (typeof document === 'undefined') {
        return '';
    }

    return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';
};

const resetForm = () => {
    Object.assign(form, normalizePromo(props.initialSettings?.results_promo));
    errorMessage.value = '';
    successMessage.value = '';
};

const submit = async () => {
    if (! props.canManage || ! props.updateUrl || isSubmitting.value) {
        return;
    }

    isSubmitting.value = true;
    errorMessage.value = '';
    successMessage.value = '';
    const current = props.initialSettings ?? {};

    try {
        const response = await fetch(props.updateUrl, {
            method: 'PUT',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrfToken(),
                'X-Requested-With': 'XMLHttpRequest',
            },
            body: JSON.stringify({
                loyalty_enabled: Boolean(current.loyalty_enabled ?? true),
                auto_upgrade_enabled: Boolean(current.auto_upgrade_enabled ?? true),
                auto_downgrade_enabled: Boolean(current.auto_downgrade_enabled ?? false),
                visible_in_mobile_app: Boolean(current.visible_in_mobile_app ?? true),
                allow_discount_stacking: Boolean(current.allow_discount_stacking ?? false),
                default_currency: String(current.default_currency ?? 'LYD'),
                max_global_discount_amount: current.max_global_discount_amount ?? null,
                minimum_discountable_order_amount: current.minimum_discountable_order_amount ?? null,
                results_promo: {
                    enabled: Boolean(form.enabled),
                    require_active_level: Boolean(form.require_active_level),
                    title_ar: form.title_ar,
                    title_en: form.title_en,
                    body_ar: form.body_ar,
                    body_en: form.body_en,
                    cta_ar: form.cta_ar,
                    cta_en: form.cta_en,
                    action_type: form.action_type,
                    action_value: form.action_value,
                    flights: {
                        body_ar: form.flights.body_ar,
                        body_en: form.flights.body_en,
                    },
                    hotels: {
                        body_ar: form.hotels.body_ar,
                        body_en: form.hotels.body_en,
                    },
                },
            }),
        });

        const payload = await response.json();

        if (! response.ok || payload.success === false) {
            errorMessage.value = t('Unable to save loyalty settings right now.');

            return;
        }

        emit('saved', payload.data);
        successMessage.value = t('Promo card saved.');
    } catch {
        errorMessage.value = t('Unable to save loyalty settings right now.');
    } finally {
        isSubmitting.value = false;
    }
};
</script>

<template>
    <div class="space-y-5">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <p class="max-w-xl text-sm text-slate-600">
                {{ t('Edit the results promo card sent to the app.') }}
                {{ t('Use {percent} and {level} in the text.') }}
            </p>

            <label class="inline-flex items-center gap-2.5 rounded-full border border-slate-200 bg-white px-3.5 py-2 text-xs font-semibold text-slate-700 shadow-sm">
                <span
                    class="h-2 w-2 rounded-full"
                    :class="form.enabled ? 'bg-emerald-500 shadow-[0_0_0_3px_rgba(16,185,129,0.2)]' : 'bg-slate-300'"
                />
                <span :class="form.enabled ? 'text-emerald-700' : 'text-slate-400'">
                    {{ form.enabled ? t('On') : t('Off') }}
                </span>
                <input
                    v-model="form.enabled"
                    type="checkbox"
                    class="h-4 w-4 accent-[#2f6db8]"
                    :disabled="!canManage"
                >
            </label>
        </div>

        <div class="grid gap-5 xl:grid-cols-[minmax(0,1fr)_minmax(0,1.05fr)]">
            <!-- Live wow preview -->
            <section class="overflow-hidden rounded-[1.75rem] border border-slate-200 bg-[#070d18] shadow-[0_18px_50px_rgba(15,23,42,0.12)]">
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-white/10 px-4 py-3.5 sm:px-5">
                    <div>
                        <p class="text-[11px] font-semibold uppercase tracking-[0.16em] text-sky-300/90">
                            {{ t('Live preview') }}
                        </p>
                        <p class="mt-0.5 text-xs text-slate-400">
                            {{ t('Sample') }} · {{ samplePercent }}% · {{ sampleLevel }}
                        </p>
                    </div>
                    <div class="flex gap-1 rounded-full bg-white/5 p-1 ring-1 ring-white/10">
                        <button
                            v-for="ctx in previewContexts"
                            :key="ctx.id"
                            type="button"
                            class="rounded-full px-3 py-1.5 text-[11px] font-semibold transition"
                            :class="previewContext === ctx.id
                                ? 'bg-white text-slate-950 shadow-sm'
                                : 'text-slate-300 hover:bg-white/5 hover:text-white'"
                            @click="previewContext = ctx.id"
                        >
                            {{ ctx.label }}
                        </button>
                    </div>
                </div>

                <div class="relative overflow-hidden px-4 py-9 sm:px-8 sm:py-11">
                    <div
                        class="promo-glow pointer-events-none absolute -start-20 -top-8 h-64 w-64 rounded-full bg-sky-400/30 blur-3xl"
                        aria-hidden="true"
                    />
                    <div
                        class="promo-glow-delayed pointer-events-none absolute -end-16 bottom-0 h-56 w-56 rounded-full bg-amber-300/25 blur-3xl"
                        aria-hidden="true"
                    />
                    <div
                        class="pointer-events-none absolute inset-0 opacity-[0.12]"
                        style="background-image: radial-gradient(circle at 1px 1px, rgba(255,255,255,0.55) 1px, transparent 0); background-size: 20px 20px;"
                        aria-hidden="true"
                    />

                    <!-- Phone-ish stage -->
                    <div class="relative mx-auto max-w-[22rem]">
                        <div class="mb-4 flex items-center justify-between px-1 text-[10px] font-medium text-white/40">
                            <span>Booke</span>
                            <span>{{ previewContext === 'flights' ? t('Flights') : previewContext === 'hotels' ? t('Hotels') : t('Results') }}</span>
                        </div>

                        <article
                            class="promo-card relative overflow-hidden rounded-[1.85rem] border border-white/20 shadow-[0_28px_70px_rgba(0,0,0,0.45)]"
                            :dir="isArabic ? 'rtl' : 'ltr'"
                            :class="form.enabled ? 'opacity-100' : 'opacity-50 grayscale'"
                        >
                            <div class="absolute inset-0 bg-gradient-to-br from-[#0a1628] via-[#123f73] to-[#2f8fd6]" />
                            <div
                                class="pointer-events-none absolute inset-0 bg-[radial-gradient(ellipse_at_top_right,rgba(125,211,252,0.35),transparent_55%)]"
                                aria-hidden="true"
                            />
                            <div
                                class="pointer-events-none absolute -bottom-10 -start-10 h-40 w-40 rounded-full bg-amber-300/25 blur-2xl"
                                aria-hidden="true"
                            />
                            <div
                                class="promo-shine pointer-events-none absolute inset-y-0 -start-1/3 w-1/3 bg-gradient-to-r from-transparent via-white/25 to-transparent"
                                aria-hidden="true"
                            />

                            <div class="relative space-y-5 p-5 sm:p-6">
                                <div class="flex items-start justify-between gap-3">
                                    <div class="min-w-0">
                                        <div class="inline-flex items-center gap-1.5 rounded-full border border-white/15 bg-white/10 px-2.5 py-1 backdrop-blur-sm">
                                            <span class="h-1.5 w-1.5 rounded-full bg-sky-300" />
                                            <span class="text-[10px] font-bold uppercase tracking-[0.18em] text-sky-100">
                                                Booke+
                                            </span>
                                        </div>
                                        <h3 class="mt-3 text-[1.65rem] font-semibold leading-[1.2] tracking-tight text-white sm:text-[1.85rem]">
                                            {{ previewTitle || '—' }}
                                        </h3>
                                    </div>
                                    <div class="shrink-0 text-end">
                                        <span class="inline-flex items-center rounded-full border border-amber-200/35 bg-gradient-to-b from-amber-200/25 to-amber-400/10 px-2.5 py-1 text-[11px] font-bold uppercase tracking-wide text-amber-50 shadow-[inset_0_1px_0_rgba(255,255,255,0.2)]">
                                            {{ sampleLevel }}
                                        </span>
                                        <p class="mt-1.5 text-[10px] font-semibold text-white/50">
                                            −{{ samplePercent }}%
                                        </p>
                                    </div>
                                </div>

                                <p class="text-[15px] leading-7 text-sky-50/90">
                                    <template
                                        v-for="(part, index) in previewBodyParts"
                                        :key="`${part}-${index}`"
                                    >
                                        <span
                                            v-if="part === `${samplePercent}%`"
                                            class="mx-0.5 inline-flex items-center rounded-lg bg-white/15 px-1.5 py-0.5 font-semibold text-white ring-1 ring-white/20"
                                        >{{ part }}</span>
                                        <span
                                            v-else-if="part === sampleLevel"
                                            class="font-semibold text-amber-100"
                                        >{{ part }}</span>
                                        <span v-else>{{ part }}</span>
                                    </template>
                                </p>

                                <div class="flex items-center justify-between gap-3 border-t border-white/10 pt-4">
                                    <button
                                        type="button"
                                        class="promo-cta inline-flex items-center gap-2 rounded-2xl bg-white px-4 py-2.5 text-sm font-semibold text-[#0B1424] shadow-[0_10px_30px_rgba(0,0,0,0.25)] transition hover:bg-sky-50"
                                    >
                                        {{ previewCta || '—' }}
                                        <span class="text-base leading-none" aria-hidden="true">{{ isArabic ? '←' : '→' }}</span>
                                    </button>
                                    <span class="max-w-[7rem] truncate text-[10px] font-medium uppercase tracking-wide text-white/45">
                                        {{ actionTypeLabel }}
                                    </span>
                                </div>
                            </div>
                        </article>

                        <p v-if="!form.enabled" class="relative mt-5 text-center text-xs font-medium text-amber-200/90">
                            {{ t('This promo card is currently off and will not appear in the app.') }}
                        </p>
                    </div>
                </div>
            </section>

            <!-- Editor -->
            <section class="overflow-hidden rounded-[1.75rem] border border-slate-200 bg-white shadow-sm">
                <div class="border-b border-slate-100 bg-gradient-to-b from-slate-50 to-white px-5 py-4">
                    <h3 class="text-sm font-semibold text-slate-950">{{ t('Edit copy') }}</h3>
                    <p class="mt-0.5 text-xs text-slate-500">
                        {{ isArabic
                            ? t('Arabic first in the editor when admin language is Arabic.')
                            : t('English and Arabic are saved together.') }}
                    </p>
                </div>

                <div class="space-y-4 px-5 py-5">
                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                        <template v-if="isArabic">
                            <label class="block text-xs">
                                <span :class="labelClass">{{ t('Title') }} AR</span>
                                <input v-model="form.title_ar" type="text" :class="inputClass" :disabled="!canManage" dir="rtl">
                            </label>
                            <label class="block text-xs">
                                <span :class="labelClass">{{ t('Title') }} EN</span>
                                <input v-model="form.title_en" type="text" :class="inputClass" :disabled="!canManage">
                            </label>
                        </template>
                        <template v-else>
                            <label class="block text-xs">
                                <span :class="labelClass">{{ t('Title') }} EN</span>
                                <input v-model="form.title_en" type="text" :class="inputClass" :disabled="!canManage">
                            </label>
                            <label class="block text-xs">
                                <span :class="labelClass">{{ t('Title') }} AR</span>
                                <input v-model="form.title_ar" type="text" :class="inputClass" :disabled="!canManage" dir="rtl">
                            </label>
                        </template>
                    </div>

                    <template v-if="isArabic">
                        <label class="block text-xs">
                            <span :class="labelClass">{{ t('Body') }} AR</span>
                            <textarea
                                v-model="form.body_ar"
                                rows="2"
                                :class="inputClass"
                                :disabled="!canManage"
                                dir="rtl"
                            />
                        </label>
                        <label class="block text-xs">
                            <span :class="labelClass">{{ t('Body') }} EN</span>
                            <textarea
                                v-model="form.body_en"
                                rows="2"
                                :class="inputClass"
                                :disabled="!canManage"
                            />
                        </label>
                    </template>
                    <template v-else>
                        <label class="block text-xs">
                            <span :class="labelClass">{{ t('Body') }} EN</span>
                            <textarea
                                v-model="form.body_en"
                                rows="2"
                                :class="inputClass"
                                :disabled="!canManage"
                            />
                        </label>
                        <label class="block text-xs">
                            <span :class="labelClass">{{ t('Body') }} AR</span>
                            <textarea
                                v-model="form.body_ar"
                                rows="2"
                                :class="inputClass"
                                :disabled="!canManage"
                                dir="rtl"
                            />
                        </label>
                    </template>

                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                        <template v-if="isArabic">
                            <label class="block text-xs">
                                <span :class="labelClass">{{ t('CTA') }} AR</span>
                                <input v-model="form.cta_ar" type="text" :class="inputClass" :disabled="!canManage" dir="rtl">
                            </label>
                            <label class="block text-xs">
                                <span :class="labelClass">{{ t('CTA') }} EN</span>
                                <input v-model="form.cta_en" type="text" :class="inputClass" :disabled="!canManage">
                            </label>
                        </template>
                        <template v-else>
                            <label class="block text-xs">
                                <span :class="labelClass">{{ t('CTA') }} EN</span>
                                <input v-model="form.cta_en" type="text" :class="inputClass" :disabled="!canManage">
                            </label>
                            <label class="block text-xs">
                                <span :class="labelClass">{{ t('CTA') }} AR</span>
                                <input v-model="form.cta_ar" type="text" :class="inputClass" :disabled="!canManage" dir="rtl">
                            </label>
                        </template>
                    </div>

                    <label class="block text-xs">
                        <span :class="labelClass">{{ t('Button opens') }}</span>
                        <input
                            v-model="form.action_value"
                            type="text"
                            :class="inputClass"
                            :disabled="!canManage"
                            placeholder="/loyalty"
                        >
                    </label>

                    <button
                        type="button"
                        class="text-xs font-semibold text-[#2f6db8] transition hover:text-[#1f4f8a]"
                        @click="showMore = !showMore"
                    >
                        {{ showMore ? t('Hide more') : t('More options') }}
                    </button>

                    <div v-if="showMore" class="space-y-3 rounded-2xl border border-slate-100 bg-slate-50 p-4">
                        <label class="flex items-center justify-between gap-2 text-xs font-medium text-slate-600">
                            <span>{{ t('Require active level') }}</span>
                            <input
                                v-model="form.require_active_level"
                                type="checkbox"
                                class="h-4 w-4 accent-[#2f6db8]"
                                :disabled="!canManage"
                            >
                        </label>
                        <label class="block text-xs">
                            <span :class="labelClass">{{ t('Action type') }}</span>
                            <select v-model="form.action_type" :class="inputClass" :disabled="!canManage">
                                <option v-for="option in actionTypes" :key="option.value" :value="option.value">
                                    {{ option.label }}
                                </option>
                            </select>
                        </label>
                        <label v-if="needsActionValue" class="block text-xs">
                            <span :class="labelClass">{{ t('Action value') }}</span>
                            <input v-model="form.action_value" type="text" :class="inputClass" :disabled="!canManage">
                        </label>
                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                            <label class="block text-xs">
                                <span :class="labelClass">{{ t('Flights body') }} AR</span>
                                <input v-model="form.flights.body_ar" type="text" :class="inputClass" :disabled="!canManage" dir="rtl">
                            </label>
                            <label class="block text-xs">
                                <span :class="labelClass">{{ t('Flights body') }} EN</span>
                                <input v-model="form.flights.body_en" type="text" :class="inputClass" :disabled="!canManage">
                            </label>
                            <label class="block text-xs">
                                <span :class="labelClass">{{ t('Hotels body') }} AR</span>
                                <input v-model="form.hotels.body_ar" type="text" :class="inputClass" :disabled="!canManage" dir="rtl">
                            </label>
                            <label class="block text-xs">
                                <span :class="labelClass">{{ t('Hotels body') }} EN</span>
                                <input v-model="form.hotels.body_en" type="text" :class="inputClass" :disabled="!canManage">
                            </label>
                        </div>
                    </div>

                    <p v-if="errorMessage" class="text-xs text-rose-600">{{ errorMessage }}</p>
                    <p v-else-if="successMessage" class="text-xs text-emerald-600">{{ successMessage }}</p>

                    <div v-if="canManage" class="flex items-center justify-end gap-2 border-t border-slate-100 pt-4">
                        <button
                            type="button"
                            class="rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm font-medium text-slate-700 transition hover:bg-slate-50"
                            @click="resetForm"
                        >
                            {{ t('Cancel') }}
                        </button>
                        <button
                            type="button"
                            class="rounded-xl bg-[#2f6db8] px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-[#275fa0] disabled:opacity-60"
                            :disabled="isSubmitting"
                            @click="submit"
                        >
                            {{ isSubmitting ? t('Saving...') : t('Save promo card') }}
                        </button>
                    </div>
                </div>
            </section>
        </div>
    </div>
</template>

<style scoped>
.promo-card {
    animation: promo-rise 560ms cubic-bezier(0.22, 1, 0.36, 1) both;
}

.promo-shine {
    animation: promo-shine 4.8s ease-in-out infinite;
}

.promo-glow {
    animation: promo-float 7s ease-in-out infinite;
}

.promo-glow-delayed {
    animation: promo-float 9s ease-in-out infinite reverse;
}

.promo-cta {
    animation: promo-cta-pulse 2.8s ease-in-out infinite;
}

@keyframes promo-rise {
    from {
        opacity: 0;
        transform: translateY(16px) scale(0.97);
    }
    to {
        opacity: 1;
        transform: translateY(0) scale(1);
    }
}

@keyframes promo-shine {
    0%, 18% {
        transform: translateX(-20%);
        opacity: 0;
    }
    35% {
        opacity: 0.75;
    }
    55%, 100% {
        transform: translateX(220%);
        opacity: 0;
    }
}

@keyframes promo-float {
    0%, 100% {
        transform: translateY(0);
    }
    50% {
        transform: translateY(14px);
    }
}

@keyframes promo-cta-pulse {
    0%, 100% {
        box-shadow: 0 10px 30px rgba(0, 0, 0, 0.25);
    }
    50% {
        box-shadow: 0 12px 36px rgba(47, 109, 184, 0.35);
    }
}

@media (prefers-reduced-motion: reduce) {
    .promo-card,
    .promo-shine,
    .promo-glow,
    .promo-glow-delayed,
    .promo-cta {
        animation: none;
    }
}
</style>
