<script setup>
import AdminButton from '../../components/AdminButton.vue';
import AdminDrawer from '../../components/AdminDrawer.vue';
import AdminEmptyState from '../../components/AdminEmptyState.vue';
import AdminInput from '../../components/AdminInput.vue';
import AdminLayout from '../../layouts/AdminLayout.vue';
import AdminModal from '../../components/AdminModal.vue';
import AdminSelect from '../../components/AdminSelect.vue';
import AdminTableSkeleton from '../../components/AdminTableSkeleton.vue';
import AdminTextarea from '../../components/AdminTextarea.vue';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, onMounted, ref, watch } from 'vue';
import { useAdminConfirm } from '../../composables/useAdminConfirm';
import { useAdminLocale } from '../../composables/useAdminLocale';
import { useAdminNavigation } from '../../composables/useAdminNavigation';

const props = defineProps({
    wallet: {
        type: Object,
        required: true,
    },
    currency_tabs: {
        type: Array,
        default: () => [],
    },
    supported_currencies: {
        type: Array,
        default: () => ['LYD', 'USD', 'EUR'],
    },
    deposit_url: {
        type: String,
        default: '',
    },
    transactions: {
        type: Object,
        required: true,
    },
    open_add_money: {
        type: Boolean,
        default: false,
    },
    can_manage: {
        type: Boolean,
        default: false,
    },
    can_view_user: {
        type: Boolean,
        default: false,
    },
    receipt_id: {
        type: Number,
        default: null,
    },
});

const { locale, t, paginationLabel } = useAdminLocale();
const { confirm } = useAdminConfirm();
const { navigating } = useAdminNavigation();
const page = usePage();

const initialTab = () => {
    if (props.receipt_id || props.open_add_money) {
        return props.open_add_money ? 'actions' : 'transactions';
    }

    if (typeof window !== 'undefined') {
        const params = new URLSearchParams(window.location.search);

        if (params.has('page') && Number(params.get('page') || 1) > 1) {
            return 'transactions';
        }
    }

    return 'overview';
};

const activeTab = ref(initialTab());
const showAddMoney = ref(false);
const showDebit = ref(false);
const selectedTransaction = ref(null);
const selectedDepositCurrency = ref(props.wallet.currency);

const creditReasons = [
    { value: 'cash_received', label: 'Cash received' },
    { value: 'bank_transfer', label: 'Bank transfer' },
    { value: 'compensation', label: 'Compensation' },
    { value: 'promotional', label: 'Promotional credit' },
    { value: 'correction', label: 'Balance correction' },
    { value: 'other', label: 'Other' },
];

const tabs = computed(() => [
    { id: 'overview', label: t('Overview') },
    { id: 'transactions', label: t('Transactions') },
    { id: 'actions', label: t('Wallet Actions') },
]);

const walletBreadcrumbs = computed(() => [
    { label: t('Customer Wallets'), href: route('admin.customer-wallets.index') },
    { label: props.wallet.wallet_number || props.wallet.user_name || t('Customer Wallet') },
]);

const flashSuccess = computed(() => page.props.flash?.success ?? null);

const receiptTransaction = computed(() => {
    if (!props.receipt_id) {
        return null;
    }

    return props.transactions.data.find((tx) => Number(tx.id) === Number(props.receipt_id)) ?? null;
});

const translatedFlashSuccess = computed(() => {
    if (receiptTransaction.value) {
        return t('Top-up recorded successfully.');
    }

    return flashSuccess.value ? t(flashSuccess.value) : null;
});

const creditForm = useForm({
    amount: '',
    reason: '',
    note: '',
});

const depositForm = useForm({
    amount: '',
    reason: '',
    note: '',
    currency: props.wallet.currency,
});

const debitForm = useForm({
    amount: '',
    note: '',
});

const selectedDepositTab = computed(() =>
    props.currency_tabs.find((tab) => tab.currency === selectedDepositCurrency.value)
    ?? { id: props.wallet.id, currency: props.wallet.currency, balance: props.wallet.balance, exists: true },
);

const depositTargetExists = computed(() => Boolean(selectedDepositTab.value?.exists && selectedDepositTab.value?.id));

const canAddMoney = computed(() => props.can_manage && !props.wallet.is_frozen);
const canDebit = computed(() => props.can_manage && !props.wallet.is_frozen);

const currencyLabel = (code) => {
    const labels = {
        LYD: t('Libyan Dinar'),
        USD: t('US Dollar'),
        EUR: t('Euro'),
    };

    return labels[code] ?? code;
};

const formatMoney = (amount, currency) => new Intl.NumberFormat(locale.value, {
    style: 'currency',
    currency: currency || props.wallet.currency || 'LYD',
}).format(Number(amount ?? 0));

const formatDateTime = (value) => {
    if (!value) {
        return '—';
    }

    return new Intl.DateTimeFormat(locale.value, {
        dateStyle: 'medium',
        timeStyle: 'short',
    }).format(new Date(value));
};

