<script setup>
import { computed, nextTick, onMounted, ref, watch } from 'vue';
import { useAdminLocale } from '../../composables/useAdminLocale';
import HomeHotelOfferPicker from './HomeHotelOfferPicker.vue';
import HomeSearchBuilderModal from './HomeSearchBuilderModal.vue';

const props = defineProps({
    actionType: { type: String, required: true },
    modelValue: { type: String, default: '' },
    error: { type: String, default: '' },
    airports: { type: Array, default: () => [] },
});

const emit = defineEmits(['update:modelValue', 'hotel-image']);

const { t, isArabic } = useAdminLocale();
const modalOpen = ref(false);

const SEARCH_TYPES = ['search_flights', 'search_hotels', 'search_esim', 'search_insurance'];

const isSearchAction = computed(() => SEARCH_TYPES.includes(props.actionType));
const isHotelOpen = computed(() => props.actionType === 'open_hotel');

const parsedPayload = computed(() => {
    if (!props.modelValue?.trim()) return null;
    try {
        const parsed = JSON.parse(props.modelValue);
        return parsed && typeof parsed === 'object' && !Array.isArray(parsed) ? parsed : null;
    } catch {
        return null;
    }
});

const summaryLines = computed(() => {
    const p = parsedPayload.value;
    if (!p) return [];

    if (props.actionType === 'search_flights') {
        const bits = [];
        if (p.origin || p.destination) bits.push(`${p.origin || '—'} → ${p.destination || '—'}`);
        if (p.trip_type) bits.push(p.trip_type === 'roundTrip' ? t('Round trip') : t('One way'));
        if (p.depart_date) bits.push(String(p.depart_date));
        if (p.adults) bits.push(`${p.adults} ${t('Adults').toLowerCase()}`);
        return bits;
    }
    if (props.actionType === 'search_hotels') {
        const bits = [];
        if (p.city || p.city_ar) bits.push(isArabic.value ? (p.city_ar || p.city) : (p.city || p.city_ar));
        if (p.check_in && p.check_out) bits.push(`${p.check_in} → ${p.check_out}`);
        return bits;
    }
    if (props.actionType === 'search_esim') {
        return p.esimCountry ? [String(p.esimCountry)] : [];
    }
    if (props.actionType === 'search_insurance') {
        const bits = [];
        if (p.destination) bits.push(String(p.destination));
        if (p.start_date || p.end_date) bits.push(`${p.start_date || '—'} → ${p.end_date || '—'}`);
        return bits;
    }
    return [];
});

const openLabel = computed(() => {
    if (props.actionType === 'search_flights') return t('Open flight search builder');
    if (props.actionType === 'search_hotels') return t('Open hotel search builder');
    if (props.actionType === 'search_esim') return t('Open eSIM search builder');
    if (props.actionType === 'search_insurance') return t('Open insurance search builder');
    return t('Open search builder');
});

const openBuilder = async () => {
    await nextTick();
    modalOpen.value = true;
};

watch(
    () => props.actionType,
    (next, prev) => {
        if (prev === undefined || prev === next) return;

        modalOpen.value = false;

        if (SEARCH_TYPES.includes(next) || next === 'open_hotel') {
            emit('update:modelValue', '');
        }

        // Switching into/between search types always opens the smart builder.
        if (SEARCH_TYPES.includes(next)) {
            openBuilder();
        }
    },
);

onMounted(() => {
    // Fresh pick of a search type mounts this editor empty → open the popup immediately.
    // Editing an existing offer with a saved pre-fill stays closed until they tap the button.
    if (isSearchAction.value && !props.modelValue?.trim()) {
        openBuilder();
    }
});
</script>

<template>
    <div class="space-y-3">
        <template v-if="isHotelOpen">
            <HomeHotelOfferPicker
                :model-value="modelValue"
                @update:model-value="emit('update:modelValue', $event)"
                @hotel-image="emit('hotel-image', $event)"
            />
            <p v-if="error" class="text-sm text-rose-600">{{ error }}</p>
        </template>

        <template v-else-if="isSearchAction">
            <div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
                <div class="border-b border-slate-100 bg-slate-50 px-4 py-3">
                    <p class="text-sm font-semibold text-slate-950">{{ t('Smart search pre-fill') }}</p>
                    <p class="mt-1 text-xs text-slate-600">
                        {{ t('A popup builder opens so you can pick routes, cities, or countries without typing technical fields.') }}
                    </p>
                </div>
                <div class="space-y-3 p-4">
                    <div
                        v-if="summaryLines.length"
                        class="rounded-xl border border-emerald-200 bg-emerald-50 px-3 py-2.5 text-sm text-emerald-900"
                    >
                        <p class="text-xs font-semibold text-emerald-700">{{ t('Selected') }}</p>
                        <p class="mt-1">{{ summaryLines.join(' · ') }}</p>
                    </div>
                    <p v-else class="text-sm text-slate-500">
                        {{ t('No pre-fill yet — the app will open an empty search screen.') }}
                    </p>
                    <button
                        type="button"
                        class="w-full rounded-xl bg-[#2f6db8] px-4 py-3 text-sm font-semibold text-white transition hover:bg-[#255991]"
                        @click="modalOpen = true"
                    >
                        {{ openLabel }}
                    </button>
                </div>
            </div>
            <p v-if="error" class="text-sm text-rose-600">{{ error }}</p>

            <HomeSearchBuilderModal
                v-model:open="modalOpen"
                :action-type="actionType"
                :model-value="modelValue"
                :airports="airports"
                @update:model-value="emit('update:modelValue', $event)"
            />
        </template>
    </div>
</template>
