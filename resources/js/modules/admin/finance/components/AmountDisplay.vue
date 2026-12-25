<script setup>
import { computed } from 'vue';
import { useAdminLocale } from '../../composables/useAdminLocale';
import { usePlatformCurrency } from '../../composables/usePlatformCurrency';

const props = defineProps({
    amount: { type: [Number, String], required: true },
    currency: { type: String, default: null },
});

const { formatMoney } = useAdminLocale();
const { defaultCurrency } = usePlatformCurrency();
const resolvedCurrency = computed(() => props.currency || defaultCurrency.value || 'LYD');

const format = (value) => formatMoney(value, resolvedCurrency.value);
</script>

<template>
    <span class="font-semibold text-slate-950">{{ format(amount) }}</span>
</template>
