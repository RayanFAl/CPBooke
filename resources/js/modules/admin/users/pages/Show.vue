<script setup>
import AccountTypeBadge from '../components/AccountTypeBadge.vue';
import AdminButton from '../../components/AdminButton.vue';
import AdminInput from '../../components/AdminInput.vue';
import AdminLayout from '../../layouts/AdminLayout.vue';
import AdminModal from '../../components/AdminModal.vue';
import AdminTextarea from '../../components/AdminTextarea.vue';
import RoleBadge from '../components/RoleBadge.vue';
import SystemTimeline from '../../components/SystemTimeline.vue';
import UserStatusBadge from '../components/UserStatusBadge.vue';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { useAdminLocale } from '../../composables/useAdminLocale';
import { usePlatformCurrency } from '../../composables/usePlatformCurrency';
import { useAdminConfirm } from '../../composables/useAdminConfirm';

const props = defineProps({
    user: {
        type: Object,
        required: true,
    },
});

const { locale, t, backArrow, forwardArrow } = useAdminLocale();
const { defaultCurrency } = usePlatformCurrency();
const { confirm } = useAdminConfirm();

const page = usePage();
const permissions = computed(() => page.props.auth.user?.permissions ?? []);
const canUpdateUsers = computed(() => permissions.value.includes('users.update'));
const currentUserId = computed(() => page.props.auth.user?.id ?? null);
const canDeleteTeamMember = computed(() =>
    canUpdateUsers.value
    && !isCustomerProfile.value
    && currentUserId.value !== null
    && currentUserId.value !== props.user.id,
);
const canViewOrders = computed(() => permissions.value.includes('orders.view'));
const canViewLoyalty = computed(() => permissions.value.includes('loyalty.view'));
const canViewSupport = computed(() => permissions.value.includes('support.view'));
const activeSupportTicket = computed(() => props.user.support?.active_ticket ?? null);
const activeSupportTicketCount = computed(() => props.user.support?.active_ticket_count ?? 0);
const crm = computed(() => props.user.crm ?? {
    stats: {
        login_count: 0,
        active_session_count: 0,
        search_count: 0,
        price_alert_count: 0,
        notification_count: 0,
        unread_notification_count: 0,
        notification_log_count: 0,
        timeline_count: 0,
        ticket_count: 0,
        saved_passenger_count: 0,
        favorite_count: 0,
        ai_search_count: 0,
    },
    timeline: [],
    searches: [],
    price_alerts: [],
    notifications: [],
    notification_logs: [],
    sessions: [],
    session_history: [],
    devices: [],
    latest_app_release: null,
    support_tickets: [],
    wallets: [],
    supported_currencies: ['LYD', 'USD', 'EUR'],
    available_currencies: ['LYD', 'USD', 'EUR'],
    saved_passengers: [],
    saved_addresses: [],
    saved_vehicles: [],
    favorites: [],
    ai_searches: [],
});
const activityFilter = ref('all');
const expandedPassengerId = ref(null);

const togglePassenger = (passengerId) => {
    expandedPassengerId.value = expandedPassengerId.value === passengerId ? null : passengerId;
};

const formatPassengerGender = (gender) => {
    const value = String(gender || '').trim().toUpperCase();

    if (value === 'M') {
        return t('Male');
    }

    if (value === 'F') {
        return t('Female');
    }

    return gender ? formatValueLabel(gender) : '—';
};

const filteredTimeline = computed(() => {
    const events = crm.value.timeline ?? [];

    if (activityFilter.value === 'all') {
        return events;
    }

    return events.filter((event) => event.category === activityFilter.value
        || (activityFilter.value === 'notification' && event.category === 'alert'));
});
const canViewCustomerWallets = computed(() => permissions.value.includes('customer-wallets.view'));
const canManageCustomerWallets = computed(() => permissions.value.includes('customer-wallets.manage'));
const isCustomerProfile = computed(() => props.user.account_type === 'customer');
const activityFilters = computed(() => {
    if (!isCustomerProfile.value) {
        return [
            { id: 'all', label: t('All') },
            { id: 'login', label: t('Logins') },
        ];
    }

    return [
        { id: 'all', label: t('All') },
        { id: 'login', label: t('Logins') },
        { id: 'search', label: t('Searches') },
        { id: 'notification', label: t('Notifications') },
        { id: 'order', label: t('Orders') },
        { id: 'support', label: t('Support') },
        { id: 'finance', label: t('Finance') },
        { id: 'profile', label: t('Profile') },
    ];
});
const directoryRoute = computed(() => (isCustomerProfile.value ? 'admin.customers.index' : 'admin.team.index'));
const directoryLabel = computed(() => (isCustomerProfile.value ? t('Back to customers') : t('Back to team')));
const profileTitle = computed(() => props.user.full_name);
const profileDescription = computed(() => (isCustomerProfile.value
    ? 'Wallet, bookings, and support in one place.'
    : 'Roles and permissions for this staff account.'));
const profileEyebrow = computed(() => (isCustomerProfile.value ? 'Customer' : 'Team member'));
const canDepositToWallet = computed(() => isCustomerProfile.value && canManageCustomerWallets.value);
const primaryWallet = computed(() => {
    const wallets = crm.value.wallets ?? [];
    const preferred = String(defaultCurrency.value || 'LYD').toUpperCase();

    return wallets.find((wallet) => String(wallet.currency).toUpperCase() === preferred)
        ?? wallets.find((wallet) => String(wallet.currency).toUpperCase() === 'LYD')
        ?? wallets[0]
        ?? null;
});

const selectedWalletCurrency = ref('LYD');
const showDepositModal = ref(false);
const depositCurrency = ref(String(defaultCurrency.value || 'LYD').toUpperCase());
const depositForm = useForm({
    amount: '',
    note: '',
    currency: String(defaultCurrency.value || 'LYD').toUpperCase(),
});

const supportedDepositCurrencies = computed(() => {
    const fromCrm = crm.value.supported_currencies ?? [];

    if (Array.isArray(fromCrm) && fromCrm.length) {
        return fromCrm.map((code) => String(code).toUpperCase());
    }

    return ['LYD', 'USD', 'EUR'];
});

const selectedWallet = computed(() => {
    const wallets = crm.value.wallets ?? [];
    const selected = String(selectedWalletCurrency.value || 'LYD').toUpperCase();

    return wallets.find((wallet) => String(wallet.currency).toUpperCase() === selected)
        ?? primaryWallet.value
        ?? null;
});

watch(
    primaryWallet,
    (wallet) => {
        if (wallet?.currency) {
            selectedWalletCurrency.value = wallet.currency;
        }
    },
    { immediate: true },
);

const formatWalletMoney = (amount, currency = 'LYD') => new Intl.NumberFormat(locale.value, {
    style: 'currency',
    currency,
}).format(Number(amount ?? 0));

const primaryWalletBalanceLabel = computed(() => {
    if (!selectedWallet.value) {
        return formatWalletMoney(0, defaultCurrency.value);
    }

    return formatWalletMoney(selectedWallet.value.balance, selectedWallet.value.currency);
});
const loyalty = computed(() => props.user.loyalty ?? {
    current_level: 0,
    current_tier: null,
    next_tier: null,
    progress_to_next_level: {
        percentage: 0,
        current_metrics: {
            lifetime_orders_count: 0,
            completed_orders_count: 0,
            lifetime_spend: '0.00',
            period_orders_count: 0,
            period_spend: '0.00',
        },
    },
    benefits_unlocked: [],
    history: [],
    last_calculated_at: null,
});
const supportIndexLink = computed(() => route('admin.support.index', props.user.email ? { search: props.user.email } : {}));
const activeSupportTicketLink = computed(() => activeSupportTicket.value
    ? route('admin.support.show', activeSupportTicket.value.id)
    : supportIndexLink.value);
const activeTab = ref('overview');
const showMoreTabs = ref(false);
const showAccountMenu = ref(false);

const primaryWorkspaceTabs = computed(() => {
    if (!isCustomerProfile.value) {
        return [
            { id: 'overview', label: t('Overview'), count: 0 },
            { id: 'activity', label: t('Activity'), count: crm.value.stats.timeline_count },
            { id: 'access', label: t('Access'), count: props.user.permissions.length },
        ];
    }

    const tabs = [
        { id: 'overview', label: t('Overview'), count: 0 },
        { id: 'orders', label: t('Orders'), count: props.user.recent_orders.length },
        {
            id: 'finance',
            label: t('Finance'),
            count: props.user.financial_transactions.length + crm.value.wallets.length,
        },
    ];

    if (canViewSupport.value) {
        tabs.push({ id: 'support', label: t('Support'), count: activeSupportTicketCount.value });
    }

    tabs.push({ id: 'activity', label: t('Activity'), count: crm.value.stats.timeline_count });

    return tabs;
});

const moreWorkspaceTabs = computed(() => {
    if (!isCustomerProfile.value) {
        return [
            { id: 'sessions', label: t('Sessions'), count: crm.value.stats.login_count },
        ];
    }

    const tabs = [
        { id: 'searches', label: t('Searches'), count: crm.value.stats.search_count + crm.value.stats.price_alert_count },
        { id: 'notifications', label: t('Notifications'), count: crm.value.stats.notification_count },
        { id: 'sessions', label: t('Sessions'), count: crm.value.stats.login_count },
        { id: 'profile', label: t('Travel profile'), count: crm.value.stats.saved_passenger_count + crm.value.stats.favorite_count },
    ];

    if (canViewLoyalty.value) {
        tabs.push({ id: 'loyalty', label: t('Loyalty'), count: loyalty.value.history.length });
    }

    return tabs;
});

const workspaceTabs = computed(() => [...primaryWorkspaceTabs.value, ...moreWorkspaceTabs.value]);

const validTabIds = computed(() => workspaceTabs.value.map((tab) => tab.id));

