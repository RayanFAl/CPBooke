<script setup>
import AdminLayout from '../../layouts/AdminLayout.vue';
import AdminDrawer from '../../components/AdminDrawer.vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { computed, reactive, ref, watch } from 'vue';
import { useAdminLocale } from '../../composables/useAdminLocale';

const props = defineProps({
    settlement: { type: Object, required: true },
    items: { type: Object, required: true },
    attachments: { type: Array, default: () => [] },
    invoice_imports: { type: Array, default: () => [] },
    filters: { type: Object, required: true },
    can_manage: { type: Boolean, default: false },
    can_reopen: { type: Boolean, default: false },
    item_statuses: { type: Array, default: () => [] },
    resolution_reasons: { type: Object, default: () => ({}) },
    provider_api_wallets: {
        type: Object,
        default: () => ({
            available: false,
            error: null,
            wallet_count: 0,
            wallets: [],
            fetched_at: null,
        }),
    },
});

const { locale, t, backArrow, forwardArrow, settlementStatusLabel, settlementItemStatusLabel, paginationLabel, formatMoney } = useAdminLocale();

const resolvingId = ref(null);
const resolvingItem = ref(null);
const expandedItemId = ref(null);
const secondaryTab = ref('attachments');

const filterForm = reactive({
    item_status: props.filters.item_status ?? '',
});

const invoiceForm = useForm({
    csv_text: '',
    invoice_file: null,
    attachment: null,
});
const invoiceFileName = ref('');

const attachmentForm = useForm({
    file: null,
});
const attachmentFileName = ref('');

const resolveForm = useForm({
    resolution: 'accept_variance',
    reason: 'extra_supplier_fee',
    resolution_note: '',
    amount: '',
    booking_reference: '',
    order_id: '',
    supplier_invoice_cost: '',
    drop_invoice_line: false,
});

const reopenForm = useForm({
    reason: '',
});

const reasonOptions = computed(() => Object.entries(props.resolution_reasons)
    .filter(([, config]) => config.resolution === resolveForm.resolution)
    .map(([value, config]) => ({ value, posts: config.posts_ledger })));

const canMutate = computed(() => props.can_manage && props.settlement.can_mutate);
const canClose = computed(() => props.can_manage
    && ['open', 'approved', 'reopened'].includes(props.settlement.status)
    && Number(props.settlement.review_count) === 0
    && Number(props.settlement.pending_approvals) === 0);
const canApprove = computed(() => props.can_manage
    && props.settlement.status === 'open'
    && Number(props.settlement.review_count) === 0
    && Number(props.settlement.pending_approvals) === 0);

const reviewItems = computed(() => (props.items.data ?? []).filter((item) => item.needs_review && !item.pending_approval_id));

const defaultStage = computed(() => {
    if (props.settlement.status === 'closed' || canClose.value || props.settlement.status === 'approved') {
        return 'approve';
    }

    if (Number(props.settlement.review_count) > 0) {
        return 'resolve';
    }

    if (Number(props.settlement.supplier_invoice_total) > 0 || props.invoice_imports.length > 0) {
        return 'review';
    }

    return 'import';
});

const activeStage = ref(defaultStage.value);

watch(defaultStage, (stage) => {
    if (!['import', 'review', 'resolve', 'approve'].includes(activeStage.value)) {
        activeStage.value = stage;
    }
});

const stages = computed(() => [
    { id: 'import', label: t('Import'), hint: t('Upload supplier invoice') },
    { id: 'review', label: t('Review'), hint: t('Compare line items') },
    { id: 'resolve', label: t('Resolve'), hint: t('Fix discrepancies'), count: Number(props.settlement.review_count) || 0 },
    { id: 'approve', label: t('Approve'), hint: t('Approve and close') },
]);

const overviewMetrics = computed(() => [
    {
        key: 'total',
        label: t('Booke cost'),
        value: formatMoney(props.settlement.expected_cost, props.settlement.currency),
    },
    {
        key: 'matched',
        label: t('Matched'),
        value: props.settlement.matched_count ?? 0,
    },
    {
        key: 'review',
        label: t('Need review'),
        value: props.settlement.review_count ?? 0,
    },
    {
        key: 'difference',
        label: t('Difference'),
        value: formatMoney(props.settlement.difference, props.settlement.currency),
        emphasize: Number(props.settlement.difference) !== 0,
    },
]);

const primaryAction = computed(() => {
    if (canApprove.value) {
        return { label: t('Approve period'), run: approvePeriod, tone: 'primary' };
    }

    if (canClose.value) {
        return { label: t('Close period'), run: closePeriod, tone: 'primary' };
    }

    if (canMutate.value && Number(props.settlement.review_count) > 0) {
        return {
            label: t('Resolve discrepancies'),
            run: () => { activeStage.value = 'resolve'; },
            tone: 'secondary',
        };
    }

    if (canMutate.value) {
        return {
            label: t('Import invoice'),
            run: () => { activeStage.value = 'import'; },
            tone: 'secondary',
        };
    }

    return null;
});

