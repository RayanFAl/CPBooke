<script setup>
import AdminLayout from '../../layouts/AdminLayout.vue';
import AdminButton from '../../components/AdminButton.vue';
import AdminDrawer from '../../components/AdminDrawer.vue';
import AdminModal from '../../components/AdminModal.vue';
import AdminSelect from '../../components/AdminSelect.vue';
import AdminTextarea from '../../components/AdminTextarea.vue';
import OrderTicketPanel from '../components/OrderTicketPanel.vue';
import OrderStatusBadge from '../components/OrderStatusBadge.vue';
import PaymentStatusBadge from '../components/PaymentStatusBadge.vue';
import SystemTimeline from '../../components/SystemTimeline.vue';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import { useAdminLocale } from '../../composables/useAdminLocale';
import { usePlatformCurrency } from '../../composables/usePlatformCurrency';

const props = defineProps({
    order: {
        type: Object,
        required: true,
    },
    statuses: {
        type: Array,
        required: true,
    },
    payment_statuses: {
        type: Array,
        required: true,
    },
    system_timeline: {
        type: Array,
        default: () => [],
    },
    order_actions: {
        type: Object,
        default: () => ({
            can_manage: false,
            available: [],
        }),
    },
});

const page = usePage();
const { locale, t, forwardArrow } = useAdminLocale();
const { defaultCurrency } = usePlatformCurrency();
const permissions = computed(() => page.props.auth.user?.permissions ?? []);

const orderBreadcrumbs = computed(() => [
    { label: 'Dashboard', href: route('admin.dashboard') },
    { label: 'Orders', href: route('admin.orders.index') },
    {
        label: props.order.booking_reference || `${t('Order')} #${props.order.id}`,
        current: true,
        translate: false,
    },
]);

const canUpdateStatus = computed(() => permissions.value.includes('orders.change-status'));
const canUpdateNotes = computed(() => permissions.value.includes('orders.update-notes'));
const canViewHistory = computed(() => permissions.value.includes('orders.view-history'));
const canViewFinancials = computed(() => (
    permissions.value.includes('orders.financials.view') || permissions.value.includes('finance.view')
));
const canViewSupport = computed(() => permissions.value.includes('support.view'));
const canViewUsers = computed(() => permissions.value.includes('users.view'));

const activeTab = ref('overview');
const notesPanelOpen = ref(false);
const statusPanelOpen = ref(false);
const paymentPanelOpen = ref(false);
const actionsMenuOpen = ref(false);
const customerDrawerOpen = ref(false);
const customerContextLoading = ref(false);
const customerContextLoaded = ref(false);
const customerContextError = ref('');
const customerContext = ref({
    country: null,
    recentOrdersCount: null,
    activeTicketCount: null,
    lastActivity: null,
});

const form = useForm({
    status: props.order.status,
});

const paymentForm = useForm({
    payment_status: props.order.payment_status,
});

const notesForm = useForm({
    internal_notes: props.order.internal_notes ?? '',
});

const activeOrderAction = ref(null);
const orderActionForm = useForm({
    reason: '',
    amount: '',
    compensation_type: '',
    internal_note: '',
});

const availableOrderActions = computed(() => props.order_actions?.available ?? []);
const canManageOrderActions = computed(() => Boolean(props.order_actions?.can_manage));
const selectedOrderActionConfig = computed(() => (
    availableOrderActions.value.find((action) => action.name === activeOrderAction.value) ?? null
));
const canCancelFromTicket = computed(() => availableOrderActions.value.some((action) => action.name === 'cancel'));

const primaryOrderAction = computed(() => {
    if (!canManageOrderActions.value) {
        return null;
    }

    return availableOrderActions.value.find((action) => action.name === 'cancel')
        ?? availableOrderActions.value[0]
        ?? null;
});

const menuOrderActions = computed(() => {
    if (!canManageOrderActions.value) {
        return [];
    }

    const primaryName = primaryOrderAction.value?.name;

    return availableOrderActions.value.filter((action) => action.name !== primaryName);
});

const amountFieldLabel = computed(() => (
    activeOrderAction.value === 'compensation' ? t('Compensation amount') : t('Refund amount')
));

const compensationTypeOptions = computed(() => selectedOrderActionConfig.value?.compensation_types ?? []);

const orderActionRoute = computed(() => {
    if (activeOrderAction.value === 'cancel') {
        return route('admin.orders.cancel', props.order.id);
    }

    if (activeOrderAction.value === 'full_refund') {
        return route('admin.orders.full-refund', props.order.id);
    }

    if (activeOrderAction.value === 'partial_refund') {
        return route('admin.orders.partial-refund', props.order.id);
    }

    if (activeOrderAction.value === 'reverse_refund') {
        return route('admin.orders.reverse-refund', props.order.id);
    }

    if (activeOrderAction.value === 'compensation') {
        return route('admin.orders.compensation', props.order.id);
    }

    return null;
});

const openOrderActionModal = (actionName) => {
    activeOrderAction.value = actionName;
    orderActionForm.reset();
    orderActionForm.clearErrors();
    actionsMenuOpen.value = false;

    if (actionName === 'compensation') {
        orderActionForm.compensation_type = compensationTypeOptions.value[0] ?? '';
    }
};

const closeOrderActionModal = () => {
    activeOrderAction.value = null;
    orderActionForm.reset();
    orderActionForm.clearErrors();
};

const submitOrderAction = () => {
    if (!orderActionRoute.value) {
        return;
    }

    orderActionForm.post(orderActionRoute.value, {
        preserveScroll: true,
        onSuccess: () => {
            closeOrderActionModal();
        },
    });
};

const actionVariantClass = (variant) => {
    if (variant === 'danger') {
        return 'border-rose-200 bg-rose-50 text-rose-700 hover:bg-rose-100';
    }

    return 'border-slate-200 bg-white text-slate-700 hover:bg-slate-50';
};

const formatActionLabel = (value) => {
    if (!value) {
        return t('Not available');
    }

    return t(String(value).replaceAll('_', ' ').replace(/\b\w/g, (letter) => letter.toUpperCase()));
};