const typeLabel = (type) => {
    const labels = {
        admin_credit: t('Admin top-up'),
        admin_debit: t('Admin debit'),
        booking: t('Booking'),
        refund: t('Refund'),
        credit: t('Credit'),
        debit: t('Debit'),
        bonus: t('Bonus'),
        adjustment: t('Adjustment'),
    };

    return labels[type] ?? type;
};

const typeTone = (type, signedAmount) => {
    if (['admin_debit', 'debit', 'booking'].includes(type) || Number(signedAmount) < 0) {
        return 'bg-rose-100 text-rose-800';
    }

    if (['admin_credit', 'credit', 'refund', 'bonus'].includes(type) || Number(signedAmount) > 0) {
        return 'bg-emerald-100 text-emerald-800';
    }

    return 'bg-slate-100 text-slate-800';
};

const amountTone = (signedAmount) => (
    Number(signedAmount) < 0 ? 'text-rose-700' : 'text-emerald-700'
);

const creditAmount = computed(() => {
    const amount = Number(creditForm.amount);

    return Number.isFinite(amount) && amount > 0 ? amount : 0;
});

const debitAmount = computed(() => {
    const amount = Number(debitForm.amount);

    return Number.isFinite(amount) && amount > 0 ? amount : 0;
});

const creditPreview = computed(() => {
    const before = depositTargetExists.value
        ? Number(selectedDepositTab.value?.balance ?? props.wallet.balance ?? 0)
        : 0;
    const added = creditAmount.value;

    return {
        before,
        added,
        after: before + added,
    };
});

const transactionSummary = (tx) => (
    tx.summary
    || tx.reason_label
    || tx.note
    || tx.description
    || '—'
);

const changeTab = (tabId) => {
    activeTab.value = tabId;
};

const openAddMoney = () => {
    if (!canAddMoney.value) {
        return;
    }

    selectedDepositCurrency.value = props.wallet.currency;
    depositForm.currency = props.wallet.currency;
    showAddMoney.value = true;
};

const closeAddMoney = () => {
    showAddMoney.value = false;
};

const openDebit = () => {
    if (!canDebit.value) {
        return;
    }

    showDebit.value = true;
};

const closeDebit = () => {
    showDebit.value = false;
};

const openTransaction = (tx) => {
    selectedTransaction.value = tx;
};

const closeTransaction = () => {
    selectedTransaction.value = null;
};

const switchCurrencyTab = (tab, { keepAddMoney = false } = {}) => {
    if (!tab) {
        return;
    }

    if (!tab.exists || !tab.id) {
        selectedDepositCurrency.value = tab.currency;
        depositForm.currency = tab.currency;
        creditForm.amount = depositForm.amount;
        creditForm.reason = depositForm.reason;
        creditForm.note = depositForm.note;
        showAddMoney.value = true;
        activeTab.value = 'actions';

        return;
    }

    if (Number(tab.id) === Number(props.wallet.id)) {
        selectedDepositCurrency.value = tab.currency;
        depositForm.currency = tab.currency;

        return;
    }

    const href = keepAddMoney || showAddMoney.value
        ? tab.add_money_url
        : tab.url;

    router.visit(href, {
        preserveScroll: true,
    });
};

const selectDepositCurrency = (currency) => {
    const tab = props.currency_tabs.find((item) => item.currency === currency);

    if (tab) {
        switchCurrencyTab(tab, { keepAddMoney: true });
        return;
    }

    selectedDepositCurrency.value = currency;
    depositForm.currency = currency;
};

const submitCredit = async () => {
    if (!creditAmount.value) {
        return;
    }

    const currency = selectedDepositCurrency.value || props.wallet.currency;
    const accepted = await confirm({
        title: 'Confirm wallet top-up',
        message: [
            t(':admin will add :amount to this customer wallet as a recorded transaction.', {
                admin: page.props.auth?.user?.full_name || page.props.auth?.user?.name || t('Admin'),
                amount: formatMoney(creditPreview.value.added, currency),
            }),
            `${t('Wallet')}: ${currency}`,
            `${t('Before')}: ${formatMoney(creditPreview.value.before, currency)}`,
            `${t('Added')}: +${formatMoney(creditPreview.value.added, currency)}`,
            `${t('After')}: ${formatMoney(creditPreview.value.after, currency)}`,
            !depositTargetExists.value
                ? t('This will create the wallet for this currency on first deposit.')
                : null,
        ].filter(Boolean).join('\n'),
        confirmLabel: t('Record top-up'),
        cancelLabel: t('Cancel'),
    });

    if (!accepted) {
        return;
    }

    if (!depositTargetExists.value) {
        depositForm.amount = creditForm.amount;
        depositForm.reason = creditForm.reason;
        depositForm.note = creditForm.note;
        depositForm.currency = currency;
        depositForm.post(props.deposit_url, {
            preserveScroll: true,
            onSuccess: () => {
                showAddMoney.value = false;
                activeTab.value = 'transactions';
            },
        });

        return;
    }

    creditForm.post(route('admin.customer-wallets.credit', selectedDepositTab.value.id || props.wallet.id), {
        preserveScroll: true,
        onSuccess: () => {
            showAddMoney.value = false;
            activeTab.value = 'transactions';
        },
    });
};