const isMoreTabActive = computed(() => moreWorkspaceTabs.value.some((tab) => tab.id === activeTab.value));

const summaryMetricCards = computed(() => {
    if (!isCustomerProfile.value) {
        return [
            {
                id: 'sessions',
                label: t('Logins'),
                value: crm.value.stats.login_count,
            },
            {
                id: 'activity',
                label: t('Activity'),
                value: crm.value.stats.timeline_count,
            },
            {
                id: 'access',
                label: t('Access'),
                value: props.user.permissions.length,
            },
        ];
    }

    return [
        {
            id: 'orders',
            label: t('Orders'),
            value: props.user.recent_orders.length,
        },
        {
            id: 'support',
            label: t('Support'),
            value: crm.value.stats.ticket_count || activeSupportTicketCount.value,
        },
        {
            id: 'finance',
            label: t('Wallet'),
            value: primaryWalletBalanceLabel.value,
        },
        {
            id: 'activity',
            label: t('Activity'),
            value: crm.value.stats.timeline_count,
        },
    ].filter((metric) => metric.id !== 'support' || canViewSupport.value);
});

const normalizeTab = (value) => {
    if (value && validTabIds.value.includes(value)) {
        return value;
    }

    return 'overview';
};

const replaceHash = (tabId) => {
    if (typeof window === 'undefined') {
        return;
    }

    const nextTab = normalizeTab(tabId);
    const nextUrl = `${window.location.pathname}${window.location.search}#${nextTab}`;
    window.history.replaceState(window.history.state, '', nextUrl);
};

const syncTabFromHash = () => {
    if (typeof window === 'undefined') {
        return;
    }

    activeTab.value = normalizeTab(window.location.hash.replace('#', ''));
};

const walletBalanceLabel = computed(() => {
    const balance = props.user.financial_summary?.wallet_balance;
    const currency = props.user.financial_summary?.currency || defaultCurrency.value;

    if (balance === null || balance === undefined) {
        return t('Not available');
    }

    return new Intl.NumberFormat(locale.value, {
        style: 'currency',
        currency,
    }).format(Number(balance));
});

const startAddMoney = (walletId = null, currency = null) => {
    const chosenCurrency = String(
        currency
        || selectedWallet.value?.currency
        || depositCurrency.value
        || defaultCurrency.value
        || 'LYD',
    ).toUpperCase();

    if (walletId) {
        router.visit(`${route('admin.customer-wallets.show', walletId)}?action=add-money`);

        return;
    }

    const existingWallet = (crm.value.wallets ?? []).find(
        (wallet) => String(wallet.currency).toUpperCase() === chosenCurrency,
    );

    if (existingWallet?.id) {
        router.visit(`${route('admin.customer-wallets.show', existingWallet.id)}?action=add-money`);

        return;
    }

    depositCurrency.value = chosenCurrency;
    depositForm.currency = chosenCurrency;
    depositForm.amount = '';
    depositForm.note = '';
    showDepositModal.value = true;
};

const closeDepositModal = () => {
    showDepositModal.value = false;
};

const submitFirstDeposit = async () => {
    const amount = Number(depositForm.amount);

    if (!Number.isFinite(amount) || amount <= 0) {
        return;
    }

    depositForm.currency = depositCurrency.value;
    depositForm.post(route('admin.users.customer-wallet.deposit', props.user.id), {
        preserveScroll: true,
        onSuccess: () => {
            showDepositModal.value = false;
            depositForm.reset();
        },
    });
};

const formatDateTime = (value) => {
    if (!value) {
        return t('Not available');
    }

    return new Intl.DateTimeFormat(locale.value, {
        dateStyle: 'medium',
        timeStyle: 'short',
    }).format(new Date(value));
};

const formatValueLabel = (value) => {
    if (!value) {
        return t('Not available');
    }

    const normalized = String(value).replaceAll('_', ' ').trim();
    const lowerCased = normalized.toLowerCase();
    const titleCased = normalized.replace(/\b\w/g, (letter) => letter.toUpperCase());
    const lowerTranslation = t(lowerCased);

    if (lowerTranslation !== lowerCased) {
        return lowerTranslation;
    }

    const titleTranslation = t(titleCased);

    if (titleTranslation !== titleCased) {
        return titleTranslation;
    }

    return titleCased;
};

const updatePushStatusLabel = (status) => {
    if (status === 'will_receive') {
        return t('Will receive the next app-update push');
    }

    if (status === 'already_latest') {
        return t('Already on the latest APK — update push is skipped');
    }

    if (status === 'no_token') {
        return t('No FCM token — update push cannot be sent');
    }

    if (status === 'inactive') {
        return t('Inactive device — update push is skipped');
    }

    return t('Latest APK is not published yet');
};

const updatePushStatusClass = (status) => {
    if (status === 'will_receive') {
        return 'text-amber-700';
    }

    if (status === 'already_latest') {
        return 'text-emerald-700';
    }

    if (status === 'no_token' || status === 'inactive') {
        return 'text-rose-700';
    }

    return 'text-slate-600';
};

const conversationStateLabel = (value) => {
    if (value === 'waiting_for_support') {
        return t('Waiting for support');
    }

    if (value === 'waiting_for_customer') {
        return t('Waiting for customer');
    }

    return t('No conversation state');
};

const bubbleTone = (senderType) => (senderType === 'user'
    ? 'bg-slate-950 text-white'
    : 'border border-slate-200 bg-slate-50 text-slate-900');

const metaTone = (senderType) => (senderType === 'user' ? 'text-slate-300' : 'text-slate-500');

const toggleStatus = async () => {
    const actionLabel = props.user.is_active ? t('deactivate') : t('activate');

    if (!await confirm({
        title: 'Confirm action',
        message: t('Do you want to :action :name?', { action: actionLabel, name: props.user.full_name }),
        confirmLabel: 'Confirm',
    })) {
        return;
    }

    router.post(route('admin.users.toggle-status', props.user.id), {}, {
        preserveScroll: true,
    });
};

const deleteTeamMember = async () => {
    if (!await confirm({
        title: t('Delete team member'),
        message: t('Permanently delete :name from the team? This cannot be undone.', { name: props.user.full_name }),
        confirmLabel: 'Delete',
        variant: 'danger',
    })) {
        return;
    }

    router.delete(route('admin.users.destroy', props.user.id));
};

const changeTab = (tabId) => {
    activeTab.value = normalizeTab(tabId);
    replaceHash(activeTab.value);
    showMoreTabs.value = isMoreTabActive.value;
    showAccountMenu.value = false;
};

onMounted(() => {
    syncTabFromHash();

    if (typeof window !== 'undefined') {
        window.addEventListener('hashchange', syncTabFromHash);

        const params = new URLSearchParams(window.location.search);
        const action = params.get('action');
        const currency = String(params.get('currency') || defaultCurrency.value || 'LYD').toUpperCase();

        if (params.get('tab') === 'finance' || action === 'deposit') {
            activeTab.value = 'finance';
        }

        if (action === 'deposit' && canManageCustomerWallets.value) {
            depositCurrency.value = currency;
            depositForm.currency = currency;
            showDepositModal.value = true;
        }
    }
});

onBeforeUnmount(() => {
    if (typeof window !== 'undefined') {
        window.removeEventListener('hashchange', syncTabFromHash);
    }
});
</script>