const hasDebugPayloadContent = computed(() => {
    const details = props.order.details;
    const requestPayload = props.order.request_payload;
    const responsePayload = props.order.response_payload;

    const hasObjectContent = (value) => {
        if (value == null) {
            return false;
        }

        if (Array.isArray(value)) {
            return value.length > 0;
        }

        if (typeof value === 'object') {
            return Object.keys(value).length > 0;
        }

        return Boolean(value);
    };

    return hasObjectContent(details)
        || hasObjectContent(requestPayload)
        || hasObjectContent(responsePayload)
        || Boolean(props.order.error_message);
});

const showProviderDebug = computed(() => (
    canUpdateStatus.value || Boolean(props.order.error_message) || hasDebugPayloadContent.value
));

const tabs = computed(() => {
    const items = [
        { id: 'overview', label: t('Overview') },
        { id: 'booking', label: t('Booking Details') },
    ];

    if (canViewFinancials.value) {
        items.push({ id: 'financials', label: t('Financials') });
    }

    items.push({ id: 'timeline', label: t('Timeline') });

    if (showProviderDebug.value) {
        items.push({ id: 'debug', label: t('Provider Debug') });
    }

    return items;
});

watch(showProviderDebug, (visible) => {
    if (!visible && activeTab.value === 'debug') {
        activeTab.value = 'overview';
    }
});

const orderHealth = computed(() => {
    const hasError = Boolean(props.order.error_message);
    const failedPayment = ['failed', 'refunded'].includes(props.order.payment_status);
    const pendingPayment = ['unpaid', 'pending_payment', 'partially_refunded'].includes(props.order.payment_status);
    const stalled = ['draft', 'pending_payment', 'processing'].includes(props.order.status);

    if (hasError || failedPayment) {
        return {
            label: t('Critical'),
            tone: 'bg-rose-50 text-rose-700 ring-rose-200',
            description: hasError ? t('Provider or system error needs intervention.') : t('Payment flow is blocking the order.'),
        };
    }

    if (pendingPayment || stalled) {
        return {
            label: t('Warning'),
            tone: 'bg-amber-50 text-amber-700 ring-amber-200',
            description: t('The order still needs operational follow-up.'),
        };
    }

    return {
        label: t('OK'),
        tone: 'bg-emerald-50 text-emerald-700 ring-emerald-200',
        description: t('No active operational or payment blockers detected.'),
    };
});

const supportCreateLink = computed(() => route('admin.support.create', {
    user_id: props.order.customer?.id,
    order_id: props.order.id,
    category: 'booking_change',
    priority: props.order.error_message ? 'high' : 'medium',
    subject: `Order ${props.order.booking_reference || `#${props.order.id}`} follow-up`,
    first_message: `Customer follow-up requested for ${props.order.booking_reference || `order #${props.order.id}`}.`,
}));

const relatedTicketsLink = computed(() => route('admin.support.index', {
    user_id: props.order.customer?.id,
    order_id: props.order.id,
}));

const customerProfileLink = computed(() => canViewUsers.value && props.order.customer?.id
    ? route('admin.users.show', props.order.customer.id)
    : null);

const customerOrdersLink = computed(() => customerProfileLink.value ? `${customerProfileLink.value}#orders` : route('admin.orders.index'));

const showHealthAlert = computed(() => orderHealth.value.label !== t('OK'));

const serviceTypeLabel = computed(() => {
    const value = props.order.service_type || props.order.ticket?.service_type;

    if (!value) {
        return t('Not available');
    }

    if (String(value).toLowerCase() === 'esim') {
        return t('eSIM');
    }

    return formatLabel(value);
});

// Reveal is intentionally narrower than Provider Debug visibility.
// Payload presence alone must not unlock ICCID / activation / QR values.
const canRevealEsimSensitive = computed(() => canUpdateStatus.value);

const orderTransactions = computed(() => (
    Array.isArray(props.order.transactions) ? props.order.transactions : []
));

const providerDisplay = computed(() => ({
    name: props.order.provider?.name || props.order.provider_name || t('Provider'),
    key: props.order.provider?.key || null,
    status: props.order.ticket?.provider_status || null,
    orderNumber: props.order.ticket?.provider_order_number || props.order.ticket_number || null,
}));

/**
 * SystemTimeline already includes order histories from EntityTimelineService.
 * Merge any histories present on the order payload that are missing from system_timeline
 * (e.g. permission-loaded histories not yet reflected in the shared timeline list).
 */
const timelineEvents = computed(() => {
    const base = Array.isArray(props.system_timeline) ? [...props.system_timeline] : [];
    const existingKeys = new Set(base.map((event) => event.key).filter(Boolean));
    const histories = canViewHistory.value && Array.isArray(props.order.histories)
        ? props.order.histories
        : [];

    histories.forEach((entry) => {
        const key = `order.history.${entry.id}`;

        if (existingKeys.has(key)) {
            return;
        }

        const isNotes = entry.field === 'internal_notes';
        const oldValue = isNotes
            ? (entry.old_value || t('None'))
            : formatLabel(entry.old_value || t('None'));
        const newValue = isNotes
            ? (entry.new_value || t('None'))
            : formatLabel(entry.new_value || t('None'));

        base.push({
            key,
            label: isNotes ? t('Internal notes updated') : `${formatLabel(entry.field || entry.action)} ${t('updated')}`,
            description: `${oldValue} ${forwardArrow.value} ${newValue}`,
            occurred_at: entry.created_at,
            actor: historyActor(entry),
            tone: 'violet',
            source: 'order_history',
            category: 'history',
        });
        existingKeys.add(key);
    });

    return base.sort((left, right) => (
        new Date(right.occurred_at || 0).getTime() - new Date(left.occurred_at || 0).getTime()
    ));
});

const submit = () => {
    form.put(route('admin.orders.update-status', props.order.id), {
        preserveScroll: true,
        onSuccess: () => {
            statusPanelOpen.value = false;
        },
    });
};

const submitNotes = () => {
    notesForm.put(route('admin.orders.update-notes', props.order.id), {
        preserveScroll: true,
        onSuccess: () => {
            notesPanelOpen.value = false;
        },
    });
};

