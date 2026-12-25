<script setup>
import { computed } from 'vue';
import { useAdminLocale } from '../composables/useAdminLocale';

defineProps({
    tone: {
        type: String,
        default: 'light',
        validator: (value) => ['light', 'dark'].includes(value),
    },
    compact: {
        type: Boolean,
        default: false,
    },
});

const { locale, setLocale, t } = useAdminLocale();

const isArabic = computed(() => locale.value === 'ar');

const localeToggleLabel = computed(() => (
    isArabic.value ? t('Switch to English') : t('Switch to Arabic')
));

const optionClass = (active) => ([
    'inline-flex min-h-9 items-center justify-center rounded-lg px-2.5 text-sm font-semibold transition',
    active
        ? 'bg-[#2f6db8] text-white'
        : 'text-slate-600 hover:bg-slate-100 hover:text-slate-950',
]);

const setLanguage = (next) => {
    if (locale.value === next) {
        return;
    }

    setLocale(next);
};
</script>

<template>
    <div
        class="inline-flex items-center rounded-xl border border-slate-200 bg-white p-1"
        role="group"
        :aria-label="localeToggleLabel"
    >
        <button
            type="button"
            :class="optionClass(isArabic)"
            :aria-pressed="isArabic"
            :title="t('Switch to Arabic')"
            :aria-label="t('Switch to Arabic')"
            @click="setLanguage('ar')"
        >
            عربي
        </button>
        <button
            type="button"
            :class="optionClass(!isArabic)"
            :aria-pressed="!isArabic"
            :title="t('Switch to English')"
            :aria-label="t('Switch to English')"
            @click="setLanguage('en')"
        >
            English
        </button>
    </div>
</template>
