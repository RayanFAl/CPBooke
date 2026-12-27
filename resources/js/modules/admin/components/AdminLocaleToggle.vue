<script setup>
import { computed } from 'vue';
import { useAdminLocale } from '../composables/useAdminLocale';

const props = defineProps({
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

const shellClass = computed(() => (
    props.tone === 'dark'
        ? 'inline-flex items-center rounded-xl border border-white/10 bg-white/5 p-1'
        : 'inline-flex items-center rounded-xl border border-slate-200 bg-white p-1'
));

const optionClass = (active) => {
    if (props.tone === 'dark') {
        return [
            'inline-flex min-h-9 items-center justify-center rounded-lg px-2.5 text-sm font-semibold transition',
            active
                ? 'bg-[#2f6db8] text-white'
                : 'text-slate-300 hover:bg-white/10 hover:text-white',
        ];
    }

    return [
        'inline-flex min-h-9 items-center justify-center rounded-lg px-2.5 text-sm font-semibold transition',
        active
            ? 'bg-[#2f6db8] text-white'
            : 'text-slate-600 hover:bg-slate-100 hover:text-slate-950',
    ];
};

const setLanguage = (next) => {
    if (locale.value === next) {
        return;
    }

    setLocale(next);
};
</script>

<template>
    <div
        :class="shellClass"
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