const statusBadgeClass = computed(() => {
    const status = String(props.settlement.status || '').toLowerCase();

    if (status === 'closed' || status === 'approved') {
        return 'bg-emerald-50 text-emerald-700 ring-emerald-200';
    }

    if (status === 'reopened') {
        return 'bg-amber-50 text-amber-800 ring-amber-200';
    }

    return 'bg-slate-100 text-slate-700 ring-slate-200';
});

const changeStage = (stageId) => {
    activeStage.value = stageId;
};

const applyItemFilter = () => {
    router.get(route('admin.settlements.show', props.settlement.id), {
        ...(filterForm.item_status ? { item_status: filterForm.item_status } : {}),
    }, { preserveState: true, preserveScroll: true, replace: true });
};

const importInvoice = () => {
    invoiceForm.transform((data) => {
        const payload = { csv_text: data.csv_text };

        if (data.invoice_file) {
            payload.invoice_file = data.invoice_file;
        }

        if (data.attachment) {
            payload.attachment = data.attachment;
        }

        return payload;
    }).post(route('admin.settlements.import-invoice', props.settlement.id), {
        preserveScroll: true,
        forceFormData: true,
        onSuccess: () => {
            activeStage.value = 'review';
        },
    });
};

const uploadAttachment = () => {
    attachmentForm.post(route('admin.settlements.attachments.store', props.settlement.id), {
        preserveScroll: true,
        forceFormData: true,
        onSuccess: () => attachmentForm.reset(),
    });
};

const compare = () => {
    router.post(route('admin.settlements.compare', props.settlement.id), {}, {
        preserveScroll: true,
        onSuccess: () => {
            activeStage.value = 'review';
        },
    });
};

const approvePeriod = () => {
    router.post(route('admin.settlements.approve', props.settlement.id), {}, { preserveScroll: true });
};

const closePeriod = () => {
    router.post(route('admin.settlements.close', props.settlement.id), {}, { preserveScroll: true });
};

const reopenPeriod = () => {
    reopenForm.post(route('admin.settlements.reopen', props.settlement.id), { preserveScroll: true });
};

const openResolve = (item) => {
    resolvingId.value = item.id;
    resolvingItem.value = item;
    resolveForm.reset();
    resolveForm.clearErrors();
    resolveForm.resolution = 'accept_variance';
    resolveForm.reason = 'extra_supplier_fee';
    resolveForm.amount = item.difference ?? '';
    resolveForm.booking_reference = item.booking_reference ?? '';
    resolveForm.order_id = item.order_id ?? '';
    activeStage.value = 'resolve';
};

const closeResolveDrawer = () => {
    resolvingId.value = null;
    resolvingItem.value = null;
    resolveForm.reset();
    resolveForm.clearErrors();
};

const submitResolve = () => {
    if (!resolvingId.value) {
        return;
    }

    resolveForm.post(route('admin.settlements.items.resolve', [props.settlement.id, resolvingId.value]), {
        preserveScroll: true,
        onSuccess: () => {
            closeResolveDrawer();
        },
    });
};

const toggleExpanded = (itemId) => {
    expandedItemId.value = expandedItemId.value === itemId ? null : itemId;
};


const formatFetchedAt = (value) => {
    if (!value) {
        return '—';
    }

    return new Intl.DateTimeFormat(locale.value, {
        dateStyle: 'medium',
        timeStyle: 'short',
    }).format(new Date(value));
};

const itemStatusClass = (status) => {
    const normalized = String(status || '').toLowerCase();

    if (normalized.includes('match') || normalized.includes('resolved') || normalized === 'ok') {
        return 'bg-emerald-50 text-emerald-700 ring-emerald-200';
    }

    if (normalized.includes('review') || normalized.includes('variance') || normalized.includes('pending')) {
        return 'bg-amber-50 text-amber-800 ring-amber-200';
    }

    return 'bg-slate-100 text-slate-700 ring-slate-200';
};
</script>