const submitPaymentStatus = () => {
    paymentForm.put(route('admin.orders.update-payment-status', props.order.id), {
        preserveScroll: true,
        onSuccess: () => {
            paymentPanelOpen.value = false;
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

const formatMoney = (amount, currency = null) => {
    if (amount === null || amount === undefined) {
        return t('Restricted');
    }

    return new Intl.NumberFormat(locale.value, {
        style: 'currency',
        currency: currency || defaultCurrency.value,
    }).format(Number(amount));
};

const prettyJson = (payload) => JSON.stringify(payload ?? {}, null, 2);

const formatLabel = (value) => {
    if (!value) {
        return t('Not available');
    }

    const normalizedValue = value.replaceAll('_', ' ').replace(/\b\w/g, (letter) => letter.toUpperCase());

    return t(normalizedValue);
};

const historyActor = (entry) => entry.user?.name || entry.user?.email || t('System');

const changeTab = (tabId) => {
    activeTab.value = tabId;
    actionsMenuOpen.value = false;
};

const closeActionPanels = () => {
    statusPanelOpen.value = false;
    paymentPanelOpen.value = false;
    notesPanelOpen.value = false;
};

const openStatusPanel = () => {
    closeActionPanels();
    statusPanelOpen.value = true;
    actionsMenuOpen.value = false;
};

const openPaymentPanel = () => {
    closeActionPanels();
    paymentPanelOpen.value = true;
    actionsMenuOpen.value = false;
};

const openNotesPanel = () => {
    closeActionPanels();
    notesForm.internal_notes = props.order.internal_notes ?? '';
    notesPanelOpen.value = true;
    actionsMenuOpen.value = false;
};

const openCustomerFromMenu = () => {
    actionsMenuOpen.value = false;
    openCustomerDrawer();
};

const exportSnapshot = () => {
    const blob = new Blob([JSON.stringify(props.order, null, 2)], {
        type: 'application/json',
    });
    const url = URL.createObjectURL(blob);
    const link = document.createElement('a');
    link.href = url;
    link.download = `${props.order.booking_reference || `order-${props.order.id}`}-snapshot.json`;
    link.click();
    URL.revokeObjectURL(url);
};

const openCustomerDrawer = async () => {
    customerDrawerOpen.value = true;

    if (customerContextLoaded.value || customerContextLoading.value || !canViewUsers.value || !props.order.customer?.id) {
        return;
    }

    customerContextLoading.value = true;
    customerContextError.value = '';

    try {
        const response = await fetch(route('admin.users.show', props.order.customer.id), {
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'X-Inertia': 'true',
                'X-Requested-With': 'XMLHttpRequest',
            },
        });

        if (!response.ok) {
            throw new Error(t('Unable to load customer context.'));
        }

        const payload = await response.json();
        const user = payload?.props?.user ?? null;

        customerContext.value = {
            country: user?.country ?? null,
            recentOrdersCount: Array.isArray(user?.recent_orders) ? user.recent_orders.length : null,
            activeTicketCount: user?.support?.active_ticket_count ?? null,
            lastActivity: user?.recent_activities?.[0]?.created_at ?? user?.last_login_at ?? null,
        };
        customerContextLoaded.value = true;
    } catch (error) {
        customerContextError.value = t('Customer context could not be loaded from the existing profile payload.');
    } finally {
        customerContextLoading.value = false;
    }
};

const closeCustomerDrawer = () => {
    customerDrawerOpen.value = false;
};

const handleTicketAction = ({ action }) => {
    if (action === 'cancel') {
        if (!canCancelFromTicket.value) {
            return;
        }

        openOrderActionModal('cancel');
        return;
    }

    if (action === 'reschedule' && canViewSupport.value) {
        window.location.href = route('admin.support.create', {
            user_id: props.order.customer?.id,
            order_id: props.order.id,
            category: 'booking_change',
            priority: 'high',
            subject: `Reschedule request for ${props.order.booking_reference || `#${props.order.id}`}`,
            first_message: `Customer requested a reschedule for ${props.order.booking_reference || `order #${props.order.id}`}.`,
        });
    }
};
</script>

<template>
    <Head :title="order.booking_reference || `${t('Order')} ${order.id}`" />

    <AdminLayout
        :title="order.booking_reference || `${t('Order')} #${order.id}`"
        description="Review booking details, financials, timeline, and operational actions."
        :breadcrumbs="orderBreadcrumbs"
    >
        <section class="space-y-4">
            <div class="overflow-visible rounded-2xl border border-slate-200 bg-white shadow-sm">
                <div class="border-b border-slate-200 px-4 py-4 sm:px-5">
                    <div class="flex flex-col gap-3 lg:flex-row lg:items-start lg:justify-between">
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-2">
                                <OrderStatusBadge :status="order.status" />
                                <PaymentStatusBadge :status="order.payment_status" />
                                <span
                                    v-if="showHealthAlert"
                                    class="inline-flex rounded-lg px-2 py-1 text-xs font-medium ring-1 ring-inset"
                                    :class="orderHealth.tone"
                                >
                                    {{ orderHealth.label }}
                                </span>
                            </div>
                            <p class="mt-2 text-sm text-slate-600">
                                <button
                                    type="button"
                                    class="font-medium text-slate-900 transition hover:text-[#2f6db8]"
                                    @click="openCustomerDrawer"
                                >
                                    {{ order.customer?.name || t('Customer') }}
                                </button>
                                <span class="mx-1.5 text-slate-300">·</span>
                                <span>{{ providerDisplay.name }}</span>
                                <span v-if="canViewFinancials" class="mx-1.5 text-slate-300">·</span>
                                <span v-if="canViewFinancials" class="tabular-nums font-medium text-slate-900">
                                    {{ formatMoney(order.total_amount, order.currency) }}
                                </span>
                            </p>
                        </div>

                        <div class="relative z-30 flex flex-wrap items-center gap-2">
                            <button
                                v-if="primaryOrderAction"
                                type="button"
                                class="inline-flex items-center rounded-xl border px-3.5 py-2 text-sm font-medium transition"
                                :class="actionVariantClass(primaryOrderAction.variant)"
                                @click="openOrderActionModal(primaryOrderAction.name)"
                            >
                                {{ t(primaryOrderAction.label) }}
                            </button>
                            <Link
                                v-if="canViewSupport"
                                :href="supportCreateLink"
                                class="inline-flex items-center rounded-xl bg-[#255991] px-3.5 py-2 text-sm font-medium text-white transition hover:bg-[#2f6db8]"
                            >
                                {{ t('New ticket') }}
                            </Link>
                            <AdminButton
                                variant="secondary"
                                size="sm"
                                @click="exportSnapshot"
                            >
                                {{ t('Export') }}
                            </AdminButton>
                            <div class="relative">
                                <button
                                    type="button"
                                    class="inline-flex h-9 w-9 items-center justify-center rounded-xl border border-slate-200 text-slate-600 transition hover:bg-slate-50 hover:text-slate-900"
                                    :aria-expanded="actionsMenuOpen"
                                    :aria-label="t('More')"
                                    @click="actionsMenuOpen = !actionsMenuOpen"
                                >
                                    <svg viewBox="0 0 20 20" fill="currentColor" class="h-5 w-5" aria-hidden="true">
                                        <path d="M3 10a1.5 1.5 0 113 0 1.5 1.5 0 01-3 0zM8.5 10a1.5 1.5 0 113 0 1.5 1.5 0 01-3 0zM14 10a1.5 1.5 0 113 0 1.5 1.5 0 01-3 0z" />
                                    </svg>
                                </button>
                                <div
                                    v-if="actionsMenuOpen"
                                    class="absolute end-0 top-full z-50 mt-1 min-w-[12rem] overflow-hidden rounded-xl border border-slate-200 bg-white py-1 shadow-lg"
                                >
                                    <button
                                        v-for="action in menuOrderActions"
                                        :key="`menu-${action.name}`"
                                        type="button"
                                        class="block w-full px-4 py-2 text-start text-sm text-slate-700 transition hover:bg-slate-50"
                                        @click="openOrderActionModal(action.name)"
                                    >
                                        {{ t(action.label) }}
                                    </button>
                                    <button
                                        type="button"
                                        class="block w-full px-4 py-2 text-start text-sm text-slate-700 transition hover:bg-slate-50"
                                        @click="openCustomerFromMenu"
                                    >
                                        {{ t('Customer') }}
                                    </button>
                                    <button
                                        v-if="canUpdateStatus"
                                        type="button"
                                        class="block w-full px-4 py-2 text-start text-sm text-slate-700 transition hover:bg-slate-50"
                                        @click="openStatusPanel"
                                    >
                                        {{ t('Update status') }}
                                    </button>
                                    <button
                                        v-if="canUpdateStatus"
                                        type="button"
                                        class="block w-full px-4 py-2 text-start text-sm text-slate-700 transition hover:bg-slate-50"
                                        @click="openPaymentPanel"
                                    >
                                        {{ t('Update payment') }}
                                    </button>
                                    <Link
                                        v-if="canViewSupport"
                                        :href="relatedTicketsLink"
                                        class="block px-4 py-2 text-sm text-slate-700 transition hover:bg-slate-50"
                                        @click="actionsMenuOpen = false"
                                    >
                                        {{ t('Tickets') }}
                                    </Link>
                                    <button
                                        type="button"
                                        class="block w-full px-4 py-2 text-start text-sm text-slate-700 transition hover:bg-slate-50"
                                        @click="openNotesPanel"
                                    >
                                        {{ t('Notes') }}
                                    </button>
                                    <button
                                        type="button"
                                        class="block w-full px-4 py-2 text-start text-sm text-slate-700 transition hover:bg-slate-50"
                                        @click="exportSnapshot"
                                    >
                                        {{ t('Export') }}
                                    </button>
                                    <button
                                        v-if="showProviderDebug"
                                        type="button"
                                        class="block w-full px-4 py-2 text-start text-sm text-slate-700 transition hover:bg-slate-50"
                                        @click="changeTab('debug'); actionsMenuOpen = false"
                                    >
                                        {{ t('Debug') }}
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div
                        v-if="showHealthAlert"
                        class="mt-4 rounded-xl border px-3.5 py-3"
                        :class="orderHealth.label === t('Critical') ? 'border-rose-200 bg-rose-50' : 'border-amber-200 bg-amber-50'"
                    >
                        <p class="text-sm font-semibold text-slate-950">{{ orderHealth.label }}</p>
                        <p class="mt-1 text-sm text-slate-700">{{ orderHealth.description }}</p>
                    </div>

                    <div v-if="order.error_message" class="mt-3 rounded-xl border border-rose-200 bg-rose-50 px-3.5 py-3">
                        <p class="text-xs font-semibold uppercase tracking-wide text-rose-700">{{ t('Error message') }}</p>
                        <p class="mt-1 text-sm text-rose-800">{{ order.error_message }}</p>
                    </div>
                </div>

                <div class="px-3 py-3 sm:px-4">
                    <nav class="flex gap-1 overflow-x-auto" aria-label="Order workspace">
                        <button
                            v-for="tab in tabs"
                            :key="tab.id"
                            type="button"
                            class="shrink-0 rounded-xl px-3.5 py-2 text-sm font-medium transition"
                            :class="activeTab === tab.id ? 'bg-slate-950 text-white shadow-sm' : 'bg-slate-50 text-slate-600 hover:bg-slate-100'"
                            :aria-current="activeTab === tab.id ? 'page' : undefined"
                            @click="changeTab(tab.id)"
                        >
                            {{ tab.label }}
                        </button>
                    </nav>
                </div>
            </div>

            <div v-show="activeTab === 'overview'" class="space-y-4">
                <div class="grid gap-4 xl:grid-cols-[minmax(0,1.15fr)_minmax(0,0.85fr)]">
                    <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:p-5">
                        <h2 class="text-base font-semibold text-slate-950">{{ t('Order summary') }}</h2>
                        <dl class="mt-4 grid gap-3 sm:grid-cols-2">
                            <div>
                                <dt class="text-xs font-semibold uppercase tracking-[0.14em] text-slate-500">{{ t('Booking reference') }}</dt>
                                <dd class="mt-1 text-sm font-medium text-slate-900">{{ order.booking_reference || `#${order.id}` }}</dd>
                            </div>
                            <div>
                                <dt class="text-xs font-semibold uppercase tracking-[0.14em] text-slate-500">{{ t('Service') }}</dt>
                                <dd class="mt-1 text-sm text-slate-900">{{ serviceTypeLabel }}</dd>
                            </div>
                            <div>
                                <dt class="text-xs font-semibold uppercase tracking-[0.14em] text-slate-500">{{ t('Customer') }}</dt>
                                <dd class="mt-1 text-sm text-slate-900">
                                    <button type="button" class="font-medium hover:text-[#2f6db8]" @click="openCustomerDrawer">
                                        {{ order.customer?.name || '—' }}
                                    </button>
                                    <p class="mt-0.5 text-xs text-slate-500">{{ order.customer?.email || '—' }}</p>
                                </dd>
                            </div>
                            <div>
                                <dt class="text-xs font-semibold uppercase tracking-[0.14em] text-slate-500">{{ t('Created') }}</dt>
                                <dd class="mt-1 text-sm text-slate-900">{{ formatDateTime(order.created_at) }}</dd>
                            </div>
                            <div>
                                <dt class="text-xs font-semibold uppercase tracking-[0.14em] text-slate-500">{{ t('Order status') }}</dt>
                                <dd class="mt-1"><OrderStatusBadge :status="order.status" /></dd>
                            </div>
                            <div>
                                <dt class="text-xs font-semibold uppercase tracking-[0.14em] text-slate-500">{{ t('Payment status') }}</dt>
                                <dd class="mt-1"><PaymentStatusBadge :status="order.payment_status" /></dd>
                            </div>
                            <div v-if="canViewFinancials">
                                <dt class="text-xs font-semibold uppercase tracking-[0.14em] text-slate-500">{{ t('Total amount') }}</dt>
                                <dd class="mt-1 text-sm font-semibold tabular-nums text-slate-950">
                                    {{ formatMoney(order.total_amount, order.currency) }}
                                </dd>
                            </div>
                            <div>
                                <dt class="text-xs font-semibold uppercase tracking-[0.14em] text-slate-500">{{ t('Ticket number') }}</dt>
                                <dd class="mt-1 font-mono text-sm text-slate-900">{{ order.ticket_number || '—' }}</dd>
                            </div>
                        </dl>
                    </div>

                    <div class="space-y-4">
                        <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:p-5">
                            <h2 class="text-base font-semibold text-slate-950">{{ t('Provider') }}</h2>
                            <dl class="mt-4 space-y-3 text-sm">
                                <div class="flex justify-between gap-3">
                                    <dt class="text-slate-500">{{ t('Name') }}</dt>
                                    <dd class="font-medium text-slate-900">{{ providerDisplay.name }}</dd>
                                </div>
                                <div v-if="providerDisplay.key" class="flex justify-between gap-3">
                                    <dt class="text-slate-500">{{ t('Key') }}</dt>
                                    <dd class="font-mono text-xs text-slate-900">{{ providerDisplay.key }}</dd>
                                </div>
                                <div v-if="providerDisplay.status" class="flex justify-between gap-3">
                                    <dt class="text-slate-500">{{ t('Provider status') }}</dt>
                                    <dd class="text-slate-900">{{ formatLabel(providerDisplay.status) }}</dd>
                                </div>
                                <div v-if="providerDisplay.orderNumber" class="flex justify-between gap-3">
                                    <dt class="text-slate-500">{{ t('Provider order') }}</dt>
                                    <dd class="font-mono text-xs text-slate-900">{{ providerDisplay.orderNumber }}</dd>
                                </div>
                            </dl>
                        </div>

                        <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:p-5">
                            <div class="flex items-center justify-between gap-2">
                                <h2 class="text-base font-semibold text-slate-950">{{ t('Internal notes') }}</h2>
                                <button
                                    type="button"
                                    class="text-xs font-semibold text-[#2f6db8] hover:underline"
                                    @click="openNotesPanel"
                                >
                                    {{ canUpdateNotes ? t('Edit') : t('View') }}
                                </button>
                            </div>
                            <p class="mt-3 whitespace-pre-line text-sm leading-6 text-slate-700">
                                {{ order.internal_notes || t('No internal notes have been recorded yet.') }}
                            </p>
                        </div>
                    </div>
                </div>
            </div>

            <div v-show="activeTab === 'booking'" class="space-y-4">
                <OrderTicketPanel
                    :ticket="order.ticket"
                    :currency="order.currency"
                    :booked-by-clickable="Boolean(order.customer?.id)"
                    :can-cancel="canCancelFromTicket"
                    :can-reschedule="canViewSupport"
                    :can-reveal-sensitive="canRevealEsimSensitive"
                    compact-shared-context
                    @booked-by-click="openCustomerDrawer"
                    @action-click="handleTicketAction"
                />
            </div>

            <div v-show="activeTab === 'timeline'" class="space-y-4">
                <SystemTimeline
                    :events="timelineEvents"
                    title="Order Timeline"
                    description="Status changes, financial events, support activity, and audit history."
                    empty-text="No timeline events recorded for this order yet."
                />
            </div>

            <div v-show="activeTab === 'financials'" class="space-y-4">
                <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:p-5">
                    <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
                        <div>
                            <h3 class="text-base font-semibold text-slate-950">{{ t('Financial Summary') }}</h3>
                            <p class="mt-1 text-xs font-semibold uppercase tracking-[0.16em] text-slate-500">{{ t('Net Amount') }}</p>
                            <p class="mt-1 text-2xl font-semibold tabular-nums text-slate-950">
                                {{ formatMoney(order.financial_insight?.net_amount, order.financial_insight?.currency) }}
                            </p>
                        </div>
                    </div>

                    <dl class="mt-4 grid gap-3 sm:grid-cols-3 lg:grid-cols-6">
                        <div class="rounded-xl bg-slate-50 px-3 py-2.5">
                            <dt class="text-[11px] font-semibold uppercase tracking-[0.14em] text-slate-500">{{ t('Selling price') }}</dt>
                            <dd class="mt-1 text-sm tabular-nums text-slate-900">{{ formatMoney(order.selling_price ?? order.total_amount, order.currency) }}</dd>
                        </div>
                        <div class="rounded-xl bg-slate-50 px-3 py-2.5">
                            <dt class="text-[11px] font-semibold uppercase tracking-[0.14em] text-slate-500">{{ t('Supplier cost') }}</dt>
                            <dd class="mt-1 text-sm tabular-nums text-slate-900">{{ formatMoney(order.supplier_cost, order.currency) }}</dd>
                        </div>
                        <div class="rounded-xl bg-slate-50 px-3 py-2.5">
                            <dt class="text-[11px] font-semibold uppercase tracking-[0.14em] text-slate-500">{{ t('Commission') }}</dt>
                            <dd class="mt-1 text-sm tabular-nums text-slate-900">{{ formatMoney(order.commission_amount, order.currency) }}</dd>
                        </div>
                        <div class="rounded-xl bg-slate-50 px-3 py-2.5">
                            <dt class="text-[11px] font-semibold uppercase tracking-[0.14em] text-slate-500">{{ t('Markup') }}</dt>
                            <dd class="mt-1 text-sm tabular-nums text-slate-900">{{ formatMoney(order.markup_amount, order.currency) }}</dd>
                        </div>
                        <div class="rounded-xl bg-slate-50 px-3 py-2.5">
                            <dt class="text-[11px] font-semibold uppercase tracking-[0.14em] text-slate-500">{{ t('Profit') }}</dt>
                            <dd class="mt-1 text-sm font-semibold tabular-nums text-emerald-700">{{ formatMoney(order.profit_amount, order.currency) }}</dd>
                        </div>
                        <div class="rounded-xl bg-slate-50 px-3 py-2.5">
                            <dt class="text-[11px] font-semibold uppercase tracking-[0.14em] text-slate-500">{{ t('Margin') }}</dt>
                            <dd class="mt-1 text-sm tabular-nums text-slate-900">{{ order.margin_percent != null ? `${order.margin_percent}%` : '—' }}</dd>
                        </div>
                    </dl>
                </div>

                <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:p-5">
                    <h3 class="text-base font-semibold text-slate-950">{{ t('Transactions') }}</h3>

                    <div v-if="orderTransactions.length === 0" class="mt-3 rounded-xl bg-slate-50 px-3.5 py-3 text-sm text-slate-600">
                        {{ t('No financial transactions are linked to this order yet.') }}
                    </div>

                    <div v-else class="mt-3 divide-y divide-slate-100">
                        <article
                            v-for="transaction in orderTransactions"
                            :key="transaction.id"
                            class="flex flex-col gap-1 py-3 first:pt-0 last:pb-0 sm:flex-row sm:items-center sm:justify-between"
                        >
                            <div class="min-w-0">
                                <h4 class="text-sm font-semibold text-slate-950">{{ formatLabel(transaction.type) }}</h4>
                                <p class="mt-0.5 text-xs text-slate-500">
                                    {{ formatLabel(transaction.source) }}
                                    <span class="mx-1.5 text-slate-300">·</span>
                                    {{ formatDateTime(transaction.created_at) }}
                                </p>
                            </div>
                            <p class="text-sm font-semibold tabular-nums text-slate-950">
                                {{ formatMoney(transaction.amount, transaction.currency) }}
                            </p>
                        </article>
                    </div>
                </div>
            </div>

            <div v-show="activeTab === 'debug'" class="space-y-4">
                <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:p-5">
                    <h3 class="text-base font-semibold text-slate-950">{{ t('Provider Debug') }}</h3>
                    <p class="mt-1 text-sm text-slate-600">
                        {{ t('Expand a payload only when you need the raw JSON.') }}
                    </p>

                    <div class="mt-4 space-y-3">
                        <details class="group rounded-xl border border-slate-200 bg-slate-50 p-3.5">
                            <summary class="cursor-pointer list-none text-sm font-semibold text-slate-950">{{ t('Service payload JSON') }}</summary>
                            <pre class="mt-3 overflow-x-auto rounded-xl bg-slate-950 p-3 text-xs leading-5 text-slate-100">{{ prettyJson(order.details) }}</pre>
                        </details>

                        <details class="group rounded-xl border border-slate-200 bg-slate-50 p-3.5">
                            <summary class="cursor-pointer list-none text-sm font-semibold text-slate-950">{{ t('Provider request payload') }}</summary>
                            <pre class="mt-3 overflow-x-auto rounded-xl bg-slate-950 p-3 text-xs leading-5 text-slate-100">{{ prettyJson(order.request_payload) }}</pre>
                        </details>

                        <details class="group rounded-xl border border-slate-200 bg-slate-50 p-3.5">
                            <summary class="cursor-pointer list-none text-sm font-semibold text-slate-950">{{ t('Provider response payload') }}</summary>
                            <pre class="mt-3 overflow-x-auto rounded-xl bg-slate-950 p-3 text-xs leading-5 text-slate-100">{{ prettyJson(order.response_payload) }}</pre>
                        </details>

                        <div class="rounded-xl border px-3.5 py-3" :class="order.error_message ? 'border-rose-200 bg-rose-50' : 'border-slate-200 bg-slate-50'">
                            <p class="text-sm font-semibold" :class="order.error_message ? 'text-rose-700' : 'text-slate-700'">{{ t('Error channel') }}</p>
                            <p class="mt-1 text-sm leading-6" :class="order.error_message ? 'text-rose-700' : 'text-slate-600'">
                                {{ order.error_message || t('No provider or processing error is recorded for this order.') }}
                            </p>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <AdminModal
            :show="notesPanelOpen"
            title="Internal notes"
            description="Operational notes for support and finance teams."
            @close="notesPanelOpen = false"
        >
            <form v-if="canUpdateNotes" id="order-notes-form" class="space-y-4" @submit.prevent="submitNotes">
                <AdminTextarea
                    v-model="notesForm.internal_notes"
                    :label="t('Internal notes')"
                    :rows="6"
                    :placeholder="t('Add an internal operational note')"
                    :error="notesForm.errors.internal_notes"
                />
            </form>
            <p v-else class="whitespace-pre-line text-sm leading-6 text-slate-700">
                {{ order.internal_notes || t('No internal notes have been recorded yet.') }}
            </p>
            <template #footer>
                <AdminButton variant="secondary" size="sm" @click="notesPanelOpen = false">
                    {{ t('Close') }}
                </AdminButton>
                <AdminButton
                    v-if="canUpdateNotes"
                    type="submit"
                    form="order-notes-form"
                    size="sm"
                    :processing="notesForm.processing"
                >
                    {{ t('Save notes') }}
                </AdminButton>
            </template>
        </AdminModal>

        <AdminModal
            :show="statusPanelOpen && canUpdateStatus"
            title="Operational status"
            @close="statusPanelOpen = false"
        >
            <form id="order-status-form" class="space-y-4" @submit.prevent="submit">
                <AdminSelect
                    v-model="form.status"
                    :label="t('Operational status')"
                    :disabled="statuses.length === 0"
                >
                    <option v-for="status in statuses" :key="status.name" :value="status.name">
                        {{ t(status.label) }}
                    </option>
                </AdminSelect>
            </form>
            <template #footer>
                <AdminButton variant="secondary" size="sm" @click="statusPanelOpen = false">
                    {{ t('Close') }}
                </AdminButton>
                <AdminButton
                    type="submit"
                    form="order-status-form"
                    size="sm"
                    :processing="form.processing"
                    :disabled="statuses.length === 0"
                >
                    {{ t('Update status') }}
                </AdminButton>
            </template>
        </AdminModal>

        <AdminModal
            :show="paymentPanelOpen && canUpdateStatus"
            title="Payment status"
            @close="paymentPanelOpen = false"
        >
            <form id="order-payment-form" @submit.prevent="submitPaymentStatus">
                <AdminSelect v-model="paymentForm.payment_status" :label="t('Payment status')">
                    <option v-for="status in payment_statuses" :key="status.name" :value="status.name">
                        {{ t(status.label) }}
                    </option>
                </AdminSelect>
            </form>
            <template #footer>
                <AdminButton variant="secondary" size="sm" @click="paymentPanelOpen = false">
                    {{ t('Close') }}
                </AdminButton>
                <AdminButton
                    type="submit"
                    form="order-payment-form"
                    size="sm"
                    :processing="paymentForm.processing"
                >
                    {{ t('Update payment') }}
                </AdminButton>
            </template>
        </AdminModal>

        <AdminModal
            :show="Boolean(selectedOrderActionConfig)"
            :title="selectedOrderActionConfig?.label || 'Confirm action'"
            max-width="xl"
            @close="closeOrderActionModal"
        >
            <div v-if="selectedOrderActionConfig" class="space-y-5">
                <p class="text-sm leading-6 text-slate-600">
                    {{ t('Review the order details, add a reason, then confirm the action. Approvals may be required.') }}
                </p>

                <div class="rounded-xl bg-slate-50 px-4 py-4 text-sm text-slate-700">
                    <p><span class="font-semibold text-slate-950">{{ t('Order') }}:</span> {{ order.booking_reference || `#${order.id}` }}</p>
                    <p class="mt-2"><span class="font-semibold text-slate-950">{{ t('Order status') }}:</span> {{ formatActionLabel(order.status) }}</p>
                    <p class="mt-2"><span class="font-semibold text-slate-950">{{ t('Payment status') }}:</span> {{ formatActionLabel(order.payment_status) }}</p>
                    <p class="mt-2"><span class="font-semibold text-slate-950">{{ t('Total amount') }}:</span> {{ formatMoney(order.total_amount, order.currency) }}</p>
                    <p v-if="selectedOrderActionConfig.available_amount" class="mt-2">
                        <span class="font-semibold text-slate-950">{{ t('Available amount') }}:</span>
                        {{ formatMoney(selectedOrderActionConfig.available_amount, order.currency) }}
                    </p>
                </div>

                <form id="order-action-form" class="space-y-4" @submit.prevent="submitOrderAction">
                    <div v-if="selectedOrderActionConfig.requires_amount">
                        <label for="order_action_amount" class="text-sm font-medium text-slate-700">{{ amountFieldLabel }}</label>
                        <input
                            id="order_action_amount"
                            v-model="orderActionForm.amount"
                            type="number"
                            min="0.01"
                            step="0.01"
                            class="mt-2 block w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm text-slate-900 outline-none transition focus:border-[#2f6db8] focus:ring-2 focus:ring-[#2f6db8]/20"
                        >
                        <p v-if="orderActionForm.errors.amount" class="mt-2 text-sm text-rose-600">{{ orderActionForm.errors.amount }}</p>
                    </div>

                    <div v-if="selectedOrderActionConfig.requires_compensation_type">
                        <label for="order_action_compensation_type" class="text-sm font-medium text-slate-700">{{ t('Compensation type') }}</label>
                        <select
                            id="order_action_compensation_type"
                            v-model="orderActionForm.compensation_type"
                            class="mt-2 block w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm text-slate-900 outline-none transition focus:border-[#2f6db8] focus:ring-2 focus:ring-[#2f6db8]/20"
                        >
                            <option v-for="type in compensationTypeOptions" :key="type" :value="type">
                                {{ formatActionLabel(type) }}
                            </option>
                        </select>
                        <p v-if="orderActionForm.errors.compensation_type" class="mt-2 text-sm text-rose-600">{{ orderActionForm.errors.compensation_type }}</p>
                    </div>

                    <div>
                        <label for="order_action_reason" class="text-sm font-medium text-slate-700">{{ t('Reason') }}</label>
                        <textarea
                            id="order_action_reason"
                            v-model="orderActionForm.reason"
                            rows="4"
                            class="mt-2 block w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm leading-6 text-slate-900 outline-none transition focus:border-[#2f6db8] focus:ring-2 focus:ring-[#2f6db8]/20"
                            :placeholder="t('Add an internal reason that will be stored in the support timeline.')"
                        />
                        <p v-if="orderActionForm.errors.reason" class="mt-2 text-sm text-rose-600">{{ orderActionForm.errors.reason }}</p>
                    </div>

                    <div v-if="selectedOrderActionConfig.requires_internal_note">
                        <label for="order_action_internal_note" class="text-sm font-medium text-slate-700">{{ t('Internal note') }}</label>
                        <textarea
                            id="order_action_internal_note"
                            v-model="orderActionForm.internal_note"
                            rows="3"
                            class="mt-2 block w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm leading-6 text-slate-900 outline-none transition focus:border-[#2f6db8] focus:ring-2 focus:ring-[#2f6db8]/20"
                            :placeholder="t('Add an internal note for the finance and support audit trail.')"
                        />
                        <p v-if="orderActionForm.errors.internal_note" class="mt-2 text-sm text-rose-600">{{ orderActionForm.errors.internal_note }}</p>
                    </div>

                    <div class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm leading-6 text-amber-900">
                        {{ t('This action changes the linked order and writes an internal support audit entry.') }}
                    </div>
                </form>
            </div>

            <template #footer>
                <AdminButton variant="secondary" size="sm" @click="closeOrderActionModal">
                    {{ t('Cancel') }}
                </AdminButton>
                <AdminButton
                    type="submit"
                    form="order-action-form"
                    size="sm"
                    :processing="orderActionForm.processing"
                >
                    {{ t('Confirm action') }}
                </AdminButton>
            </template>
        </AdminModal>

        <AdminDrawer
            :show="customerDrawerOpen"
            size="md"
            :title="order.customer?.name || t('Customer')"
            :subtitle="order.customer?.email || t('Customer Drawer')"
            @close="closeCustomerDrawer"
        >
            <div class="space-y-4">
                <div class="rounded-xl border border-slate-200 bg-slate-50 p-4">
                    <h4 class="text-sm font-semibold text-slate-950">{{ t('Customer profile') }}</h4>
                    <dl class="mt-3 grid gap-3 text-sm">
                        <div class="flex justify-between gap-3">
                            <dt class="text-slate-500">{{ t('Name') }}</dt>
                            <dd class="text-slate-900">{{ order.customer?.name }}</dd>
                        </div>
                        <div class="flex justify-between gap-3">
                            <dt class="text-slate-500">{{ t('Email') }}</dt>
                            <dd class="text-slate-900">{{ order.customer?.email }}</dd>
                        </div>
                        <div class="flex justify-between gap-3">
                            <dt class="text-slate-500">{{ t('Phone') }}</dt>
                            <dd class="text-slate-900">{{ order.customer?.phone || t('Not provided') }}</dd>
                        </div>
                        <div class="flex justify-between gap-3">
                            <dt class="text-slate-500">{{ t('Country') }}</dt>
                            <dd class="text-slate-900">
                                {{ customerContext.country || (customerContextLoading ? t('Loading...') : t('Not available')) }}
                            </dd>
                        </div>
                    </dl>
                </div>

                <div class="rounded-xl border border-slate-200 p-4">
                    <div class="flex items-center justify-between gap-3">
                        <h4 class="text-sm font-semibold text-slate-950">{{ t('Quick stats') }}</h4>
                        <span v-if="customerContextLoading" class="text-xs font-medium uppercase tracking-[0.14em] text-slate-400">{{ t('Loading') }}</span>
                    </div>
                    <div class="mt-3 grid gap-3 sm:grid-cols-2">
                        <div class="rounded-xl bg-slate-50 px-3 py-3">
                            <p class="text-[11px] font-semibold uppercase tracking-[0.14em] text-slate-500">{{ t('Recent orders') }}</p>
                            <p class="mt-1 text-lg font-semibold tabular-nums text-slate-950">{{ customerContext.recentOrdersCount ?? '—' }}</p>
                        </div>
                        <div class="rounded-xl bg-slate-50 px-3 py-3">
                            <p class="text-[11px] font-semibold uppercase tracking-[0.14em] text-slate-500">{{ t('Active tickets') }}</p>
                            <p class="mt-1 text-lg font-semibold tabular-nums text-slate-950">{{ customerContext.activeTicketCount ?? '—' }}</p>
                        </div>
                        <div class="rounded-xl bg-slate-50 px-3 py-3 sm:col-span-2">
                            <p class="text-[11px] font-semibold uppercase tracking-[0.14em] text-slate-500">{{ t('Last activity') }}</p>
                            <p class="mt-1 text-sm font-medium text-slate-950">{{ formatDateTime(customerContext.lastActivity || order.updated_at) }}</p>
                        </div>
                    </div>
                    <p v-if="customerContextError" class="mt-3 text-sm text-rose-600">{{ customerContextError }}</p>
                </div>

                <div class="rounded-xl border border-slate-200 p-4">
                    <h4 class="text-sm font-semibold text-slate-950">{{ t('Actions') }}</h4>
                    <div class="mt-3 grid gap-2">
                        <Link
                            :href="customerOrdersLink"
                            class="flex items-center justify-between rounded-xl border border-slate-200 px-3.5 py-3 transition hover:bg-slate-50"
                        >
                            <span>
                                <span class="block text-sm font-semibold text-slate-950">{{ t('View all orders') }}</span>
                                <span class="mt-0.5 block text-xs text-slate-500">{{ t('Jump to the customer workspace and recent order list.') }}</span>
                            </span>
                            <span class="text-xs font-medium text-slate-600">{{ t('Open') }}</span>
                        </Link>

                        <Link
                            v-if="canViewSupport"
                            :href="relatedTicketsLink"
                            class="flex items-center justify-between rounded-xl border border-slate-200 px-3.5 py-3 transition hover:bg-slate-50"
                        >
                            <span>
                                <span class="block text-sm font-semibold text-slate-950">{{ t('View support tickets') }}</span>
                                <span class="mt-0.5 block text-xs text-slate-500">{{ t('Open support filtered by the customer email.') }}</span>
                            </span>
                            <span class="text-xs font-medium text-slate-600">{{ t('Open') }}</span>
                        </Link>

                        <Link
                            v-if="canViewSupport"
                            :href="supportCreateLink"
                            class="flex items-center justify-between rounded-xl border border-[#2f6db8]/20 bg-[#2f6db8]/5 px-3.5 py-3 transition hover:bg-[#2f6db8]/10"
                        >
                            <span>
                                <span class="block text-sm font-semibold text-[#255991]">{{ t('Create Support Ticket') }}</span>
                                <span class="mt-0.5 block text-xs text-[#2f6db8]">{{ t('Start a new ticket from this order context.') }}</span>
                            </span>
                            <span class="text-xs font-medium text-[#255991]">{{ t('Open') }}</span>
                        </Link>

                        <Link
                            v-if="customerProfileLink"
                            :href="customerProfileLink"
                            class="flex items-center justify-between rounded-xl border border-slate-200 px-3.5 py-3 transition hover:bg-slate-50"
                        >
                            <span>
                                <span class="block text-sm font-semibold text-slate-950">{{ t('Open customer profile') }}</span>
                                <span class="mt-0.5 block text-xs text-slate-500">{{ t('View the unified customer CRM page.') }}</span>
                            </span>
                            <span class="text-xs font-medium text-slate-600">{{ t('Open') }}</span>
                        </Link>
                    </div>
                </div>
            </div>
        </AdminDrawer>
    </AdminLayout>
</template>