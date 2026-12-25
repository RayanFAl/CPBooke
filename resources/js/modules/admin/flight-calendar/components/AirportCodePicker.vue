<script setup>
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';
import { useAdminLocale } from '../../composables/useAdminLocale';

const model = defineModel({ type: String, default: '' });

const props = defineProps({
    label: { type: String, default: '' },
    airports: { type: Array, default: () => [] },
    exclude: { type: String, default: '' },
});

const { t, isArabic } = useAdminLocale();

const airportCity = (airport) => (
    isArabic.value ? (airport.city_ar || airport.city || airport.name_ar || airport.name) : (airport.city || airport.name)
);
const open = ref(false);
const query = ref('');
const root = ref(null);

const selected = computed(() =>
    props.airports.find((a) => a.code === model.value) || null,
);

const selectedSubtitle = computed(() => {
    if (!selected.value) return '';
    return airportCity(selected.value);
});

const filtered = computed(() => {
    const q = query.value.trim().toLowerCase();
    const exclude = (props.exclude || '').toUpperCase();
    return props.airports
        .filter((a) => a.code !== exclude)
        .filter((a) => {
            if (!q) return true;
            return (
                a.code.toLowerCase().includes(q)
                || (a.name || '').toLowerCase().includes(q)
                || (a.name_ar || '').toLowerCase().includes(q)
                || (a.city || '').toLowerCase().includes(q)
                || (a.city_ar || '').toLowerCase().includes(q)
                || (a.country || '').toLowerCase().includes(q)
                || (a.country_ar || '').toLowerCase().includes(q)
                || (a.label || '').toLowerCase().includes(q)
            );
        })
        .slice(0, 40);
});

watch(model, () => {
    query.value = '';
});

const pick = (airport) => {
    model.value = airport.code;
    open.value = false;
    query.value = '';
};

const onDocClick = (event) => {
    if (root.value && !root.value.contains(event.target)) {
        open.value = false;
        query.value = '';
    }
};

onMounted(() => document.addEventListener('click', onDocClick));
onUnmounted(() => document.removeEventListener('click', onDocClick));
</script>

<template>
    <div ref="root" class="relative block w-full space-y-2 text-sm font-medium text-slate-700">
        <span v-if="label" class="block">{{ label }}</span>

        <button
            type="button"
            class="flex h-[42px] w-full items-center justify-between gap-2 rounded-xl border border-slate-200 bg-white px-4 text-start text-sm text-slate-900 outline-none transition focus:border-[#2f6db8] focus:ring-2 focus:ring-[#2f6db8]/20"
            @click="open = !open"
        >
            <span v-if="selected" class="flex min-w-0 items-center gap-2">
                <span class="shrink-0 font-semibold">{{ selected.code }}</span>
                <span class="truncate font-normal text-slate-500">{{ selectedSubtitle }}</span>
            </span>
            <span v-else class="font-normal text-slate-400">{{ t('Select airport') }}</span>
            <span class="shrink-0 text-slate-400">▾</span>
        </button>

        <div
            v-if="open"
            class="absolute z-30 mt-1 w-full overflow-hidden rounded-xl border border-slate-200 bg-white shadow-lg"
        >
            <div class="border-b border-slate-100 p-2">
                <input
                    v-model="query"
                    type="search"
                    :placeholder="t('Search IATA, city, name…')"
                    class="h-[42px] w-full rounded-lg border border-slate-200 px-4 text-sm font-normal outline-none focus:border-[#2f6db8]"
                    @keydown.escape.prevent="open = false"
                >
            </div>
            <ul class="max-h-56 overflow-y-auto py-1 font-normal">
                <li v-if="filtered.length === 0" class="px-4 py-2.5 text-xs text-slate-400">
                    {{ t('No airports found') }}
                </li>
                <li
                    v-for="airport in filtered"
                    :key="airport.code"
                >
                    <button
                        type="button"
                        class="flex w-full items-center gap-2 px-4 py-2.5 text-start hover:bg-slate-50"
                        :class="airport.code === model ? 'bg-slate-50' : ''"
                        @click="pick(airport)"
                    >
                        <span class="w-10 shrink-0 font-semibold text-slate-900">{{ airport.code }}</span>
                        <span class="min-w-0 truncate text-sm text-slate-600">
                            {{ airportCity(airport) }}
                            <span v-if="airport.featured" class="text-[#2f6db8]"> · {{ t('featured') }}</span>
                        </span>
                    </button>
                </li>
            </ul>
        </div>
    </div>
</template>
