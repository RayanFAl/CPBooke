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

const shellClass = computed(() => ([
    'locale-shell inline-flex items-center gap-1 rounded-xl border p-1 transition',
    props.tone === 'dark' ? 'locale-shell--dark' : 'locale-shell--light',
]));

const optionClass = (active) => ([
    'locale-option inline-flex min-w-[2.25rem] items-center justify-center rounded-lg px-2.5 py-1.5 text-[11px] font-semibold tracking-wide transition duration-200',
    active ? 'locale-option--active' : 'locale-option--idle',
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
        class="inline-flex items-center gap-1.5"
        role="group"
        :aria-label="localeToggleLabel"
        :data-tone="tone"
    >
        <span
            v-if="!compact"
            class="locale-glyph inline-flex h-9 w-9 items-center justify-center rounded-xl"
            aria-hidden="true"
        >
            <svg class="h-[18px] w-[18px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7">
                <circle cx="12" cy="12" r="9" />
                <path stroke-linecap="round" d="M3.5 12h17" />
                <path stroke-linecap="round" d="M12 3c2.2 2.4 3.3 5.2 3.3 9s-1.1 6.6-3.3 9c-2.2-2.4-3.3-5.2-3.3-9S9.8 5.4 12 3Z" />
                <path stroke-linecap="round" d="M7.2 6.8h9.6M7.2 17.2h9.6" />
            </svg>
        </span>

        <div :class="shellClass">
            <button
                type="button"
                :class="optionClass(isArabic)"
                :aria-pressed="isArabic"
                :title="t('Switch to Arabic')"
                :aria-label="t('Switch to Arabic')"
                @click="setLanguage('ar')"
            >
                ع
            </button>
            <button
                type="button"
                :class="optionClass(!isArabic)"
                :aria-pressed="!isArabic"
                :title="t('Switch to English')"
                :aria-label="t('Switch to English')"
                @click="setLanguage('en')"
            >
                EN
            </button>
        </div>
    </div>
</template>

<style scoped>
.locale-shell--dark {
    border-color: rgba(255, 255, 255, 0.12);
    background:
        linear-gradient(180deg, rgba(255, 255, 255, 0.1), rgba(255, 255, 255, 0.03)),
        rgba(15, 23, 42, 0.55);
    box-shadow:
        inset 0 1px 0 rgba(255, 255, 255, 0.08),
        0 10px 24px -18px rgba(0, 0, 0, 0.7);
    backdrop-filter: blur(12px);
}

.locale-shell--light {
    border-color: rgba(148, 163, 184, 0.35);
    background:
        linear-gradient(180deg, #ffffff, #f8fafc),
        #f1f5f9;
    box-shadow:
        inset 0 1px 0 rgba(255, 255, 255, 0.9),
        0 8px 18px -16px rgba(15, 23, 42, 0.35);
}

[data-tone='dark'] .locale-glyph {
    color: #8ec5ff;
    border: 1px solid rgba(255, 255, 255, 0.1);
    background:
        radial-gradient(circle at 30% 20%, rgba(47, 109, 184, 0.35), transparent 60%),
        rgba(255, 255, 255, 0.05);
    box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.08);
}

[data-tone='light'] .locale-glyph {
    color: #2f6db8;
    border: 1px solid rgba(47, 109, 184, 0.14);
    background:
        radial-gradient(circle at 30% 20%, rgba(47, 109, 184, 0.14), transparent 65%),
        #f8fafc;
}

[data-tone='dark'] .locale-option--idle {
    color: #A8B5C7;
}

[data-tone='dark'] .locale-option--idle:hover {
    color: #fff;
    background: rgba(255, 255, 255, 0.06);
}

[data-tone='light'] .locale-option--idle {
    color: #64748b;
}

[data-tone='light'] .locale-option--idle:hover {
    color: #0f172a;
    background: rgba(15, 23, 42, 0.04);
}

.locale-option--active {
    color: #fff;
    background:
        linear-gradient(180deg, #3b7fc6 0%, #2f6db8 55%, #255991 100%);
    box-shadow:
        inset 0 1px 0 rgba(255, 255, 255, 0.28),
        0 8px 16px -10px rgba(47, 109, 184, 0.9);
}
</style>