<template>
    <Head :title="`${t(isCustomerProfile ? 'Customer' : 'Team member')} ${user.full_name}`" />

    <AdminLayout
        :title="profileTitle"
        :description="profileDescription"
        :eyebrow="profileEyebrow"
    >
        <section class="space-y-5">
            <div class="relative z-20 rounded-2xl border border-slate-200 bg-white shadow-sm">
                <div class="border-b border-slate-200 px-5 py-4">
                    <div class="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
                        <div class="flex flex-wrap items-center gap-2">
                            <UserStatusBadge :active="user.is_active" />
                            <AccountTypeBadge :account-type="user.account_type" />
                            <RoleBadge v-if="!isCustomerProfile" :role="user.role" />
                            <span class="text-sm text-slate-500">{{ user.email }}</span>
                        </div>

                        <div class="flex flex-wrap items-center gap-2">
                            <Link
                                :href="route(directoryRoute)"
                                class="rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-sm font-medium text-slate-700 transition hover:bg-slate-50"
                            >
                                {{ backArrow }} {{ directoryLabel }}
                            </Link>
                            <Link
                                v-if="canUpdateUsers && !isCustomerProfile"
                                :href="route('admin.users.edit', user.id)"
                                class="rounded-xl bg-slate-950 px-3.5 py-2.5 text-sm font-medium text-white transition hover:bg-slate-800"
                            >
                                {{ t('Edit user') }}
                            </Link>
                            <Link
                                v-if="canUpdateUsers && isCustomerProfile"
                                :href="route('admin.customers.edit', user.id)"
                                class="rounded-xl bg-slate-950 px-3.5 py-2.5 text-sm font-medium text-white transition hover:bg-slate-800"
                            >
                                {{ t('Edit identity') }}
                            </Link>
                            <div v-if="canUpdateUsers" class="relative z-40">
                                <button
                                    type="button"
                                    class="rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-sm font-medium text-slate-700 transition hover:bg-slate-50"
                                    @click="showAccountMenu = !showAccountMenu; showMoreTabs = false"
                                >
                                    {{ t('Account') }}
                                </button>
                                <div
                                    v-if="showAccountMenu"
                                    class="absolute end-0 z-50 mt-2 w-56 rounded-xl border border-slate-200 bg-white py-1 shadow-xl"
                                >
                                    <button
                                        type="button"
                                        class="block w-full px-4 py-2.5 text-start text-sm text-slate-700 transition hover:bg-slate-50"
                                        @click="toggleStatus(); showAccountMenu = false"
                                    >
                                        {{ user.is_active ? t('Deactivate account') : t('Activate account') }}
                                    </button>
                                    <button
                                        v-if="canDeleteTeamMember"
                                        type="button"
                                        class="block w-full px-4 py-2.5 text-start text-sm text-rose-700 transition hover:bg-rose-50"
                                        @click="deleteTeamMember(); showAccountMenu = false"
                                    >
                                        {{ t('Delete team member') }}
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div
                        class="mt-4 grid gap-2 sm:grid-cols-2"
                        :class="summaryMetricCards.length >= 4 ? 'xl:grid-cols-4' : 'xl:grid-cols-3'"
                    >
                        <button
                            v-for="metric in summaryMetricCards"
                            :key="metric.id"
                            type="button"
                            class="rounded-xl border px-3.5 py-3 text-start transition"
                            :class="activeTab === metric.id
                                ? 'border-[#2f6db8]/35 bg-[#2f6db8]/5'
                                : 'border-slate-200 bg-slate-50 hover:bg-white'"
                            @click="changeTab(metric.id)"
                        >
                            <p class="text-[11px] font-semibold uppercase tracking-[0.16em] text-slate-500">{{ metric.label }}</p>
                            <p class="mt-1 text-xl font-semibold tabular-nums text-slate-950">{{ metric.value }}</p>
                        </button>
                    </div>
                </div>

                <div class="relative z-30 px-3 py-3">
                    <nav class="flex flex-wrap items-center gap-1.5">
                        <button
                            v-for="tab in primaryWorkspaceTabs"
                            :key="tab.id"
                            type="button"
                            class="inline-flex shrink-0 items-center gap-2 rounded-xl px-3.5 py-2.5 text-sm font-medium transition"
                            :class="activeTab === tab.id ? 'bg-slate-950 text-white shadow-sm' : 'bg-slate-50 text-slate-600 hover:bg-slate-100'"
                            @click="changeTab(tab.id)"
                        >
                            <span>{{ tab.label }}</span>
                            <span
                                v-if="tab.count"
                                class="rounded-full px-2 py-0.5 text-xs"
                                :class="activeTab === tab.id ? 'bg-white/10 text-white' : 'bg-white text-slate-500'"
                            >
                                {{ tab.count }}
                            </span>
                        </button>

                        <div v-if="moreWorkspaceTabs.length" class="relative">
                            <button
                                type="button"
                                class="inline-flex shrink-0 items-center gap-2 rounded-xl px-3.5 py-2.5 text-sm font-medium transition"
                                :class="isMoreTabActive || showMoreTabs ? 'bg-slate-950 text-white shadow-sm' : 'bg-slate-50 text-slate-600 hover:bg-slate-100'"
                                @click="showMoreTabs = !showMoreTabs; showAccountMenu = false"
                            >
                                {{ t('More') }}
                            </button>
                            <div
                                v-if="showMoreTabs"
                                class="absolute start-0 top-full z-50 mt-1 w-56 rounded-xl border border-slate-200 bg-white py-1 shadow-xl"
                            >
                                <button
                                    v-for="tab in moreWorkspaceTabs"
                                    :key="tab.id"
                                    type="button"
                                    class="flex w-full items-center justify-between gap-3 px-4 py-2.5 text-start text-sm transition hover:bg-slate-50"
                                    :class="activeTab === tab.id ? 'bg-slate-50 font-medium text-slate-950' : 'text-slate-700'"
                                    @click="changeTab(tab.id)"
                                >
                                    <span>{{ tab.label }}</span>
                                    <span class="rounded-full bg-slate-100 px-2 py-0.5 text-xs text-slate-500">{{ tab.count }}</span>
                                </button>
                            </div>
                        </div>
                    </nav>
                </div>
            </div>

            <div v-if="activeTab === 'overview'" class="relative z-0 grid gap-4 xl:grid-cols-[minmax(0,1.35fr)_minmax(0,0.85fr)]">
                <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                    <div class="flex items-center justify-between gap-3">
                        <h3 class="text-base font-semibold text-slate-950">{{ t('Personal details') }}</h3>
                        <Link
                            v-if="canUpdateUsers && isCustomerProfile"
                            :href="route('admin.customers.edit', user.id)"
                            class="text-sm font-medium text-[#2f6db8] hover:text-[#255991]"
                        >
                            {{ t('Edit identity') }}
                        </Link>
                    </div>

                    <dl class="mt-4 grid gap-x-6 gap-y-4 sm:grid-cols-2">
                        <div>
                            <dt class="text-xs font-medium text-slate-500">{{ t('Full name') }}</dt>
                            <dd class="mt-1 text-sm font-medium text-slate-900">{{ user.full_name }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium text-slate-500">{{ t('Email') }}</dt>
                            <dd class="mt-1 break-all text-sm text-slate-900">{{ user.email }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium text-slate-500">{{ t('Phone') }}</dt>
                            <dd class="mt-1 text-sm text-slate-900">{{ user.phone || '—' }}</dd>
                        </div>
                        <div v-if="!isCustomerProfile">
                            <dt class="text-xs font-medium text-slate-500">{{ t('Role') }}</dt>
                            <dd class="mt-1 text-sm text-slate-900">{{ user.role?.label ? t(user.role.label) : t('No role assigned') }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium text-slate-500">{{ t('Created at') }}</dt>
                            <dd class="mt-1 text-sm text-slate-900">{{ formatDateTime(user.created_at) }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium text-slate-500">{{ t('Last login') }}</dt>
                            <dd class="mt-1 text-sm text-slate-900">{{ formatDateTime(user.last_login_at) }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium text-slate-500">{{ t('Preferred language') }}</dt>
                            <dd class="mt-1 text-sm text-slate-900">{{ user.preferred_locale ? formatValueLabel(user.preferred_locale) : '—' }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium text-slate-500">{{ t('Phone verification') }}</dt>
                            <dd class="mt-1 text-sm text-slate-900">{{ user.phone_verified_at ? formatDateTime(user.phone_verified_at) : t('Not verified') }}</dd>
                        </div>
                    </dl>

                    <div class="mt-5 grid gap-2 border-t border-slate-100 pt-4 sm:grid-cols-2">
                        <div class="rounded-xl bg-slate-50 px-3.5 py-3">
                            <p class="text-xs font-medium text-slate-500">{{ t('Email') }}</p>
                            <p class="mt-1 text-sm font-medium text-slate-900">
                                {{ user.email_verified_at ? t('Verified') : t('Email not verified') }}
                            </p>
                        </div>
                        <div class="rounded-xl bg-slate-50 px-3.5 py-3">
                            <p class="text-xs font-medium text-slate-500">{{ t('Logins') }}</p>
                            <p class="mt-1 text-sm font-medium text-slate-900">{{ crm.stats.login_count }}</p>
                        </div>
                        <div v-if="isCustomerProfile && canViewLoyalty" class="rounded-xl bg-slate-50 px-3.5 py-3 sm:col-span-2">
                            <p class="text-xs font-medium text-slate-500">{{ t('Loyalty') }}</p>
                            <p class="mt-1 text-sm font-medium text-slate-900">
                                {{ loyalty.current_tier ? `${loyalty.current_tier.name} · ${t('Level')} ${loyalty.current_level}` : t('No loyalty tier assigned yet.') }}
                            </p>
                        </div>
                    </div>
                </div>

                <div class="space-y-4">
                    <div
                        v-if="isCustomerProfile && (canDepositToWallet || canViewCustomerWallets)"
                        class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm"
                    >
                        <div class="flex items-center justify-between gap-3">
                            <h3 class="text-base font-semibold text-slate-950">{{ t('Wallet') }}</h3>
                            <div class="flex items-center gap-1.5">
                                <button
                                    v-if="canDepositToWallet"
                                    type="button"
                                    class="group relative inline-flex h-9 w-9 items-center justify-center rounded-xl border border-emerald-200 bg-emerald-50 text-emerald-700 transition hover:bg-emerald-100"
                                    :aria-label="t('Deposit')"
                                    @click="startAddMoney(selectedWallet?.id)"
                                >
                                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 6v12M6 12h12" />
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                                    </svg>
                                    <span class="pointer-events-none absolute -bottom-9 start-1/2 z-20 -translate-x-1/2 whitespace-nowrap rounded-md bg-slate-950 px-2 py-1 text-[11px] font-medium text-white opacity-0 shadow-lg transition group-hover:opacity-100 rtl:translate-x-1/2">
                                        {{ t('Deposit') }}{{ selectedWallet ? ` (${selectedWallet.currency})` : '' }}
                                    </span>
                                </button>
                                <Link
                                    v-if="canViewCustomerWallets && selectedWallet"
                                    :href="route('admin.customer-wallets.show', selectedWallet.id)"
                                    class="group relative inline-flex h-9 w-9 items-center justify-center rounded-xl border border-slate-200 bg-white text-slate-700 transition hover:bg-slate-50"
                                    :aria-label="t('View ledger')"
                                >
                                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h10" />
                                    </svg>
                                    <span class="pointer-events-none absolute -bottom-9 start-1/2 z-20 -translate-x-1/2 whitespace-nowrap rounded-md bg-slate-950 px-2 py-1 text-[11px] font-medium text-white opacity-0 shadow-lg transition group-hover:opacity-100 rtl:translate-x-1/2">
                                        {{ t('View ledger') }}
                                    </span>
                                </Link>
                            </div>
                        </div>

                        <div v-if="crm.wallets.length" class="mt-3 flex flex-wrap gap-1.5">
                            <button
                                v-for="wallet in crm.wallets"
                                :key="wallet.id"
                                type="button"
                                class="rounded-lg px-2.5 py-1 text-xs font-semibold transition"
                                :class="selectedWallet?.id === wallet.id
                                    ? 'bg-slate-950 text-white'
                                    : 'bg-slate-100 text-slate-700 hover:bg-slate-200'"
                                @click="selectedWalletCurrency = wallet.currency"
                            >
                                {{ wallet.currency }}
                            </button>
                        </div>

                        <p class="mt-3 text-2xl font-semibold tabular-nums text-slate-950">
                            {{ primaryWalletBalanceLabel }}
                        </p>
                        <p class="mt-1 text-sm text-slate-500">
                            <template v-if="selectedWallet">
                                {{ selectedWallet.wallet_number }} · {{ formatValueLabel(selectedWallet.status) }}
                            </template>
                            <template v-else>
                                {{ t('No wallet yet') }}
                            </template>
                        </p>
                    </div>

                    <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                        <h3 class="text-base font-semibold text-slate-950">{{ t('Quick links') }}</h3>
                        <div class="mt-3 space-y-1.5">
                            <button
                                v-if="isCustomerProfile"
                                type="button"
                                class="flex w-full items-center justify-between rounded-xl px-3 py-2.5 text-sm text-slate-700 transition hover:bg-slate-50"
                                @click="changeTab('orders')"
                            >
                                <span>{{ t('Orders') }}</span>
                                <span class="font-medium text-slate-950">{{ user.recent_orders.length }}</span>
                            </button>
                            <button
                                v-if="isCustomerProfile"
                                type="button"
                                class="flex w-full items-center justify-between rounded-xl px-3 py-2.5 text-sm text-slate-700 transition hover:bg-slate-50"
                                @click="changeTab('finance')"
                            >
                                <span>{{ t('Finance') }}</span>
                                <span class="font-medium text-slate-950">{{ walletBalanceLabel }}</span>
                            </button>
                            <button
                                v-if="isCustomerProfile && canViewSupport"
                                type="button"
                                class="flex w-full items-center justify-between rounded-xl px-3 py-2.5 text-sm text-slate-700 transition hover:bg-slate-50"
                                @click="changeTab('support')"
                            >
                                <span>{{ t('Support') }}</span>
                                <span class="font-medium text-slate-950">{{ crm.stats.ticket_count || activeSupportTicketCount }}</span>
                            </button>
                            <button
                                type="button"
                                class="flex w-full items-center justify-between rounded-xl px-3 py-2.5 text-sm text-slate-700 transition hover:bg-slate-50"
                                @click="changeTab('activity')"
                            >
                                <span>{{ t('Activity') }}</span>
                                <span class="font-medium text-slate-950">{{ crm.stats.timeline_count }}</span>
                            </button>
                            <button
                                v-if="!isCustomerProfile"
                                type="button"
                                class="flex w-full items-center justify-between rounded-xl px-3 py-2.5 text-sm text-slate-700 transition hover:bg-slate-50"
                                @click="changeTab('access')"
                            >
                                <span>{{ t('Access') }}</span>
                                <span class="font-medium text-slate-950">{{ user.permissions.length }}</span>
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <div v-else-if="activeTab === 'orders'" class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 px-5 py-4">
                    <h3 class="text-base font-semibold text-slate-950">{{ t('Latest orders') }}</h3>
                    <Link
                        v-if="canViewOrders"
                        :href="route('admin.orders.index', user.email ? { search: user.email } : {})"
                        class="rounded-xl border border-slate-200 px-3.5 py-2 text-sm font-medium text-slate-700 transition hover:bg-slate-50"
                    >
                        {{ t('Open orders desk') }}
                    </Link>
                </div>

                <div class="hidden overflow-x-auto md:block">
                    <table class="admin-data-table min-w-full divide-y divide-slate-200 text-sm">
                        <thead class="bg-slate-50 text-xs font-semibold uppercase tracking-wide text-slate-500">
                            <tr>
                                <th class="px-4 py-3">{{ t('Reference') }}</th>
                                <th class="px-4 py-3">{{ t('Service') }}</th>
                                <th class="px-4 py-3">{{ t('Status') }}</th>
                                <th class="px-4 py-3">{{ t('Payment') }}</th>
                                <th class="px-4 py-3">{{ t('Amount') }}</th>
                                <th class="px-4 py-3">{{ t('Date') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 text-slate-700">
                            <tr
                                v-for="order in user.recent_orders"
                                :key="order.id"
                                class="transition"
                                :class="canViewOrders ? 'cursor-pointer hover:bg-[#2f6db8]/5' : ''"
                                @click="canViewOrders && router.visit(route('admin.orders.show', order.id))"
                            >
                                <td class="px-4 py-3 font-medium text-slate-950">{{ order.booking_reference }}</td>
                                <td class="px-4 py-3">{{ formatValueLabel(order.service_type) }}</td>
                                <td class="px-4 py-3">{{ formatValueLabel(order.status) }}</td>
                                <td class="px-4 py-3">{{ formatValueLabel(order.payment_status) }}</td>
                                <td class="px-4 py-3 tabular-nums">{{ order.amount }} {{ order.currency }}</td>
                                <td class="px-4 py-3 text-slate-500">{{ formatDateTime(order.created_at) }}</td>
                            </tr>
                            <tr v-if="user.recent_orders.length === 0">
                                <td colspan="6" class="px-4 py-8 text-center text-sm text-slate-500">
                                    {{ t('No orders recorded for this user yet.') }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div class="divide-y divide-slate-100 md:hidden">
                    <component
                        :is="canViewOrders ? Link : 'div'"
                        v-for="order in user.recent_orders"
                        :key="`mobile-order-${order.id}`"
                        :href="canViewOrders ? route('admin.orders.show', order.id) : undefined"
                        class="block px-4 py-4"
                    >
                        <div class="flex items-start justify-between gap-3">
                            <div>
                                <p class="font-medium text-slate-950">{{ order.booking_reference }}</p>
                                <p class="mt-1 text-sm text-slate-600">{{ formatValueLabel(order.service_type) }} · {{ formatValueLabel(order.status) }}</p>
                            </div>
                            <p class="text-sm font-medium tabular-nums text-slate-950">{{ order.amount }} {{ order.currency }}</p>
                        </div>
                        <p class="mt-2 text-xs text-slate-500">{{ formatDateTime(order.created_at) }}</p>
                    </component>
                    <p v-if="user.recent_orders.length === 0" class="px-4 py-8 text-center text-sm text-slate-500">
                        {{ t('No orders recorded for this user yet.') }}
                    </p>
                </div>
            </div>

            <div v-else-if="activeTab === 'finance'" class="space-y-4">
                <div v-if="crm.wallets.length" class="space-y-3">
                    <div
                        v-for="wallet in crm.wallets"
                        :key="wallet.id"
                        class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm"
                    >
                        <div class="flex flex-col gap-4 p-5 sm:flex-row sm:items-center sm:justify-between">
                            <div>
                                <p class="text-2xl font-semibold tabular-nums text-slate-950">{{ formatWalletMoney(wallet.balance, wallet.currency) }}</p>
                                <p class="mt-1 text-sm text-slate-500">{{ wallet.currency }} · {{ wallet.wallet_number }}</p>
                            </div>
                            <div class="flex flex-wrap gap-1.5">
                                <button
                                    v-if="canManageCustomerWallets"
                                    type="button"
                                    class="group relative inline-flex h-10 w-10 items-center justify-center rounded-xl border border-emerald-200 bg-emerald-50 text-emerald-700 transition hover:bg-emerald-100"
                                    :aria-label="t('Deposit')"
                                    @click="startAddMoney(wallet.id)"
                                >
                                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 6v12M6 12h12" />
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                                    </svg>
                                    <span class="pointer-events-none absolute -bottom-9 start-1/2 z-20 -translate-x-1/2 whitespace-nowrap rounded-md bg-slate-950 px-2 py-1 text-[11px] font-medium text-white opacity-0 shadow-lg transition group-hover:opacity-100 rtl:translate-x-1/2">
                                        {{ t('Deposit') }}
                                    </span>
                                </button>
                                <Link
                                    v-if="canViewCustomerWallets"
                                    :href="route('admin.customer-wallets.show', wallet.id)"
                                    class="group relative inline-flex h-10 w-10 items-center justify-center rounded-xl border border-slate-200 bg-white text-slate-700 transition hover:bg-slate-50"
                                    :aria-label="t('View ledger')"
                                >
                                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h10" />
                                    </svg>
                                    <span class="pointer-events-none absolute -bottom-9 start-1/2 z-20 -translate-x-1/2 whitespace-nowrap rounded-md bg-slate-950 px-2 py-1 text-[11px] font-medium text-white opacity-0 shadow-lg transition group-hover:opacity-100 rtl:translate-x-1/2">
                                        {{ t('View ledger') }}
                                    </span>
                                </Link>
                            </div>
                        </div>
                        <div v-if="wallet.transactions.length" class="space-y-2 border-t border-slate-100 px-5 py-4">
                            <div
                                v-for="transaction in wallet.transactions.slice(0, 5)"
                                :key="transaction.id"
                                class="flex flex-wrap items-center justify-between gap-3 text-sm"
                            >
                                <p class="min-w-0 truncate text-slate-700">{{ transaction.summary || formatValueLabel(transaction.type) }}</p>
                                <div class="flex shrink-0 items-center gap-3">
                                    <span class="tabular-nums font-medium text-slate-950">{{ transaction.signed_amount }} {{ transaction.currency }}</span>
                                    <span class="text-xs text-slate-400">{{ formatDateTime(transaction.created_at) }}</span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div
                    v-else-if="canManageCustomerWallets"
                    class="rounded-2xl border border-dashed border-slate-200 bg-white p-5"
                >
                    <p class="text-base font-semibold text-slate-950">{{ t('No wallet yet') }}</p>
                    <div class="mt-3 flex flex-wrap gap-2">
                        <button
                            v-for="code in supportedDepositCurrencies"
                            :key="`deposit-currency-${code}`"
                            type="button"
                            class="rounded-lg px-2.5 py-1 text-xs font-semibold transition"
                            :class="depositCurrency === code
                                ? 'bg-slate-950 text-white'
                                : 'bg-slate-100 text-slate-700 hover:bg-slate-200'"
                            @click="depositCurrency = code"
                        >
                            {{ code }}
                        </button>
                    </div>
                    <button
                        type="button"
                        class="mt-4 inline-flex items-center justify-center rounded-xl bg-[#2f6db8] px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-[#255991]"
                        @click="startAddMoney(null, depositCurrency)"
                    >
                        {{ t('Deposit') }} ({{ depositCurrency }})
                    </button>
                </div>

                <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                    <div class="flex flex-wrap items-end justify-between gap-3">
                        <div>
                            <h3 class="text-base font-semibold text-slate-950">{{ t('Financial transactions') }}</h3>
                            <p class="mt-1 text-sm text-slate-500">{{ t('Order payments total') }}: <span class="font-semibold text-slate-900">{{ walletBalanceLabel }}</span></p>
                        </div>
                    </div>
                    <div class="mt-4 space-y-2">
                        <div
                            v-for="transaction in user.financial_transactions"
                            :key="transaction.id"
                            class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 py-3 first:border-t-0 first:pt-0"
                        >
                            <div class="min-w-0">
                                <p class="truncate text-sm font-medium text-slate-900">{{ formatValueLabel(transaction.type) }}</p>
                                <p class="mt-0.5 text-xs text-slate-500">{{ t('Order') }} #{{ transaction.order_id }} · {{ formatDateTime(transaction.created_at) }}</p>
                            </div>
                            <p class="shrink-0 text-sm font-semibold tabular-nums text-slate-950">{{ transaction.amount }} {{ transaction.currency }}</p>
                        </div>
                        <p v-if="user.financial_transactions.length === 0" class="text-sm text-slate-500">{{ t('No financial transactions recorded for this user yet.') }}</p>
                    </div>
                </div>
            </div>

            <div v-else-if="activeTab === 'activity'" class="space-y-4">
                <div class="flex flex-wrap gap-2">
                    <button
                        v-for="filter in activityFilters"
                        :key="filter.id"
                        type="button"
                        class="rounded-full px-4 py-2 text-sm font-medium transition"
                        :class="activityFilter === filter.id ? 'bg-slate-950 text-white' : 'bg-white text-slate-600 ring-1 ring-slate-200 hover:bg-slate-50'"
                        @click="activityFilter = filter.id"
                    >
                        {{ filter.label }}
                    </button>
                </div>
                <SystemTimeline
                    :events="filteredTimeline"
                    title="Customer activity"
                    description="Recent account activity for this customer."
                    empty-text="No tracked activity recorded for this user yet."
                />
            </div>

            <div v-else-if="activeTab === 'searches'" class="grid gap-6 xl:grid-cols-2">
                <div class="rounded-3xl border border-slate-200 bg-white p-6 shadow-sm">
                    <h3 class="text-lg font-semibold text-slate-950">{{ t('Product searches') }}</h3>
                    <p class="mt-2 text-sm text-slate-600">{{ t('Flights, hotels, insurance, and eSIM lookups — including abandoned and converted searches.') }}</p>
                    <div class="mt-5 space-y-4">
                        <div
                            v-for="search in crm.searches"
                            :key="search.id"
                            class="rounded-2xl border border-slate-200 p-4"
                        >
                            <div class="flex flex-wrap items-start justify-between gap-4">
                                <div>
                                    <div class="flex flex-wrap items-center gap-2">
                                        <span class="rounded-full bg-slate-100 px-2.5 py-0.5 text-[11px] font-semibold uppercase tracking-[0.14em] text-slate-700">
                                            {{ formatValueLabel(search.product_type || 'flight') }}
                                        </span>
                                        <p class="font-medium text-slate-900">{{ search.summary || search.route }}</p>
                                    </div>
                                    <p class="mt-2 text-sm text-slate-600">
                                        {{ search.departure_date || t('No date') }}
                                        <span v-if="search.return_date"> {{ forwardArrow }} {{ search.return_date }}</span>
                                        <span v-if="search.last_seen_price"> · {{ search.last_seen_price }} {{ search.currency }}</span>
                                        <span v-if="search.search_count > 1"> · ×{{ search.search_count }}</span>
                                    </p>
                                </div>
                                <span class="rounded-full bg-slate-100 px-3 py-1 text-xs font-semibold uppercase tracking-[0.18em] text-slate-700">
                                    {{ formatValueLabel(search.status) }}
                                </span>
                            </div>
                            <p class="mt-3 text-xs uppercase tracking-[0.16em] text-slate-500">{{ formatDateTime(search.last_searched_at) }}</p>
                        </div>
                        <p v-if="crm.searches.length === 0" class="text-sm text-slate-500">{{ t('No searches recorded for this customer yet.') }}</p>
                    </div>
                </div>

                <div class="space-y-6">
                    <div class="rounded-3xl border border-slate-200 bg-white p-6 shadow-sm">
                        <h3 class="text-lg font-semibold text-slate-950">{{ t('Price alerts') }}</h3>
                        <div class="mt-5 space-y-4">
                            <div
                                v-for="alert in crm.price_alerts"
                                :key="alert.id"
                                class="rounded-2xl border border-slate-200 p-4"
                            >
                                <div class="flex flex-wrap items-start justify-between gap-4">
                                    <div>
                                        <p class="font-medium text-slate-900">{{ alert.route }}</p>
                                        <p class="mt-2 text-sm text-slate-600">{{ t('Target') }}: {{ alert.target_price }} {{ alert.currency }}</p>
                                    </div>
                                    <span class="rounded-full px-3 py-1 text-xs font-semibold uppercase tracking-[0.18em]" :class="alert.is_active ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-600'">
                                        {{ alert.is_active ? t('Active') : t('Inactive') }}
                                    </span>
                                </div>
                                <p class="mt-3 text-xs uppercase tracking-[0.16em] text-slate-500">
                                    {{ alert.last_triggered_at ? t('Last hit :date', { date: formatDateTime(alert.last_triggered_at) }) : t('Not triggered yet') }}
                                </p>
                            </div>
                            <p v-if="crm.price_alerts.length === 0" class="text-sm text-slate-500">{{ t('No price alerts set by this customer.') }}</p>
                        </div>
                    </div>

                    <div class="rounded-3xl border border-slate-200 bg-white p-6 shadow-sm">
                        <h3 class="text-lg font-semibold text-slate-950">{{ t('AI travel searches') }}</h3>
                        <div class="mt-5 space-y-4">
                            <div
                                v-for="log in crm.ai_searches"
                                :key="log.id"
                                class="rounded-2xl border border-slate-200 p-4"
                            >
                                <p class="font-medium text-slate-900">{{ formatValueLabel(log.intent || log.mode || 'AI') }}</p>
                                <p class="mt-2 text-sm text-slate-600">{{ log.message || t('No prompt stored.') }}</p>
                                <p class="mt-3 text-xs uppercase tracking-[0.16em] text-slate-500">{{ formatDateTime(log.created_at) }}</p>
                            </div>
                            <p v-if="crm.ai_searches.length === 0" class="text-sm text-slate-500">{{ t('No AI travel searches recorded yet.') }}</p>
                        </div>
                    </div>
                </div>
            </div>

            <div v-else-if="activeTab === 'notifications'" class="grid gap-6 xl:grid-cols-2">
                <div class="rounded-3xl border border-slate-200 bg-white p-6 shadow-sm">
                    <h3 class="text-lg font-semibold text-slate-950">{{ t('Passenger inbox') }}</h3>
                    <p class="mt-2 text-sm text-slate-600">{{ t('What was sent to this customer and whether they opened it.') }}</p>
                    <div class="mt-5 space-y-4">
                        <div
                            v-for="notification in crm.notifications"
                            :key="notification.id"
                            class="rounded-2xl border border-slate-200 p-4"
                        >
                            <div class="flex flex-wrap items-start justify-between gap-4">
                                <div>
                                    <p class="font-medium text-slate-900">{{ notification.title || formatValueLabel(notification.template_code) }}</p>
                                    <p class="mt-2 text-sm text-slate-600">{{ notification.message }}</p>
                                </div>
                                <span class="rounded-full px-3 py-1 text-xs font-semibold uppercase tracking-[0.18em]" :class="notification.is_unread ? 'bg-amber-50 text-amber-700' : 'bg-emerald-50 text-emerald-700'">
                                    {{ notification.is_unread ? t('Unread') : t('Read') }}
                                </span>
                            </div>
                            <p class="mt-3 text-xs uppercase tracking-[0.16em] text-slate-500">
                                {{ formatValueLabel(notification.category) }} · {{ formatDateTime(notification.created_at) }}
                            </p>
                        </div>
                        <p v-if="crm.notifications.length === 0" class="text-sm text-slate-500">{{ t('No notifications were sent to this customer yet.') }}</p>
                    </div>
                </div>

                <div class="rounded-3xl border border-slate-200 bg-white p-6 shadow-sm">
                    <h3 class="text-lg font-semibold text-slate-950">{{ t('Delivery log') }}</h3>
                    <p class="mt-2 text-sm text-slate-600">{{ t('Push, email, and in-app delivery attempts.') }}</p>
                    <div class="mt-5 space-y-4">
                        <div
                            v-for="log in crm.notification_logs"
                            :key="log.id"
                            class="rounded-2xl border border-slate-200 p-4"
                        >
                            <div class="flex flex-wrap items-start justify-between gap-4">
                                <div>
                                    <p class="font-medium text-slate-900">{{ formatValueLabel(log.template_code) }}</p>
                                    <p class="mt-2 text-sm text-slate-600">{{ formatValueLabel(log.channel) }} · {{ log.subject || t('No subject') }}</p>
                                </div>
                                <span class="rounded-full bg-slate-100 px-3 py-1 text-xs font-semibold uppercase tracking-[0.18em] text-slate-700">
                                    {{ formatValueLabel(log.status) }}
                                </span>
                            </div>
                            <p class="mt-3 text-xs uppercase tracking-[0.16em] text-slate-500">{{ formatDateTime(log.sent_at || log.created_at) }}</p>
                        </div>
                        <p v-if="crm.notification_logs.length === 0" class="text-sm text-slate-500">{{ t('No delivery attempts recorded yet.') }}</p>
                    </div>
                </div>
            </div>

            <div v-else-if="activeTab === 'sessions'" class="grid gap-6 xl:grid-cols-2">
                <div class="rounded-3xl border border-slate-200 bg-white p-6 shadow-sm">
                    <h3 class="text-lg font-semibold text-slate-950">{{ t('Sign-ins') }}</h3>
                    <div class="mt-5 grid gap-4 sm:grid-cols-2">
                        <div class="rounded-2xl bg-slate-50 p-4">
                            <p class="text-xs font-semibold uppercase tracking-[0.2em] text-slate-500">{{ t('Login count') }}</p>
                            <p class="mt-2 text-2xl font-semibold text-slate-950">{{ crm.stats.login_count }}</p>
                        </div>
                        <div class="rounded-2xl bg-slate-50 p-4">
                            <p class="text-xs font-semibold uppercase tracking-[0.2em] text-slate-500">{{ t('Last login') }}</p>
                            <p class="mt-2 text-sm font-medium text-slate-950">{{ formatDateTime(user.last_login_at) }}</p>
                        </div>
                    </div>
                    <div class="mt-5 space-y-4">
                        <div
                            v-for="session in crm.session_history"
                            :key="session.id"
                            class="rounded-2xl border border-slate-200 p-4"
                        >
                            <div class="flex flex-wrap items-start justify-between gap-4">
                                <div>
                                    <p class="font-medium text-slate-900">{{ session.device_name || t('Unknown device') }}</p>
                                    <p class="mt-2 text-sm text-slate-600">{{ session.revoked_at ? t('Revoked') : t('Active or expired') }}</p>
                                </div>
                                <p class="text-xs uppercase tracking-[0.16em] text-slate-500">{{ formatDateTime(session.created_at) }}</p>
                            </div>
                        </div>
                        <p v-if="crm.session_history.length === 0" class="text-sm text-slate-500">{{ t('No session history recorded yet.') }}</p>
                    </div>
                </div>

                <div class="space-y-6">
                    <div class="rounded-3xl border border-slate-200 bg-white p-6 shadow-sm">
                        <h3 class="text-lg font-semibold text-slate-950">{{ t('Active sessions') }}</h3>
                        <div class="mt-5 space-y-4">
                            <div
                                v-for="session in crm.sessions"
                                :key="session.id"
                                class="rounded-2xl border border-slate-200 p-4"
                            >
                                <p class="font-medium text-slate-900">{{ session.device_name || t('Unknown device') }}</p>
                                <p class="mt-2 text-sm text-slate-600">{{ t('Last used') }}: {{ formatDateTime(session.last_used_at) }}</p>
                            </div>
                            <p v-if="crm.sessions.length === 0" class="text-sm text-slate-500">{{ t('No active app sessions.') }}</p>
                        </div>
                    </div>

                    <div class="rounded-3xl border border-slate-200 bg-white p-6 shadow-sm">
                        <h3 class="text-lg font-semibold text-slate-950">{{ t('Push devices') }}</h3>
                        <p class="mt-2 text-sm text-slate-600">
                            {{ t('App update pushes are sent only to active devices still below the latest APK version code.') }}
                        </p>
                        <p v-if="crm.latest_app_release" class="mt-2 text-sm text-slate-700">
                            {{ t('Latest APK') }}: {{ crm.latest_app_release.version }}
                            ({{ t('Version code') }} {{ crm.latest_app_release.version_code }})
                        </p>
                        <div class="mt-5 space-y-4">
                            <div
                                v-for="device in crm.devices"
                                :key="device.id"
                                class="rounded-2xl border border-slate-200 p-4"
                            >
                                <div class="flex flex-wrap items-start justify-between gap-4">
                                    <div>
                                        <p class="font-medium text-slate-900">{{ formatValueLabel(device.platform || device.channel) }}</p>
                                        <p class="mt-2 text-sm text-slate-600">
                                            {{ device.app_version || t('No app version') }}
                                            · {{ t('Version code') }} {{ device.app_version_code ?? t('Unknown') }}
                                        </p>
                                    </div>
                                    <span class="rounded-full px-3 py-1 text-xs font-semibold uppercase tracking-[0.18em]" :class="device.is_active ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-600'">
                                        {{ device.is_active ? t('Active') : t('Inactive') }}
                                    </span>
                                </div>
                                <p class="mt-3 text-sm" :class="updatePushStatusClass(device.update_push_status)">
                                    {{ updatePushStatusLabel(device.update_push_status) }}
                                </p>
                                <p class="mt-2 text-xs uppercase tracking-[0.16em] text-slate-500">{{ t('Last seen') }}: {{ formatDateTime(device.last_seen_at) }}</p>
                            </div>
                            <p v-if="crm.devices.length === 0" class="text-sm text-slate-500">{{ t('No push devices registered.') }}</p>
                        </div>
                    </div>
                </div>
            </div>

            <div v-else-if="activeTab === 'profile'" class="grid gap-6 xl:grid-cols-2">
                <div class="rounded-3xl border border-slate-200 bg-white p-6 shadow-sm">
                    <h3 class="text-lg font-semibold text-slate-950">{{ t('Saved passengers') }}</h3>
                    <p class="mt-1 text-sm text-slate-500">{{ t('Click a passenger to view full details. Passport numbers stay masked.') }}</p>
                    <div class="mt-5 space-y-4">
                        <button
                            v-for="passenger in crm.saved_passengers"
                            :key="passenger.id"
                            type="button"
                            class="w-full rounded-2xl border border-slate-200 p-4 text-left transition hover:border-slate-300 hover:bg-slate-50"
                            @click="togglePassenger(passenger.id)"
                        >
                            <div class="flex flex-wrap items-start justify-between gap-4">
                                <div>
                                    <p class="font-medium text-slate-900">{{ passenger.name }}</p>
                                    <p class="mt-2 text-sm text-slate-600">
                                        {{ formatValueLabel(passenger.type) }}
                                        · {{ passenger.nationality || t('No nationality') }}
                                        <span v-if="passenger.passport_number_masked"> · {{ passenger.passport_number_masked }}</span>
                                    </p>
                                </div>
                                <div class="flex items-center gap-2">
                                    <span v-if="passenger.is_default" class="rounded-full bg-[#2f6db8]/5 px-3 py-1 text-xs font-semibold uppercase tracking-[0.18em] text-[#2f6db8]">{{ t('Default') }}</span>
                                    <span class="text-xs font-medium text-slate-500">
                                        {{ expandedPassengerId === passenger.id ? t('Hide') : t('View details') }}
                                    </span>
                                </div>
                            </div>

                            <div
                                v-if="expandedPassengerId === passenger.id"
                                class="mt-4 grid gap-3 border-t border-slate-100 pt-4 text-sm text-slate-700 sm:grid-cols-2"
                                @click.stop
                            >
                                <div>
                                    <p class="text-xs uppercase tracking-[0.16em] text-slate-400">{{ t('First name') }}</p>
                                    <p class="mt-1">{{ passenger.first_name || '—' }}</p>
                                </div>
                                <div>
                                    <p class="text-xs uppercase tracking-[0.16em] text-slate-400">{{ t('Last name') }}</p>
                                    <p class="mt-1">{{ passenger.last_name || '—' }}</p>
                                </div>
                                <div>
                                    <p class="text-xs uppercase tracking-[0.16em] text-slate-400">{{ t('Gender') }}</p>
                                    <p class="mt-1">{{ formatPassengerGender(passenger.gender) }}</p>
                                </div>
                                <div>
                                    <p class="text-xs uppercase tracking-[0.16em] text-slate-400">{{ t('Date of birth') }}</p>
                                    <p class="mt-1">{{ passenger.date_of_birth || '—' }}</p>
                                </div>
                                <div>
                                    <p class="text-xs uppercase tracking-[0.16em] text-slate-400">{{ t('Nationality') }}</p>
                                    <p class="mt-1">{{ passenger.nationality || '—' }}</p>
                                </div>
                                <div>
                                    <p class="text-xs uppercase tracking-[0.16em] text-slate-400">{{ t('Country of residence') }}</p>
                                    <p class="mt-1">{{ passenger.country_of_residence || '—' }}</p>
                                </div>
                                <div>
                                    <p class="text-xs uppercase tracking-[0.16em] text-slate-400">{{ t('Document type') }}</p>
                                    <p class="mt-1">{{ passenger.document_type ? formatValueLabel(passenger.document_type) : '—' }}</p>
                                </div>
                                <div>
                                    <p class="text-xs uppercase tracking-[0.16em] text-slate-400">{{ t('Passport number') }}</p>
                                    <p class="mt-1 font-mono tracking-wide">{{ passenger.passport_number_masked || '—' }}</p>
                                </div>
                                <div>
                                    <p class="text-xs uppercase tracking-[0.16em] text-slate-400">{{ t('Issue country') }}</p>
                                    <p class="mt-1">{{ passenger.passport_issue_country || '—' }}</p>
                                </div>
                                <div>
                                    <p class="text-xs uppercase tracking-[0.16em] text-slate-400">{{ t('Issue date') }}</p>
                                    <p class="mt-1">{{ passenger.passport_issue_date || '—' }}</p>
                                </div>
                                <div>
                                    <p class="text-xs uppercase tracking-[0.16em] text-slate-400">{{ t('Expiry date') }}</p>
                                    <p class="mt-1">{{ passenger.passport_expiry || '—' }}</p>
                                </div>
                                <div>
                                    <p class="text-xs uppercase tracking-[0.16em] text-slate-400">{{ t('Email') }}</p>
                                    <p class="mt-1">{{ passenger.email_masked || '—' }}</p>
                                </div>
                                <div>
                                    <p class="text-xs uppercase tracking-[0.16em] text-slate-400">{{ t('Phone') }}</p>
                                    <p class="mt-1" dir="ltr">{{ passenger.phone_masked || '—' }}</p>
                                </div>
                                <div v-if="passenger.phone_2_masked">
                                    <p class="text-xs uppercase tracking-[0.16em] text-slate-400">{{ t('Phone') }} 2</p>
                                    <p class="mt-1" dir="ltr">{{ passenger.phone_2_masked }}</p>
                                </div>
                                <div v-if="passenger.phone_3_masked">
                                    <p class="text-xs uppercase tracking-[0.16em] text-slate-400">{{ t('Phone') }} 3</p>
                                    <p class="mt-1" dir="ltr">{{ passenger.phone_3_masked }}</p>
                                </div>
                                <div>
                                    <p class="text-xs uppercase tracking-[0.16em] text-slate-400">{{ t('Created') }}</p>
                                    <p class="mt-1">{{ formatDateTime(passenger.created_at) }}</p>
                                </div>
                                <div v-if="passenger.has_passport_image && passenger.passport_image_download_url" class="sm:col-span-2">
                                    <a
                                        :href="passenger.passport_image_download_url"
                                        class="inline-flex rounded-xl bg-slate-900 px-4 py-2 text-xs font-semibold uppercase tracking-[0.16em] text-white"
                                        @click.stop
                                    >
                                        {{ t('View passport image') }}
                                    </a>
                                </div>
                            </div>
                        </button>
                        <p v-if="crm.saved_passengers.length === 0" class="text-sm text-slate-500">{{ t('No saved passengers yet.') }}</p>
                    </div>
                </div>

                <div class="space-y-6">
                    <div class="rounded-3xl border border-slate-200 bg-white p-6 shadow-sm">
                        <h3 class="text-lg font-semibold text-slate-950">{{ t('Favorites') }}</h3>
                        <div class="mt-5 space-y-4">
                            <div
                                v-for="favorite in crm.favorites"
                                :key="favorite.id"
                                class="rounded-2xl border border-slate-200 p-4"
                            >
                                <p class="font-medium text-slate-900">{{ favorite.title }}</p>
                                <p class="mt-2 text-sm text-slate-600">{{ formatValueLabel(favorite.type) }} · {{ formatValueLabel(favorite.status) }}</p>
                            </div>
                            <p v-if="crm.favorites.length === 0" class="text-sm text-slate-500">{{ t('No favorites saved yet.') }}</p>
                        </div>
                    </div>

                    <div class="rounded-3xl border border-slate-200 bg-white p-6 shadow-sm">
                        <h3 class="text-lg font-semibold text-slate-950">{{ t('Saved addresses') }}</h3>
                        <div class="mt-5 space-y-4">
                            <div
                                v-for="address in crm.saved_addresses"
                                :key="address.id"
                                class="rounded-2xl border border-slate-200 p-4"
                            >
                                <p class="font-medium text-slate-900">{{ address.title || t('Address') }}</p>
                                <p class="mt-2 text-sm text-slate-600">{{ address.address }}</p>
                            </div>
                            <p v-if="crm.saved_addresses.length === 0" class="text-sm text-slate-500">{{ t('No saved addresses yet.') }}</p>
                        </div>
                    </div>

                    <div class="rounded-3xl border border-slate-200 bg-white p-6 shadow-sm">
                        <h3 class="text-lg font-semibold text-slate-950">{{ t('Saved vehicles') }}</h3>
                        <div class="mt-5 space-y-4">
                            <div
                                v-for="vehicle in crm.saved_vehicles"
                                :key="vehicle.id"
                                class="rounded-2xl border border-slate-200 p-4"
                            >
                                <p class="font-medium text-slate-900">{{ vehicle.label }}</p>
                                <p class="mt-2 text-sm text-slate-600">{{ formatValueLabel(vehicle.type) }}</p>
                            </div>
                            <p v-if="crm.saved_vehicles.length === 0" class="text-sm text-slate-500">{{ t('No saved vehicles yet.') }}</p>
                        </div>
                    </div>
                </div>
            </div>

            <div v-else-if="activeTab === 'loyalty' && canViewLoyalty" class="space-y-6">
                <div class="grid gap-6 xl:grid-cols-[minmax(0,0.9fr)_minmax(0,1.1fr)]">
                    <div class="space-y-6">
                        <div class="rounded-3xl border border-slate-200 bg-white p-6 shadow-sm">
                            <h3 class="text-lg font-semibold text-slate-950">{{ t('Loyalty snapshot') }}</h3>
                            <div class="mt-5 grid gap-4 sm:grid-cols-2">
                                <div class="rounded-2xl bg-slate-50 p-4">
                                    <p class="text-xs font-semibold uppercase tracking-[0.2em] text-slate-500">{{ t('Current tier') }}</p>
                                    <p class="mt-2 text-sm font-medium text-slate-950">{{ loyalty.current_tier?.name || t('Not assigned') }}</p>
                                    <p class="mt-2 text-sm text-slate-600">{{ loyalty.current_tier ? `${t('Level')} ${loyalty.current_level}` : t('The loyalty engine has not assigned a tier yet.') }}</p>
                                </div>
                                <div class="rounded-2xl bg-slate-50 p-4">
                                    <p class="text-xs font-semibold uppercase tracking-[0.2em] text-slate-500">{{ t('Next tier') }}</p>
                                    <p class="mt-2 text-sm font-medium text-slate-950">{{ loyalty.next_tier?.name || t('No higher tier') }}</p>
                                    <p class="mt-2 text-sm text-slate-600">{{ t('Progress: :percentage%', { percentage: loyalty.progress_to_next_level.percentage }) }}</p>
                                </div>
                            </div>
                            <dl class="mt-5 grid gap-4 sm:grid-cols-2">
                                <div>
                                    <dt class="text-xs font-semibold uppercase tracking-[0.2em] text-slate-500">{{ t('Completed orders') }}</dt>
                                    <dd class="mt-2 text-sm text-slate-900">{{ loyalty.progress_to_next_level.current_metrics.completed_orders_count }}</dd>
                                </div>
                                <div>
                                    <dt class="text-xs font-semibold uppercase tracking-[0.2em] text-slate-500">{{ t('Lifetime orders') }}</dt>
                                    <dd class="mt-2 text-sm text-slate-900">{{ loyalty.progress_to_next_level.current_metrics.lifetime_orders_count }}</dd>
                                </div>
                                <div>
                                    <dt class="text-xs font-semibold uppercase tracking-[0.2em] text-slate-500">{{ t('Lifetime spend') }}</dt>
                                    <dd class="mt-2 text-sm text-slate-900">{{ loyalty.progress_to_next_level.current_metrics.lifetime_spend }}</dd>
                                </div>
                                <div>
                                    <dt class="text-xs font-semibold uppercase tracking-[0.2em] text-slate-500">{{ t('Last calculated') }}</dt>
                                    <dd class="mt-2 text-sm text-slate-900">{{ formatDateTime(loyalty.last_calculated_at) }}</dd>
                                </div>
                            </dl>
                        </div>

                        <div class="rounded-3xl border border-slate-200 bg-white p-6 shadow-sm">
                            <h3 class="text-lg font-semibold text-slate-950">{{ t('Unlocked benefits') }}</h3>
                            <div v-if="loyalty.benefits_unlocked.length === 0" class="mt-5 rounded-2xl bg-slate-50 p-4 text-sm text-slate-500">
                                {{ t('No loyalty benefits are unlocked for this user yet.') }}
                            </div>
                            <div v-else class="mt-5 space-y-3">
                                <div
                                    v-for="benefit in loyalty.benefits_unlocked"
                                    :key="benefit.id"
                                    class="rounded-2xl border border-slate-200 p-4"
                                >
                                    <div class="flex flex-wrap items-start justify-between gap-3">
                                        <div>
                                            <p class="text-sm font-medium text-slate-950">{{ benefit.name }}</p>
                                            <p class="mt-2 text-sm text-slate-600">{{ benefit.description || t('No description configured.') }}</p>
                                        </div>
                                        <span class="rounded-full bg-slate-100 px-3 py-1 text-xs font-semibold uppercase tracking-[0.18em] text-slate-700">
                                            {{ formatValueLabel(benefit.benefit_type) }}
                                        </span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="rounded-3xl border border-slate-200 bg-white p-6 shadow-sm">
                        <h3 class="text-lg font-semibold text-slate-950">{{ t('Loyalty history') }}</h3>
                        <div v-if="loyalty.history.length === 0" class="mt-5 rounded-2xl bg-slate-50 p-4 text-sm text-slate-500">
                            {{ t('No loyalty history recorded for this user yet.') }}
                        </div>
                        <div v-else class="mt-5 space-y-4">
                            <div
                                v-for="entry in loyalty.history"
                                :key="entry.id"
                                class="rounded-2xl border border-slate-200 p-4"
                            >
                                <div class="flex flex-wrap items-start justify-between gap-3">
                                    <div>
                                        <p class="text-sm font-medium text-slate-950">{{ formatValueLabel(entry.action) }}</p>
                                        <p class="mt-2 text-sm text-slate-600">{{ entry.from_tier?.name || t('No tier') }} / {{ entry.to_tier?.name || t('No tier') }}</p>
                                    </div>
                                    <p class="text-xs uppercase tracking-[0.16em] text-slate-500">{{ formatDateTime(entry.changed_at) }}</p>
                                </div>
                                <p v-if="entry.notes" class="mt-3 text-sm text-slate-600">{{ entry.notes }}</p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div v-else-if="activeTab === 'support' && canViewSupport" class="rounded-3xl border border-slate-200 bg-white p-6 shadow-sm">
                <div class="flex flex-wrap items-start justify-between gap-4">
                    <div>
                        <h3 class="text-lg font-semibold text-slate-950">{{ t('Active support conversation') }}</h3>
                        <p class="mt-2 text-sm leading-6 text-slate-600">
                            {{ t('Keep the latest live ticket context inside the customer profile for faster CRM-style handling.') }}
                        </p>
                    </div>

                    <Link
                        :href="activeSupportTicketLink"
                        class="rounded-2xl border border-slate-200 px-4 py-3 text-sm font-medium text-slate-700 transition hover:bg-slate-50"
                    >
                        {{ activeSupportTicket ? t('Open full ticket') : t('Open support inbox') }}
                    </Link>
                </div>

                <div v-if="activeSupportTicket" class="mt-5 space-y-5">
                    <div class="rounded-2xl bg-slate-50 p-4">
                        <div class="flex flex-wrap items-start justify-between gap-4">
                            <div>
                                <p class="text-xs font-semibold uppercase tracking-[0.2em] text-[#2f6db8]">{{ activeSupportTicket.ticket_number }}</p>
                                <p class="mt-2 text-base font-semibold text-slate-950">{{ activeSupportTicket.subject }}</p>
                                <p class="mt-2 text-sm text-slate-600">
                                    {{ t('Updated :date', { date: formatDateTime(activeSupportTicket.updated_at) }) }}
                                </p>
                            </div>

                            <div class="flex flex-wrap gap-2">
                                <span class="rounded-full bg-[#2f6db8]/5 px-3 py-1 text-xs font-semibold uppercase tracking-[0.18em] text-[#2f6db8]">
                                    {{ formatValueLabel(activeSupportTicket.status) }}
                                </span>
                                <span class="rounded-full bg-slate-100 px-3 py-1 text-xs font-semibold uppercase tracking-[0.18em] text-slate-700">
                                    {{ formatValueLabel(activeSupportTicket.priority) }}
                                </span>
                                <span class="rounded-full bg-slate-100 px-3 py-1 text-xs font-semibold uppercase tracking-[0.18em] text-slate-700">
                                    {{ conversationStateLabel(activeSupportTicket.conversation_state) }}
                                </span>
                            </div>
                        </div>

                        <div class="mt-4 grid gap-4 sm:grid-cols-2">
                            <div>
                                <p class="text-xs font-semibold uppercase tracking-[0.18em] text-slate-500">{{ t('Assigned agent') }}</p>
                                <p class="mt-2 text-sm text-slate-900">{{ activeSupportTicket.assignee?.name || t('Unassigned') }}</p>
                            </div>
                            <div>
                                <p class="text-xs font-semibold uppercase tracking-[0.18em] text-slate-500">{{ t('Linked order') }}</p>
                                <p class="mt-2 text-sm text-slate-900">{{ activeSupportTicket.order?.reference || t('No linked order') }}</p>
                            </div>
                        </div>
                    </div>

                    <div class="space-y-3">
                        <div
                            v-for="message in activeSupportTicket.messages"
                            :key="message.id"
                            class="flex"
                            :class="message.sender_type === 'user' ? 'justify-end' : 'justify-start'"
                        >
                            <div class="max-w-[88%] rounded-[1.5rem] px-4 py-3 shadow-sm" :class="bubbleTone(message.sender_type)">
                                <div class="flex flex-wrap items-center gap-2 text-xs" :class="metaTone(message.sender_type)">
                                    <span class="font-semibold">{{ message.user?.name || message.user?.email || t('Unknown sender') }}</span>
                                    <span>{{ formatDateTime(message.created_at) }}</span>
                                </div>
                                <p class="mt-2 whitespace-pre-line text-sm leading-6">{{ message.message }}</p>
                                <p v-if="message.has_attachment" class="mt-3 text-xs font-medium" :class="metaTone(message.sender_type)">
                                    {{ t('Attachment') }}: {{ message.attachment_name || t('File attached') }}
                                </p>
                            </div>
                        </div>
                    </div>

                    <p v-if="activeSupportTicketCount > 1" class="text-sm text-slate-500">
                        {{ t('This user has :count active tickets. The newest conversation is shown here.', { count: activeSupportTicketCount }) }}
                    </p>
                </div>

                <div v-else class="mt-5 rounded-2xl border border-dashed border-slate-300 bg-slate-50 p-4">
                    <p class="font-medium text-slate-900">{{ t('No active support conversation') }}</p>
                    <p class="mt-2 text-sm leading-6 text-slate-600">
                        {{ t('This user does not currently have an open, in-progress, or waiting-customer ticket.') }}
                    </p>
                </div>

                <div v-if="crm.support_tickets.length" class="mt-6 space-y-3">
                    <h4 class="text-sm font-semibold text-slate-950">{{ t('All tickets') }}</h4>
                    <Link
                        v-for="ticket in crm.support_tickets"
                        :key="ticket.id"
                        :href="route('admin.support.show', ticket.id)"
                        class="block rounded-2xl border border-slate-200 p-4 transition hover:border-[#2f6db8]/30 hover:bg-[#2f6db8]/5"
                    >
                        <div class="flex flex-wrap items-start justify-between gap-4">
                            <div>
                                <p class="font-medium text-slate-900">{{ ticket.ticket_number }} · {{ ticket.subject }}</p>
                                <p class="mt-2 text-sm text-slate-600">{{ formatValueLabel(ticket.category) }} / {{ formatValueLabel(ticket.priority) }}</p>
                            </div>
                            <span class="rounded-full bg-slate-100 px-3 py-1 text-xs font-semibold uppercase tracking-[0.18em] text-slate-700">
                                {{ formatValueLabel(ticket.status) }}
                            </span>
                        </div>
                    </Link>
                </div>
            </div>

            <div v-else-if="activeTab === 'access'" class="space-y-6">
                <div class="rounded-3xl border border-slate-200 bg-white p-6 shadow-sm">
                    <h3 class="text-lg font-semibold text-slate-950">{{ t('Resolved permissions') }}</h3>
                    <div class="mt-5 flex flex-wrap gap-2">
                        <span
                            v-for="permission in user.permissions"
                            :key="permission"
                            class="rounded-full bg-slate-100 px-3 py-1 text-xs font-semibold uppercase tracking-[0.18em] text-slate-700"
                        >
                            {{ permission }}
                        </span>
                    </div>
                    <p v-if="user.permissions.length === 0" class="mt-4 text-sm text-slate-500">{{ t('No resolved permissions were returned for this user.') }}</p>
                </div>

                <div class="rounded-3xl border border-slate-200 bg-white p-6 shadow-sm">
                    <h3 class="text-lg font-semibold text-slate-950">{{ t('Access summary') }}</h3>
                    <div class="mt-5 grid gap-4 sm:grid-cols-2">
                        <div class="rounded-2xl bg-slate-50 p-4">
                            <p class="text-xs font-semibold uppercase tracking-[0.2em] text-slate-500">{{ t('Account type') }}</p>
                            <p class="mt-2 text-sm text-slate-900">{{ user.account_type === 'admin' ? t('Admin workspace account') : t('Customer workspace account') }}</p>
                        </div>
                        <div class="rounded-2xl bg-slate-50 p-4">
                            <p class="text-xs font-semibold uppercase tracking-[0.2em] text-slate-500">{{ t('Role assignment') }}</p>
                            <p class="mt-2 text-sm text-slate-900">{{ user.role?.label ? t(user.role.label) : t('No role assigned') }}</p>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <AdminModal
            :show="showDepositModal"
            :title="t('Deposit')"
            :description="t('Choose a currency, then deposit to create only that wallet.')"
            max-width="lg"
            @close="closeDepositModal"
        >
            <form class="space-y-4" @submit.prevent="submitFirstDeposit">
                <div>
                    <p class="mb-2 text-sm font-medium text-slate-800">{{ t('Currency') }}</p>
                    <div class="flex flex-wrap gap-2">
                        <button
                            v-for="code in supportedDepositCurrencies"
                            :key="`modal-currency-${code}`"
                            type="button"
                            class="rounded-2xl px-4 py-2 text-sm font-medium transition"
                            :class="depositCurrency === code
                                ? 'bg-slate-950 text-white'
                                : 'bg-slate-100 text-slate-700 hover:bg-slate-200'"
                            @click="depositCurrency = code; depositForm.currency = code"
                        >
                            {{ code }}
                        </button>
                    </div>
                    <p class="mt-2 text-xs text-slate-500">{{ t('Created on deposit') }}</p>
                </div>

                <AdminInput
                    v-model="depositForm.amount"
                    :label="t('Amount')"
                    type="number"
                    min="0.01"
                    step="0.01"
                    required
                    :error="depositForm.errors.amount"
                />

                <AdminTextarea
                    v-model="depositForm.note"
                    :label="t('Note')"
                    :rows="3"
                    :placeholder="t('Optional context for this top-up')"
                    :error="depositForm.errors.note"
                />
            </form>

            <template #footer>
                <AdminButton variant="secondary" @click="closeDepositModal">
                    {{ t('Cancel') }}
                </AdminButton>
                <AdminButton
                    variant="success"
                    :processing="depositForm.processing"
                    @click="submitFirstDeposit"
                >
                    {{ t('Record top-up') }}
                </AdminButton>
            </template>
        </AdminModal>
    </AdminLayout>
</template>