const submitDebit = async () => {
    if (!debitAmount.value) {
        return;
    }

    const accepted = await confirm({
        title: 'Confirm wallet debit',
        message: [
            t('This will deduct :amount from the customer wallet.', {
                amount: formatMoney(debitAmount.value, props.wallet.currency),
            }),
            `${t('Wallet')}: ${props.wallet.currency}`,
            `${t('Current balance')}: ${formatMoney(props.wallet.balance, props.wallet.currency)}`,
            debitForm.note ? `${t('Note')}: ${debitForm.note}` : null,
        ].filter(Boolean).join('\n'),
        confirmLabel: t('Deduct credit'),
        cancelLabel: t('Cancel'),
        variant: 'danger',
    });

    if (!accepted) {
        return;
    }

    debitForm.post(route('admin.customer-wallets.debit', props.wallet.id), {
        preserveScroll: true,
        onSuccess: () => {
            debitForm.reset();
            showDebit.value = false;
            activeTab.value = 'transactions';
        },
    });
};

const freezeWallet = async () => {
    const accepted = await confirm({
        title: 'Freeze wallet',
        message: t('Freeze this wallet? Top-ups and debits will be blocked until it is unfrozen.'),
        confirmLabel: t('Freeze wallet'),
        cancelLabel: t('Cancel'),
        variant: 'danger',
    });

    if (!accepted) {
        return;
    }

    useForm({}).post(route('admin.customer-wallets.freeze', props.wallet.id), {
        preserveScroll: true,
    });
};

const unfreezeWallet = async () => {
    const accepted = await confirm({
        title: 'Unfreeze wallet',
        message: t('Unfreeze this wallet and restore top-up and debit operations?'),
        confirmLabel: t('Unfreeze wallet'),
        cancelLabel: t('Cancel'),
    });

    if (!accepted) {
        return;
    }

    useForm({}).post(route('admin.customer-wallets.unfreeze', props.wallet.id), {
        preserveScroll: true,
    });
};

onMounted(() => {
    const hasCreditErrors = Object.keys(creditForm.errors).length > 0
        || Object.keys(depositForm.errors).length > 0;

    if ((props.open_add_money && canAddMoney.value) || hasCreditErrors) {
        showAddMoney.value = true;
        activeTab.value = 'actions';
    }

    if (Object.keys(debitForm.errors).length > 0) {
        showDebit.value = true;
        activeTab.value = 'actions';
    }

    if (props.receipt_id) {
        activeTab.value = 'transactions';
    }
});

watch(
    () => creditForm.errors,
    (errors) => {
        if (errors && Object.keys(errors).length > 0) {
            showAddMoney.value = true;
            activeTab.value = 'actions';
        }
    },
    { deep: true },
);

watch(
    () => depositForm.errors,
    (errors) => {
        if (errors && Object.keys(errors).length > 0) {
            showAddMoney.value = true;
            activeTab.value = 'actions';
        }
    },
    { deep: true },
);

watch(
    () => debitForm.errors,
    (errors) => {
        if (errors && Object.keys(errors).length > 0) {
            showDebit.value = true;
            activeTab.value = 'actions';
        }
    },
    { deep: true },
);

watch(
    () => props.open_add_money,
    (value) => {
        if (value && canAddMoney.value) {
            showAddMoney.value = true;
            activeTab.value = 'actions';
        }
    },
);

watch(
    () => props.wallet.currency,
    (currency) => {
        selectedDepositCurrency.value = currency;
        depositForm.currency = currency;
    },
);

watch(
    () => props.transactions.current_page,
    () => {
        activeTab.value = 'transactions';
    },
);
</script>