<template>
    <Head :title="`${t('Settlement')} #${settlement.id}`" />

    <AdminLayout
        :title="`${t('Settlement')} #${settlement.id}`"
        :description="`${settlement.provider_name} · ${settlement.period_start} ${forwardArrow} ${settlement.period_end}`"
    >
        <section class="space-y-4">
            <div class="rounded-2xl border border-slate-200 bg-white shadow-sm">
                <div class="flex flex-col gap-4 border-b border-slate-200 px-4 py-4 sm:px-5 lg:flex-row lg:items-start lg:justify-between">
                    <div class="min-w-0">
                        <Link
                            :href="route('admin.settlements.index')"
                            class="text-sm font-medium text-[#2f6db8] hover:text-[#255991]"
                        >
                            {{ backArrow }} {{ t('Settlements') }}
                        </Link>

                        <div class="mt-3 flex flex-wrap items-center gap-2">
                            <p class="text-xs font-semibold text-[#2f6db8]">
                                {{ settlement.provider_name }}
                            </p>
                            <span
                                class="inline-flex rounded-lg px-2 py-1 text-xs font-medium ring-1 ring-inset"
                                :class="statusBadgeClass"
                            >
                                {{ settlementStatusLabel(settlement.status) }}
                            </span>
                        </div>

                        <p class="mt-2 text-sm text-slate-600">
                            {{ settlement.period_start }} {{ forwardArrow }} {{ settlement.period_end }}
                            · {{ settlement.orders_count }} {{ t('orders') }}
                        </p>
                    </div>

                    <div class="flex flex-wrap items-center gap-2">
                        <a
                            v-if="settlement.print_url"
                            :href="settlement.print_url"
                            target="_blank"
                            rel="noopener"
                            class="rounded-xl border border-slate-200 px-3.5 py-2 text-sm font-medium text-slate-700 transition hover:bg-slate-50"
                        >
                            {{ t('Print report') }}
                        </a>
                        <a
                            v-if="settlement.export_csv_url"
                            :href="settlement.export_csv_url"
                            class="rounded-xl border border-slate-200 px-3.5 py-2 text-sm font-medium text-slate-700 transition hover:bg-slate-50"
                        >
                            {{ t('Export CSV') }}
                        </a>
                        <button
                            v-if="primaryAction"
                            type="button"
                            class="rounded-xl px-3.5 py-2 text-sm font-medium transition"
                            :class="primaryAction.tone === 'primary'
                                ? 'bg-[#2f6db8] text-white hover:bg-[#255991]'
                                : 'border border-slate-200 bg-white text-slate-700 hover:bg-slate-50'"
                            @click="primaryAction.run"
                        >
                            {{ primaryAction.label }}
                        </button>
                    </div>
                </div>

                <div class="grid gap-3 border-b border-slate-200 px-4 py-4 sm:grid-cols-2 sm:px-5 lg:grid-cols-4">
                    <div
                        v-for="metric in overviewMetrics"
                        :key="metric.key"
                        class="rounded-xl border border-slate-200 bg-slate-50/70 px-3.5 py-3"
                    >
                        <p class="text-xs font-medium text-slate-500">{{ metric.label }}</p>
                        <p
                            class="mt-1 text-lg font-semibold tabular-nums"
                            :class="metric.emphasize ? 'text-amber-700' : 'text-slate-950'"
                        >
                            {{ metric.value }}
                        </p>
                    </div>
                </div>

                <div class="px-3 py-3 sm:px-4">
                    <nav class="flex gap-1 overflow-x-auto" aria-label="Settlement workflow">
                        <button
                            v-for="stage in stages"
                            :key="stage.id"
                            type="button"
                            class="inline-flex shrink-0 items-center gap-2 rounded-xl px-3.5 py-2 text-sm font-medium transition"
                            :class="activeStage === stage.id
                                ? 'bg-[#2f6db8] text-white shadow-sm'
                                : 'bg-slate-50 text-slate-600 hover:bg-slate-100'"
                            :aria-current="activeStage === stage.id ? 'page' : undefined"
                            @click="changeStage(stage.id)"
                        >
                            <span>{{ stage.label }}</span>
                            <span
                                v-if="stage.count"
                                class="rounded-full px-1.5 py-0.5 text-[11px] font-semibold"
                                :class="activeStage === stage.id ? 'bg-white/15 text-white' : 'bg-amber-100 text-amber-800'"
                            >
                                {{ stage.count }}
                            </span>
                        </button>
                    </nav>
                </div>
            </div>

            <!-- Import -->
            <div v-show="activeStage === 'import'" class="space-y-4">
                <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:p-5">
                    <div class="flex flex-col gap-2 sm:flex-row sm:items-start sm:justify-between">
                        <div>
                            <h2 class="text-base font-semibold text-slate-950">{{ t('Import invoice') }}</h2>
                            <p class="mt-1 text-sm text-slate-600">
                                {{ t('Paste CSV or upload CSV/XLSX: booking_reference,amount') }}
                            </p>
                        </div>
                        <button
                            v-if="canMutate"
                            type="button"
                            class="rounded-xl border border-slate-200 px-3.5 py-2 text-sm font-medium text-slate-700 transition hover:bg-slate-50"
                            @click="compare"
                        >
                            {{ t('Re-compare') }}
                        </button>
                    </div>

                    <form
                        v-if="canMutate"
                        class="mt-4 space-y-3"
                        @submit.prevent="importInvoice"
                    >
                        <textarea
                            v-model="invoiceForm.csv_text"
                            rows="5"
                            class="w-full rounded-xl border border-slate-200 px-3.5 py-3 font-mono text-sm outline-none transition focus:border-[#2f6db8]"
                            dir="ltr"
                            placeholder="BK-1001,531.00&#10;BK-1002,420.50"
                        />
                        <label class="block space-y-1.5 text-sm font-medium text-slate-700">
                            <span>{{ t('Invoice file') }}</span>
                            <span class="flex cursor-pointer items-center justify-between gap-3 rounded-xl border border-dashed border-slate-300 bg-slate-50 px-4 py-4 text-sm">
                                <span class="truncate text-slate-600">{{ invoiceFileName || t('No file chosen') }}</span>
                                <span class="shrink-0 rounded-lg bg-white px-3 py-1.5 font-medium text-[#2f6db8] ring-1 ring-slate-200">{{ t('Choose file') }}</span>
                                <input
                                    type="file"
                                    accept=".csv,.txt,.xlsx,.xlsm"
                                    class="sr-only"
                                    @change="invoiceForm.invoice_file = $event.target.files[0]; invoiceFileName = $event.target.files[0]?.name ?? ''"
                                >
                            </span>
                        </label>
                        <div class="flex flex-wrap gap-2">
                            <button
                                type="submit"
                                class="rounded-xl bg-[#2f6db8] px-4 py-2.5 text-sm font-medium text-white transition hover:bg-[#255991] disabled:opacity-60"
                                :disabled="invoiceForm.processing"
                            >
                                {{ invoiceForm.processing ? t('Importing…') : t('Import & compare') }}
                            </button>
                        </div>
                        <p v-if="invoiceForm.errors.csv_text" class="text-sm text-rose-600">{{ invoiceForm.errors.csv_text }}</p>
                        <p v-if="invoiceForm.errors.invoice_file" class="text-sm text-rose-600">{{ invoiceForm.errors.invoice_file }}</p>
                    </form>

                    <p v-else class="mt-4 rounded-xl border border-slate-200 bg-slate-50 px-4 py-3 text-sm text-slate-600">
                        {{ t('This settlement period is locked for import changes.') }}
                    </p>
                </div>

                <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:p-5">
                    <h3 class="text-sm font-semibold text-slate-950">{{ t('Invoice history') }}</h3>
                    <ul class="mt-3 divide-y divide-slate-100 text-sm text-slate-600">
                        <li
                            v-for="item in invoice_imports"
                            :key="item.id"
                            class="flex flex-wrap items-center justify-between gap-2 py-2.5"
                        >
                            <span>#{{ item.sequence }} · {{ item.row_count }} {{ t('rows') }}</span>
                            <span v-if="item.is_active" class="rounded-lg bg-[#2f6db8]/10 px-2 py-0.5 text-xs font-medium text-[#255991]">
                                {{ t('Active') }}
                            </span>
                        </li>
                        <li v-if="invoice_imports.length === 0" class="py-6 text-center text-slate-500">
                            {{ t('No invoice imports yet.') }}
                        </li>
                    </ul>
                </div>
            </div>

            <!-- Review -->
            <div v-show="activeStage === 'review'" class="space-y-4">
                <div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
                    <div class="flex flex-col gap-3 border-b border-slate-200 px-4 py-4 sm:flex-row sm:items-center sm:justify-between sm:px-5">
                        <div>
                            <h2 class="text-base font-semibold text-slate-950">{{ t('Line items') }}</h2>
                            <p class="mt-1 text-sm text-slate-500">
                                {{ t('Invoice amount') }}: {{ settlement.supplier_invoice_total ? formatMoney(settlement.supplier_invoice_total, settlement.currency) : '—' }}
                            </p>
                        </div>
                        <form class="flex flex-wrap gap-2" @submit.prevent="applyItemFilter">
                            <select
                                v-model="filterForm.item_status"
                                class="rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm outline-none focus:border-[#2f6db8]"
                            >
                                <option value="">{{ t('All item statuses') }}</option>
                                <option v-for="status in item_statuses" :key="status" :value="status">
                                    {{ settlementItemStatusLabel(status) }}
                                </option>
                            </select>
                            <button
                                type="submit"
                                class="rounded-xl bg-[#2f6db8] px-3.5 py-2 text-sm font-medium text-white transition hover:bg-[#255991]"
                            >
                                {{ t('Filter') }}
                            </button>
                        </form>
                    </div>

                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-slate-200 text-sm">
                            <thead class="bg-slate-50 text-start text-xs font-semibold text-slate-500">
                                <tr>
                                    <th class="px-4 py-3">{{ t('Booking') }}</th>
                                    <th class="px-4 py-3">{{ t('Booke cost') }}</th>
                                    <th class="px-4 py-3">{{ t('Invoice amount') }}</th>
                                    <th class="px-4 py-3">{{ t('Difference') }}</th>
                                    <th class="px-4 py-3">{{ t('Status') }}</th>
                                    <th class="px-4 py-3">{{ t('Actions') }}</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <template v-for="item in items.data" :key="item.id">
                                    <tr class="align-top transition hover:bg-slate-50/80">
                                        <td class="px-4 py-3.5">
                                            <button
                                                type="button"
                                                class="text-start font-medium text-slate-900 hover:text-[#2f6db8]"
                                                @click="toggleExpanded(item.id)"
                                            >
                                                {{ item.booking_reference || '—' }}
                                            </button>
                                        </td>
                                        <td class="px-4 py-3.5 tabular-nums">{{ (item.supplier_cost ?? item.wallet_debit) != null && (item.supplier_cost ?? item.wallet_debit) !== '' ? formatMoney(item.supplier_cost ?? item.wallet_debit, settlement.currency) : '—' }}</td>
                                        <td class="px-4 py-3.5 tabular-nums">{{ item.supplier_invoice_cost ? formatMoney(item.supplier_invoice_cost, settlement.currency) : '—' }}</td>
                                        <td
                                            class="px-4 py-3.5 tabular-nums"
                                            :class="Number(item.difference) !== 0 ? 'font-medium text-amber-700' : ''"
                                        >
                                            {{ formatMoney(item.difference, settlement.currency) }}
                                        </td>
                                        <td class="px-4 py-3.5">
                                            <span
                                                class="inline-flex rounded-lg px-2 py-1 text-xs font-medium ring-1 ring-inset"
                                                :class="itemStatusClass(item.status)"
                                            >
                                                {{ settlementItemStatusLabel(item.status) }}
                                            </span>
                                        </td>
                                        <td class="px-4 py-3.5">
                                            <button
                                                v-if="canMutate && item.needs_review && !item.pending_approval_id"
                                                type="button"
                                                class="text-xs font-semibold text-[#2f6db8] hover:text-[#255991]"
                                                @click="openResolve(item)"
                                            >
                                                {{ t('Resolve') }}
                                            </button>
                                            <span v-else class="text-xs text-slate-400">—</span>
                                        </td>
                                    </tr>
                                    <tr v-if="expandedItemId === item.id" class="bg-slate-50/80">
                                        <td colspan="6" class="px-4 py-3 text-sm text-slate-600">
                                            <div class="grid gap-2 sm:grid-cols-2 lg:grid-cols-4">
                                                <p><span class="text-slate-400">{{ t('Order') }}:</span> {{ item.order_id || '—' }}</p>
                                                <p><span class="text-slate-400">{{ t('External ID') }}:</span> {{ item.external_booking_id || '—' }}</p>
                                                <p><span class="text-slate-400">{{ t('Resolution') }}:</span> {{ item.resolution_type || '—' }}</p>
                                                <p><span class="text-slate-400">{{ t('Note') }}:</span> {{ item.resolution_note || '—' }}</p>
                                            </div>
                                        </td>
                                    </tr>
                                </template>
                                <tr v-if="items.data.length === 0">
                                    <td colspan="6" class="px-4 py-10 text-center text-slate-500">
                                        {{ t('No settlement items.') }}
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <div
                        v-if="items.links?.length"
                        class="flex flex-wrap gap-2 border-t border-slate-200 px-4 py-3"
                    >
                        <component
                            :is="link.url ? Link : 'span'"
                            v-for="link in items.links"
                            :key="`${link.label}-${link.url}`"
                            :href="link.url"
                            class="rounded-xl px-3 py-2 text-sm font-medium transition"
                            :class="link.active ? 'bg-[#2f6db8] text-white' : 'border border-slate-200 text-slate-600 hover:bg-slate-50'"
                            v-html="paginationLabel(link.label)"
                        />
                    </div>
                </div>
            </div>

            <!-- Resolve -->
            <div v-show="activeStage === 'resolve'" class="space-y-4">
                <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:p-5">
                    <h2 class="text-base font-semibold text-slate-950">{{ t('Resolve discrepancies') }}</h2>
                    <p class="mt-1 text-sm text-slate-600">
                        {{ settlement.review_count }} {{ t('Need review') }}
                        · {{ t('Open a line item to resolve in the side panel.') }}
                    </p>
                </div>

                <div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
                    <ul v-if="reviewItems.length" class="divide-y divide-slate-100">
                        <li
                            v-for="item in reviewItems"
                            :key="`review-${item.id}`"
                            class="flex flex-col gap-3 px-4 py-4 sm:flex-row sm:items-center sm:justify-between"
                        >
                            <div class="min-w-0">
                                <p class="font-medium text-slate-950">{{ item.booking_reference || `Item #${item.id}` }}</p>
                                <p class="mt-1 text-sm text-slate-500">
                                    {{ t('Difference') }}: {{ formatMoney(item.difference, settlement.currency) }}
                                    · {{ settlementItemStatusLabel(item.status) }}
                                </p>
                            </div>
                            <button
                                v-if="canMutate"
                                type="button"
                                class="rounded-xl bg-[#2f6db8] px-3.5 py-2 text-sm font-medium text-white transition hover:bg-[#255991]"
                                @click="openResolve(item)"
                            >
                                {{ t('Resolve') }}
                            </button>
                        </li>
                    </ul>
                    <p v-else class="px-4 py-10 text-center text-sm text-slate-500">
                        {{ t('No discrepancies need resolution right now.') }}
                    </p>
                </div>
            </div>

            <!-- Approve -->
            <div v-show="activeStage === 'approve'" class="space-y-4">
                <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:p-5">
                    <h2 class="text-base font-semibold text-slate-950">{{ t('Approve & close') }}</h2>
                    <p class="mt-1 text-sm text-slate-600">
                        {{ t('Confirm the settlement period after all discrepancies are resolved.') }}
                    </p>

                    <dl class="mt-4 grid gap-3 sm:grid-cols-3">
                        <div class="rounded-xl border border-slate-200 bg-slate-50/70 px-3.5 py-3">
                            <dt class="text-xs text-slate-500">{{ t('Booke cost') }}</dt>
                            <dd class="mt-1 font-semibold text-slate-950">{{ formatMoney(settlement.expected_cost, settlement.currency) }}</dd>
                        </div>
                        <div class="rounded-xl border border-slate-200 bg-slate-50/70 px-3.5 py-3">
                            <dt class="text-xs text-slate-500">{{ t('Invoice amount') }}</dt>
                            <dd class="mt-1 font-semibold text-slate-950">{{ settlement.supplier_invoice_total ? formatMoney(settlement.supplier_invoice_total, settlement.currency) : '—' }}</dd>
                        </div>
                        <div class="rounded-xl border border-slate-200 bg-slate-50/70 px-3.5 py-3">
                            <dt class="text-xs text-slate-500">{{ t('Difference') }}</dt>
                            <dd
                                class="mt-1 font-semibold"
                                :class="Number(settlement.difference) !== 0 ? 'text-amber-700' : 'text-slate-950'"
                            >
                                {{ formatMoney(settlement.difference, settlement.currency) }}
                            </dd>
                        </div>
                    </dl>

                    <div class="mt-5 flex flex-wrap gap-2">
                        <button
                            v-if="canApprove"
                            type="button"
                            class="rounded-xl bg-[#2f6db8] px-4 py-2.5 text-sm font-medium text-white transition hover:bg-[#255991]"
                            @click="approvePeriod"
                        >
                            {{ t('Approve period') }}
                        </button>
                        <button
                            v-if="canClose"
                            type="button"
                            class="rounded-xl bg-[#2f6db8] px-4 py-2.5 text-sm font-medium text-white transition hover:bg-[#255991]"
                            @click="closePeriod"
                        >
                            {{ t('Close period') }}
                        </button>
                        <p
                            v-if="!canApprove && !canClose"
                            class="rounded-xl border border-slate-200 bg-slate-50 px-4 py-3 text-sm text-slate-600"
                        >
                            <span v-if="Number(settlement.review_count) > 0">
                                {{ t('Resolve remaining discrepancies before approval.') }}
                            </span>
                            <span v-else-if="Number(settlement.pending_approvals) > 0">
                                {{ t('Waiting on pending adjustment approvals.') }}
                            </span>
                            <span v-else>
                                {{ settlementStatusLabel(settlement.status) }}
                            </span>
                        </p>
                    </div>

                    <div
                        v-if="settlement.close_snapshot"
                        class="mt-5 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-900"
                    >
                        <p class="font-semibold">{{ t('Close snapshot') }}</p>
                        <p class="mt-1">
                            {{ settlement.close_snapshot.expected_total }}
                            · {{ settlement.close_snapshot.invoice_total }}
                            · {{ settlement.close_snapshot.variance_total }}
                        </p>
                    </div>
                </div>

                <form
                    v-if="can_reopen && settlement.status === 'closed'"
                    class="rounded-2xl border border-amber-200 bg-amber-50/60 p-4 shadow-sm sm:p-5"
                    @submit.prevent="reopenPeriod"
                >
                    <h3 class="text-sm font-semibold text-amber-950">{{ t('Reopen period') }}</h3>
                    <textarea
                        v-model="reopenForm.reason"
                        rows="2"
                        class="mt-3 w-full rounded-xl border border-amber-200 bg-white px-3 py-2 text-sm outline-none focus:border-amber-400"
                        :placeholder="t('Reason')"
                        required
                    />
                    <button
                        type="submit"
                        class="mt-3 rounded-xl bg-amber-700 px-4 py-2 text-sm font-medium text-white transition hover:bg-amber-800"
                        :disabled="reopenForm.processing"
                    >
                        {{ t('Reopen') }}
                    </button>
                </form>
            </div>

            <!-- Secondary: Attachments / API wallets -->
            <div class="rounded-2xl border border-slate-200 bg-white shadow-sm">
                <div class="border-b border-slate-200 px-3 py-3 sm:px-4">
                    <nav class="flex gap-1 overflow-x-auto">
                        <button
                            type="button"
                            class="inline-flex shrink-0 rounded-xl px-3.5 py-2 text-sm font-medium transition"
                            :class="secondaryTab === 'attachments'
                                ? 'bg-[#2f6db8] text-white'
                                : 'bg-slate-50 text-slate-600 hover:bg-slate-100'"
                            @click="secondaryTab = 'attachments'"
                        >
                            {{ t('Attachments') }}
                        </button>
                        <button
                            type="button"
                            class="inline-flex shrink-0 rounded-xl px-3.5 py-2 text-sm font-medium transition"
                            :class="secondaryTab === 'wallets'
                                ? 'bg-[#2f6db8] text-white'
                                : 'bg-slate-50 text-slate-600 hover:bg-slate-100'"
                            @click="secondaryTab = 'wallets'"
                        >
                            {{ t('API Wallets') }}
                        </button>
                    </nav>
                </div>

                <div v-show="secondaryTab === 'attachments'" class="p-4 sm:p-5">
                    <ul class="space-y-2 text-sm">
                        <li v-for="file in attachments" :key="file.id">
                            <a
                                :href="route('admin.settlements.attachments.download', [settlement.id, file.id])"
                                class="font-medium text-[#2f6db8] hover:text-[#255991]"
                            >
                                {{ file.original_name }}
                            </a>
                        </li>
                        <li v-if="attachments.length === 0" class="py-4 text-center text-slate-500">
                            {{ t('No attachments yet.') }}
                        </li>
                    </ul>

                    <form
                        v-if="canMutate"
                        class="mt-4 flex flex-col gap-2 sm:flex-row sm:items-center"
                        @submit.prevent="uploadAttachment"
                    >
                        <label class="flex min-w-0 flex-1 cursor-pointer items-center justify-between gap-3 rounded-xl border border-dashed border-slate-300 bg-slate-50 px-4 py-3 text-sm">
                            <span class="truncate text-slate-600">{{ attachmentFileName || t('No file chosen') }}</span>
                            <span class="shrink-0 rounded-lg bg-white px-3 py-1.5 font-medium text-[#2f6db8] ring-1 ring-slate-200">{{ t('Choose file') }}</span>
                            <input
                                type="file"
                                accept=".csv,.txt,.xlsx,.xlsm,.pdf"
                                class="sr-only"
                                @change="attachmentForm.file = $event.target.files[0]; attachmentFileName = $event.target.files[0]?.name ?? ''"
                            >
                        </label>
                        <button
                            type="submit"
                            class="rounded-xl border border-slate-200 px-3.5 py-2 text-sm font-medium text-slate-700 transition hover:bg-slate-50 disabled:opacity-60"
                            :disabled="attachmentForm.processing || !attachmentForm.file"
                        >
                            {{ t('Upload attachment') }}
                        </button>
                    </form>
                </div>

                <div v-show="secondaryTab === 'wallets'" class="p-4 sm:p-5">
                    <div class="flex flex-col gap-2 sm:flex-row sm:items-start sm:justify-between">
                        <div>
                            <h3 class="text-sm font-semibold text-slate-950">{{ t('Supplier portal balance (reference)') }}</h3>
                            <p class="mt-1 text-xs text-slate-500">{{ t('For settlement comparison only — not stored in Booke.') }}</p>
                        </div>
                        <p v-if="provider_api_wallets.fetched_at" class="text-xs text-slate-500">
                            {{ t('Fetched at') }}: {{ formatFetchedAt(provider_api_wallets.fetched_at) }}
                        </p>
                    </div>

                    <p v-if="provider_api_wallets.error" class="mt-3 text-sm text-rose-700">
                        {{ t(provider_api_wallets.error) }}
                    </p>
                    <p
                        v-else-if="provider_api_wallets.available && provider_api_wallets.wallet_count === 0"
                        class="mt-3 rounded-xl border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm text-emerald-900"
                    >
                        {{ t('Connected to supplier portal. Atom returned 0 wallets for this tenant.') }}
                    </p>
                    <p v-else-if="provider_api_wallets.wallet_count === 0" class="mt-3 text-sm text-slate-500">
                        {{ t('No provider wallets returned by the API.') }}
                    </p>
                    <div v-else class="mt-3 flex flex-wrap gap-3">
                        <div
                            v-for="wallet in provider_api_wallets.wallets"
                            :key="wallet.currency"
                            class="rounded-xl border border-slate-200 bg-slate-50 px-4 py-3"
                        >
                            <p class="text-xs text-slate-500">{{ wallet.currency }}</p>
                            <p class="text-lg font-semibold text-slate-950">{{ formatMoney(wallet.balance, wallet.currency) }}</p>
                        </div>
                        <p class="self-center text-xs text-slate-500">
                            {{ provider_api_wallets.wallet_count }}
                            {{ provider_api_wallets.wallet_count === 1 ? t('wallet') : t('wallets') }}
                        </p>
                    </div>
                </div>
            </div>
        </section>

        <AdminDrawer
            :show="Boolean(resolvingId)"
            :title="t('Resolve item')"
            :subtitle="resolvingItem?.booking_reference || t('Settlement item')"
            size="lg"
            @close="closeResolveDrawer"
        >
            <form class="space-y-4" @submit.prevent="submitResolve">
                <div v-if="resolvingItem" class="rounded-xl border border-slate-200 bg-slate-50 px-3.5 py-3 text-sm text-slate-600">
                    <p>{{ t('Difference') }}: <span class="font-semibold text-slate-950">{{ formatMoney(resolvingItem.difference, settlement.currency) }}</span></p>
                    <p class="mt-1">{{ t('Status') }}: {{ settlementItemStatusLabel(resolvingItem.status) }}</p>
                </div>

                <div class="flex flex-wrap gap-2">
                    <button
                        type="button"
                        class="rounded-xl px-3.5 py-2 text-sm font-medium transition"
                        :class="resolveForm.resolution === 'accept_variance'
                            ? 'bg-[#255991] text-white'
                            : 'border border-slate-200 bg-white text-slate-700'"
                        @click="resolveForm.resolution = 'accept_variance'"
                    >
                        {{ t('Accept difference') }}
                    </button>
                    <button
                        type="button"
                        class="rounded-xl px-3.5 py-2 text-sm font-medium transition"
                        :class="resolveForm.resolution === 'correct_data'
                            ? 'bg-[#255991] text-white'
                            : 'border border-slate-200 bg-white text-slate-700'"
                        @click="resolveForm.resolution = 'correct_data'"
                    >
                        {{ t('Fix invoice line') }}
                    </button>
                </div>

                <input
                    v-if="resolveForm.resolution === 'accept_variance'"
                    v-model="resolveForm.amount"
                    type="number"
                    step="0.01"
                    class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm outline-none focus:border-[#2f6db8]"
                    :placeholder="t('Adjustment amount')"
                >

                <template v-if="resolveForm.resolution === 'correct_data'">
                    <input
                        v-model="resolveForm.booking_reference"
                        class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm outline-none focus:border-[#2f6db8]"
                        :placeholder="t('Booking reference')"
                    >
                    <input
                        v-model="resolveForm.supplier_invoice_cost"
                        type="number"
                        step="0.01"
                        class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm outline-none focus:border-[#2f6db8]"
                        :placeholder="t('Invoice amount')"
                    >
                </template>

                <textarea
                    v-model="resolveForm.resolution_note"
                    rows="3"
                    class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm outline-none focus:border-[#2f6db8]"
                    :placeholder="t('Explain how this variance was handled')"
                />

                <details>
                    <summary class="cursor-pointer text-xs font-medium text-[#255991]">{{ t('More resolution options') }}</summary>
                    <select
                        v-model="resolveForm.reason"
                        class="mt-2 w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm outline-none focus:border-[#2f6db8]"
                    >
                        <option v-for="reason in reasonOptions" :key="reason.value" :value="reason.value">
                            {{ settlementItemStatusLabel(reason.value) }}
                        </option>
                    </select>
                </details>

                <p v-for="(error, key) in resolveForm.errors" :key="key" class="text-sm text-rose-600">
                    {{ error }}
                </p>
            </form>

            <template #footer>
                <div class="flex flex-wrap justify-end gap-2">
                    <button
                        type="button"
                        class="rounded-xl border border-slate-200 px-4 py-2 text-sm font-medium text-slate-700 transition hover:bg-slate-50"
                        @click="closeResolveDrawer"
                    >
                        {{ t('Cancel') }}
                    </button>
                    <button
                        type="button"
                        class="rounded-xl bg-[#2f6db8] px-4 py-2 text-sm font-medium text-white transition hover:bg-[#255991] disabled:opacity-60"
                        :disabled="resolveForm.processing"
                        @click="submitResolve"
                    >
                        {{ resolveForm.processing ? t('Saving…') : t('Confirm resolve') }}
                    </button>
                </div>
            </template>
        </AdminDrawer>
    </AdminLayout>
</template>