<template>
    <Head :title="`${wallet.user_name} · ${t('Customer Wallet')}`" />

    <AdminLayout
        title="Customer Wallet"
        :breadcrumbs="walletBreadcrumbs"
    >
        <section class="space-y-4">
            <div class="rounded-2xl border border-slate-200 bg-white shadow-sm">
                <div class="flex flex-col gap-3 border-b border-slate-200 px-4 py-4 sm:flex-row sm:items-center sm:justify-between sm:px-5">
                    <div class="min-w-0">
                        <div class="flex flex-wrap items-center gap-2">
                            <span
                                class="inline-flex rounded-lg px-2.5 py-1 text-xs font-semibold"
                                :class="wallet.is_frozen ? 'bg-rose-100 text-rose-800' : 'bg-emerald-100 text-emerald-800'"
                            >
                                {{ wallet.is_frozen ? t('Frozen') : t('Active') }}
                            </span>
                            <span class="text-sm text-slate-500">{{ wallet.currency }}</span>
                            <span class="text-sm tabular-nums font-semibold text-slate-950">
                                {{ formatMoney(wallet.balance, wallet.currency) }}
                            </span>
                        </div>
                        <p class="mt-1 truncate text-sm text-slate-600">
                            <Link
                                v-if="can_view_user"
                                :href="route('admin.users.show', wallet.user_id)"
                                class="font-medium text-slate-900 hover:text-[#2f6db8]"
                            >
                                {{ wallet.user_name }}
                            </Link>
                            <span v-else class="font-medium text-slate-900">{{ wallet.user_name }}</span>
                            <span class="mx-1.5 text-slate-300">·</span>
                            {{ wallet.wallet_number }}
                        </p>
                    </div>

                    <div class="flex flex-wrap items-center gap-1.5">
                        <button
                            v-if="canAddMoney"
                            type="button"
                            class="group relative inline-flex h-10 w-10 items-center justify-center rounded-xl border border-emerald-200 bg-emerald-50 text-emerald-700 transition hover:bg-emerald-100"
                            :aria-label="t('Add money')"
                            @click="openAddMoney"
                        >
                            <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 6v12M6 12h12" />
                                <path stroke-linecap="round" stroke-linejoin="round" d="M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                            </svg>
                            <span class="pointer-events-none absolute -bottom-9 start-1/2 z-20 -translate-x-1/2 whitespace-nowrap rounded-md bg-slate-950 px-2 py-1 text-[11px] font-medium text-white opacity-0 shadow-lg transition group-hover:opacity-100 rtl:translate-x-1/2">
                                {{ t('Add money') }}
                            </span>
                        </button>
                        <a
                            v-if="wallet.statement_print_url"
                            :href="wallet.statement_print_url"
                            target="_blank"
                            rel="noopener"
                            class="group relative inline-flex h-10 w-10 items-center justify-center rounded-xl border border-slate-200 bg-white text-slate-700 transition hover:bg-slate-50"
                            :aria-label="t('Print statement')"
                        >
                            <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M6 9V4h12v5" />
                                <path stroke-linecap="round" stroke-linejoin="round" d="M6 18H4a2 2 0 01-2-2v-5a2 2 0 012-2h16a2 2 0 012 2v5a2 2 0 01-2 2h-2" />
                                <path stroke-linecap="round" stroke-linejoin="round" d="M6 14h12v8H6v-8z" />
                            </svg>
                            <span class="pointer-events-none absolute -bottom-9 start-1/2 z-20 -translate-x-1/2 whitespace-nowrap rounded-md bg-slate-950 px-2 py-1 text-[11px] font-medium text-white opacity-0 shadow-lg transition group-hover:opacity-100 rtl:translate-x-1/2">
                                {{ t('Print statement') }}
                            </span>
                        </a>
                    </div>
                </div>

                <div
                    v-if="translatedFlashSuccess"
                    class="border-b border-emerald-100 bg-emerald-50 px-4 py-3 text-sm text-emerald-800 sm:px-5"
                >
                    {{ translatedFlashSuccess }}
                </div>

                <div
                    v-else-if="wallet.is_frozen && can_manage"
                    class="border-b border-amber-100 bg-amber-50 px-4 py-3 text-sm text-amber-900 sm:px-5"
                >
                    {{ t('This wallet is frozen. Unfreeze it before recording an admin top-up.') }}
                </div>

                <div class="px-3 py-3 sm:px-4">
                    <nav class="flex gap-1 overflow-x-auto" aria-label="Wallet workspace">
                        <button
                            v-for="tab in tabs"
                            :key="tab.id"
                            type="button"
                            class="inline-flex shrink-0 items-center rounded-xl px-3.5 py-2 text-sm font-medium transition"
                            :class="activeTab === tab.id
                                ? 'bg-slate-950 text-white shadow-sm'
                                : 'bg-slate-50 text-slate-600 hover:bg-slate-100'"
                            :aria-current="activeTab === tab.id ? 'page' : undefined"
                            @click="changeTab(tab.id)"
                        >
                            {{ tab.label }}
                        </button>
                    </nav>
                </div>
            </div>

            <!-- Overview -->
            <div v-show="activeTab === 'overview'" class="space-y-4">
                <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:p-5">
                    <dl class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                        <div>
                            <dt class="text-xs font-medium text-slate-500">{{ t('Email') }}</dt>
                            <dd class="mt-1 break-all text-sm text-slate-900">{{ wallet.user_email || '—' }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium text-slate-500">{{ t('Phone') }}</dt>
                            <dd class="mt-1 text-sm text-slate-900">{{ wallet.user_phone || '—' }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium text-slate-500">{{ t('Currency') }}</dt>
                            <dd class="mt-1 text-sm text-slate-900">{{ wallet.currency }} · {{ currencyLabel(wallet.currency) }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium text-slate-500">{{ t('Updated') }}</dt>
                            <dd class="mt-1 text-sm text-slate-900">{{ wallet.updated_at ? formatDateTime(wallet.updated_at) : '—' }}</dd>
                        </div>
                    </dl>
                </div>

                <div v-if="currency_tabs.length" class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:p-5">
                    <h2 class="text-base font-semibold text-slate-950">{{ t('Currency wallets') }}</h2>
                    <div class="mt-3 flex flex-wrap gap-2">
                        <button
                            v-for="tab in currency_tabs"
                            :key="tab.currency"
                            type="button"
                            class="rounded-xl px-3.5 py-2 text-sm font-medium transition"
                            :class="tab.exists && Number(tab.id) === Number(wallet.id)
                                ? 'bg-slate-950 text-white'
                                : 'border border-slate-200 bg-white text-slate-700 hover:bg-slate-50'"
                            @click="switchCurrencyTab(tab)"
                        >
                            <span>{{ tab.currency }}</span>
                            <span class="ms-2 opacity-80">
                                {{ tab.exists ? formatMoney(tab.balance, tab.currency) : t('new') }}
                            </span>
                            <span
                                v-if="tab.is_frozen"
                                class="ms-2 text-[11px] uppercase tracking-wide opacity-80"
                            >
                                {{ t('Frozen') }}
                            </span>
                        </button>
                    </div>
                </div>
            </div>

            <!-- Transactions -->
            <div v-show="activeTab === 'transactions'" class="space-y-4">
                <AdminTableSkeleton
                    v-if="navigating"
                    :columns="7"
                />

                <div v-else class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
                    <div v-if="transactions.data.length === 0" class="p-4 sm:p-6">
                        <AdminEmptyState
                            title="No transactions recorded yet."
                            icon="search"
                        />
                    </div>

                    <template v-else>
                        <div class="hidden overflow-x-auto md:block">
                            <table class="min-w-full divide-y divide-slate-200 text-sm">
                                <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-[0.14em] text-slate-500">
                                    <tr>
                                        <th class="px-4 py-3">{{ t('Type') }}</th>
                                        <th class="px-4 py-3">{{ t('Amount') }}</th>
                                        <th class="px-4 py-3">{{ t('After') }}</th>
                                        <th class="px-4 py-3">{{ t('Details') }}</th>
                                        <th class="px-4 py-3">{{ t('Date') }}</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100">
                                    <tr
                                        v-for="tx in transactions.data"
                                        :key="tx.id"
                                        class="cursor-pointer align-top transition hover:bg-slate-50/80"
                                        :class="Number(receipt_id) === Number(tx.id) ? 'bg-emerald-50/60' : ''"
                                        @click="openTransaction(tx)"
                                    >
                                        <td class="px-4 py-3.5">
                                            <span
                                                class="inline-flex rounded-lg px-2.5 py-1 text-xs font-semibold"
                                                :class="typeTone(tx.type, tx.signed_amount)"
                                            >
                                                {{ typeLabel(tx.type) }}
                                            </span>
                                        </td>
                                        <td
                                            class="px-4 py-3.5 font-semibold tabular-nums"
                                            :class="amountTone(tx.signed_amount)"
                                        >
                                            {{ formatMoney(tx.signed_amount, tx.currency) }}
                                        </td>
                                        <td class="px-4 py-3.5 tabular-nums text-slate-800">
                                            {{ formatMoney(tx.balance_after, tx.currency) }}
                                        </td>
                                        <td class="px-4 py-3.5 text-slate-600">
                                            <p class="line-clamp-1 max-w-xs">{{ transactionSummary(tx) }}</p>
                                        </td>
                                        <td class="px-4 py-3.5 text-slate-500">{{ formatDateTime(tx.created_at) }}</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>

                        <div class="divide-y divide-slate-100 md:hidden">
                            <button
                                v-for="tx in transactions.data"
                                :key="`mobile-${tx.id}`"
                                type="button"
                                class="block w-full px-4 py-4 text-start"
                                :class="Number(receipt_id) === Number(tx.id) ? 'bg-emerald-50/60' : ''"
                                @click="openTransaction(tx)"
                            >
                                <div class="flex items-start justify-between gap-3">
                                    <div class="min-w-0">
                                        <span
                                            class="inline-flex rounded-lg px-2.5 py-1 text-xs font-semibold"
                                            :class="typeTone(tx.type, tx.signed_amount)"
                                        >
                                            {{ typeLabel(tx.type) }}
                                        </span>
                                        <p class="mt-2 line-clamp-1 text-sm text-slate-600">{{ transactionSummary(tx) }}</p>
                                    </div>
                                    <p
                                        class="text-sm font-semibold tabular-nums"
                                        :class="amountTone(tx.signed_amount)"
                                    >
                                        {{ formatMoney(tx.signed_amount, tx.currency) }}
                                    </p>
                                </div>
                                <div class="mt-2 flex flex-wrap items-center justify-between gap-2 text-xs text-slate-500">
                                    <span>{{ formatDateTime(tx.created_at) }}</span>
                                    <span>{{ t('After') }}: {{ formatMoney(tx.balance_after, tx.currency) }}</span>
                                </div>
                            </button>
                        </div>

                        <div class="flex flex-col gap-3 border-t border-slate-200 px-4 py-3 sm:flex-row sm:items-center sm:justify-between">
                            <p class="text-sm text-slate-500">
                                {{ t('Showing') }} {{ transactions.from ?? 0 }} {{ t('to') }} {{ transactions.to ?? 0 }}
                                {{ t('of') }} {{ transactions.total }} {{ t('transactions.') }}
                            </p>
                            <nav class="flex flex-wrap gap-2">
                                <component
                                    :is="link.url ? Link : 'span'"
                                    v-for="link in transactions.links"
                                    :key="`${link.label}-${link.url}`"
                                    :href="link.url"
                                    class="rounded-xl px-3 py-2 text-sm font-medium transition"
                                    :class="link.active
                                        ? 'bg-slate-950 text-white'
                                        : 'border border-slate-200 text-slate-600 hover:bg-slate-50'"
                                    preserve-scroll
                                    v-html="paginationLabel(link.label)"
                                />
                            </nav>
                        </div>
                    </template>
                </div>
            </div>

            <!-- Wallet Actions -->
            <div v-show="activeTab === 'actions'" class="space-y-4">
                <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:p-5">
                    <div class="flex flex-wrap gap-2">
                        <button
                            type="button"
                            class="group relative inline-flex h-11 w-11 items-center justify-center rounded-xl border border-emerald-200 bg-emerald-50 text-emerald-700 transition hover:bg-emerald-100 disabled:cursor-not-allowed disabled:opacity-50"
                            :disabled="!canAddMoney"
                            :aria-label="t('Add money')"
                            @click="openAddMoney"
                        >
                            <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 6v12M6 12h12" />
                                <path stroke-linecap="round" stroke-linejoin="round" d="M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                            </svg>
                            <span class="pointer-events-none absolute -bottom-9 start-1/2 z-20 -translate-x-1/2 whitespace-nowrap rounded-md bg-slate-950 px-2 py-1 text-[11px] font-medium text-white opacity-0 shadow-lg transition group-hover:opacity-100 group-disabled:hidden rtl:translate-x-1/2">
                                {{ t('Add money') }}
                            </span>
                        </button>
                        <button
                            type="button"
                            class="group relative inline-flex h-11 w-11 items-center justify-center rounded-xl border border-rose-200 bg-rose-50 text-rose-700 transition hover:bg-rose-100 disabled:cursor-not-allowed disabled:opacity-50"
                            :disabled="!canDebit"
                            :aria-label="t('Deduct credit')"
                            @click="openDebit"
                        >
                            <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M6 12h12" />
                                <path stroke-linecap="round" stroke-linejoin="round" d="M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                            </svg>
                            <span class="pointer-events-none absolute -bottom-9 start-1/2 z-20 -translate-x-1/2 whitespace-nowrap rounded-md bg-slate-950 px-2 py-1 text-[11px] font-medium text-white opacity-0 shadow-lg transition group-hover:opacity-100 group-disabled:hidden rtl:translate-x-1/2">
                                {{ t('Deduct credit') }}
                            </span>
                        </button>
                        <button
                            v-if="can_manage && !wallet.is_frozen"
                            type="button"
                            class="group relative inline-flex h-11 w-11 items-center justify-center rounded-xl border border-slate-200 bg-slate-50 text-slate-600 transition hover:bg-slate-100"
                            :aria-label="t('Freeze wallet')"
                            @click="freezeWallet"
                        >
                            <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M16.5 10.5V6.75a4.5 4.5 0 10-9 0v3.75m-.75 11.25h10.5a2.25 2.25 0 002.25-2.25v-6.75a2.25 2.25 0 00-2.25-2.25H6.75a2.25 2.25 0 00-2.25 2.25v6.75a2.25 2.25 0 002.25 2.25z" />
                            </svg>
                            <span class="pointer-events-none absolute -bottom-9 start-1/2 z-20 -translate-x-1/2 whitespace-nowrap rounded-md bg-slate-950 px-2 py-1 text-[11px] font-medium text-white opacity-0 shadow-lg transition group-hover:opacity-100 rtl:translate-x-1/2">
                                {{ t('Freeze wallet') }}
                            </span>
                        </button>
                        <button
                            v-else-if="can_manage"
                            type="button"
                            class="group relative inline-flex h-11 w-11 items-center justify-center rounded-xl border border-amber-200 bg-amber-50 text-amber-700 transition hover:bg-amber-100"
                            :aria-label="t('Unfreeze wallet')"
                            @click="unfreezeWallet"
                        >
                            <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M13.5 10.5V6.75a4.5 4.5 0 119 0v3.75M3.75 21.75h10.5a2.25 2.25 0 002.25-2.25v-6.75a2.25 2.25 0 00-2.25-2.25H3.75a2.25 2.25 0 00-2.25 2.25v6.75a2.25 2.25 0 002.25 2.25z" />
                            </svg>
                            <span class="pointer-events-none absolute -bottom-9 start-1/2 z-20 -translate-x-1/2 whitespace-nowrap rounded-md bg-slate-950 px-2 py-1 text-[11px] font-medium text-white opacity-0 shadow-lg transition group-hover:opacity-100 rtl:translate-x-1/2">
                                {{ t('Unfreeze wallet') }}
                            </span>
                        </button>
                    </div>
                </div>
            </div>
        </section>

        <AdminModal
            :show="showAddMoney"
            title="Add money"
            max-width="lg"
            @close="closeAddMoney"
        >
            <form class="space-y-4" @submit.prevent="submitCredit">
                <AdminSelect
                    v-if="currency_tabs.length"
                    :model-value="selectedDepositCurrency"
                    :label="t('Deposit into')"
                    @update:model-value="selectDepositCurrency"
                >
                    <option
                        v-for="tab in currency_tabs"
                        :key="`deposit-${tab.currency}`"
                        :value="tab.currency"
                    >
                        {{ tab.currency }}
                        {{ tab.exists ? `· ${formatMoney(tab.balance, tab.currency)}` : `· ${t('new')}` }}
                    </option>
                </AdminSelect>

                <p class="text-xs text-slate-500">
                    {{ t('Selected') }}: {{ selectedDepositCurrency }}
                    · {{ formatMoney(creditPreview.before, selectedDepositCurrency) }}
                    <span v-if="!depositTargetExists"> · {{ t('Created on deposit') }}</span>
                </p>

                <div class="grid gap-4 sm:grid-cols-2">
                    <AdminInput
                        v-model="creditForm.amount"
                        :label="t('Amount')"
                        type="number"
                        min="0.01"
                        step="0.01"
                        required
                        :error="creditForm.errors.amount || depositForm.errors.amount"
                    />
                    <AdminSelect
                        v-model="creditForm.reason"
                        :label="t('Reason')"
                        :error="creditForm.errors.reason || depositForm.errors.reason"
                    >
                        <option value="">{{ t('Optional') }}</option>
                        <option
                            v-for="reason in creditReasons"
                            :key="reason.value"
                            :value="reason.value"
                        >
                            {{ t(reason.label) }}
                        </option>
                    </AdminSelect>
                </div>

                <AdminTextarea
                    v-model="creditForm.note"
                    :label="t('Note')"
                    :rows="3"
                    :placeholder="t('Optional context for this top-up')"
                    :error="creditForm.errors.note || depositForm.errors.note"
                />

                <div class="rounded-xl border border-slate-200 bg-slate-50 p-4 text-sm">
                    <p class="font-medium text-slate-900">{{ t('Preview') }}</p>
                    <dl class="mt-3 grid gap-2 sm:grid-cols-3">
                        <div>
                            <dt class="text-xs uppercase tracking-wide text-slate-500">{{ t('Before') }}</dt>
                            <dd class="mt-1 text-slate-800">{{ formatMoney(creditPreview.before, selectedDepositCurrency) }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs uppercase tracking-wide text-slate-500">{{ t('Added') }}</dt>
                            <dd class="mt-1 font-medium text-emerald-700">+{{ formatMoney(creditPreview.added, selectedDepositCurrency) }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs uppercase tracking-wide text-slate-500">{{ t('After') }}</dt>
                            <dd class="mt-1 font-semibold text-slate-950">{{ formatMoney(creditPreview.after, selectedDepositCurrency) }}</dd>
                        </div>
                    </dl>
                </div>
            </form>

            <template #footer>
                <AdminButton variant="secondary" @click="closeAddMoney">
                    {{ t('Cancel') }}
                </AdminButton>
                <AdminButton
                    :processing="creditForm.processing || depositForm.processing"
                    @click="submitCredit"
                >
                    {{ t('Record top-up') }}
                </AdminButton>
            </template>
        </AdminModal>

        <AdminModal
            :show="showDebit"
            title="Deduct credit"
            max-width="md"
            @close="closeDebit"
        >
            <form class="space-y-4" @submit.prevent="submitDebit">
                <p class="rounded-xl border border-slate-200 bg-slate-50 px-3.5 py-3 text-sm text-slate-700">
                    {{ t('Current balance') }}:
                    <span class="font-semibold tabular-nums text-slate-950">
                        {{ formatMoney(wallet.balance, wallet.currency) }}
                    </span>
                </p>

                <AdminInput
                    v-model="debitForm.amount"
                    :label="t('Amount')"
                    type="number"
                    min="0.01"
                    step="0.01"
                    required
                    :error="debitForm.errors.amount"
                />

                <AdminInput
                    v-model="debitForm.note"
                    :label="t('Note')"
                    :error="debitForm.errors.note"
                />
            </form>

            <template #footer>
                <AdminButton variant="secondary" @click="closeDebit">
                    {{ t('Cancel') }}
                </AdminButton>
                <AdminButton
                    variant="danger"
                    :processing="debitForm.processing"
                    @click="submitDebit"
                >
                    {{ t('Deduct credit') }}
                </AdminButton>
            </template>
        </AdminModal>

        <AdminDrawer
            :show="Boolean(selectedTransaction)"
            :title="t('Transaction details')"
            :subtitle="selectedTransaction ? typeLabel(selectedTransaction.type) : t('Customer Wallet')"
            size="md"
            @close="closeTransaction"
        >
            <div v-if="selectedTransaction" class="space-y-4 text-sm">
                <div class="rounded-xl border border-slate-200 bg-slate-50 px-3.5 py-3">
                    <p
                        class="text-lg font-semibold tabular-nums"
                        :class="amountTone(selectedTransaction.signed_amount)"
                    >
                        {{ formatMoney(selectedTransaction.signed_amount, selectedTransaction.currency) }}
                    </p>
                    <p class="mt-1 text-xs text-slate-500">{{ formatDateTime(selectedTransaction.created_at) }}</p>
                </div>

                <dl class="space-y-2">
                    <div class="flex justify-between gap-3">
                        <dt class="text-slate-500">{{ t('Transaction ID') }}</dt>
                        <dd class="font-mono text-slate-900">#{{ selectedTransaction.transaction_id }}</dd>
                    </div>
                    <div class="flex justify-between gap-3">
                        <dt class="text-slate-500">{{ t('Type') }}</dt>
                        <dd class="text-slate-900">{{ typeLabel(selectedTransaction.type) }}</dd>
                    </div>
                    <div class="flex justify-between gap-3">
                        <dt class="text-slate-500">{{ t('Currency') }}</dt>
                        <dd class="text-slate-900">{{ selectedTransaction.currency }}</dd>
                    </div>
                    <div class="flex justify-between gap-3">
                        <dt class="text-slate-500">{{ t('Before') }}</dt>
                        <dd class="tabular-nums text-slate-900">{{ formatMoney(selectedTransaction.balance_before, selectedTransaction.currency) }}</dd>
                    </div>
                    <div class="flex justify-between gap-3">
                        <dt class="text-slate-500">{{ t('After') }}</dt>
                        <dd class="tabular-nums text-slate-900">{{ formatMoney(selectedTransaction.balance_after, selectedTransaction.currency) }}</dd>
                    </div>
                    <div v-if="selectedTransaction.reason_label" class="flex justify-between gap-3">
                        <dt class="text-slate-500">{{ t('Reason') }}</dt>
                        <dd class="text-end text-slate-900">{{ t(selectedTransaction.reason_label) }}</dd>
                    </div>
                    <div v-if="selectedTransaction.note" class="space-y-1">
                        <dt class="text-slate-500">{{ t('Note') }}</dt>
                        <dd class="text-slate-900">{{ selectedTransaction.note }}</dd>
                    </div>
                    <div v-if="selectedTransaction.summary" class="space-y-1">
                        <dt class="text-slate-500">{{ t('Summary') }}</dt>
                        <dd class="text-slate-900">{{ selectedTransaction.summary }}</dd>
                    </div>
                    <div v-else-if="selectedTransaction.description" class="space-y-1">
                        <dt class="text-slate-500">{{ t('Description') }}</dt>
                        <dd class="text-slate-900">{{ selectedTransaction.description }}</dd>
                    </div>
                    <div v-if="selectedTransaction.reference_type" class="flex justify-between gap-3">
                        <dt class="text-slate-500">{{ t('Reference') }}</dt>
                        <dd class="text-end font-mono text-xs text-slate-900">
                            {{ selectedTransaction.reference_type }}
                            <span v-if="selectedTransaction.reference_id">#{{ selectedTransaction.reference_id }}</span>
                        </dd>
                    </div>
                    <div v-if="selectedTransaction.order" class="flex justify-between gap-3">
                        <dt class="text-slate-500">{{ t('Order') }}</dt>
                        <dd>
                            <Link
                                :href="route('admin.orders.show', selectedTransaction.order.id)"
                                class="font-medium text-[#2f6db8] hover:underline"
                            >
                                {{ selectedTransaction.order.booking_reference || selectedTransaction.order.external_booking_id }}
                            </Link>
                        </dd>
                    </div>
                    <div class="flex justify-between gap-3">
                        <dt class="text-slate-500">{{ t('Admin') }}</dt>
                        <dd class="text-slate-900">{{ selectedTransaction.created_by || '—' }}</dd>
                    </div>
                </dl>

                <a
                    v-if="selectedTransaction.print_url"
                    :href="selectedTransaction.print_url"
                    target="_blank"
                    rel="noopener"
                    class="group relative inline-flex h-10 w-10 items-center justify-center rounded-xl border border-slate-200 bg-white text-slate-700 transition hover:bg-slate-50"
                    :aria-label="t('Print receipt')"
                >
                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 9V4h12v5" />
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18H4a2 2 0 01-2-2v-5a2 2 0 012-2h16a2 2 0 012 2v5a2 2 0 01-2 2h-2" />
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 14h12v8H6v-8z" />
                    </svg>
                    <span class="pointer-events-none absolute -bottom-9 start-1/2 z-20 -translate-x-1/2 whitespace-nowrap rounded-md bg-slate-950 px-2 py-1 text-[11px] font-medium text-white opacity-0 shadow-lg transition group-hover:opacity-100 rtl:translate-x-1/2">
                        {{ t('Print receipt') }}
                    </span>
                </a>
            </div>
        </AdminDrawer>
    </AdminLayout>
</template>
