<script setup>
import AdminLayout from '../../layouts/AdminLayout.vue';
import { useAdminLocale } from '../../composables/useAdminLocale';
import { Head, useForm, usePage } from '@inertiajs/vue3';
import { computed, nextTick, onMounted, ref } from 'vue';

const props = defineProps({
    settings: { type: Object, required: true },
    channel_statuses: { type: Array, default: () => [] },
    adv_wallet: {
        type: Object,
        default: () => ({
            configured: false,
            available: false,
            balance: null,
            name: null,
            slug: null,
            team_id: null,
            exhausted: false,
            error: null,
        }),
    },
    can_manage_sensitive_flags: { type: Boolean, default: false },
    update_url: { type: String, required: true },
    test_mail_url: { type: String, required: true },
    notifications_url: { type: String, required: true },
});

const { t, locale, translateText } = useAdminLocale();
const page = usePage();
const tabs = [
    { id: 'company', label: 'Company' },
    { id: 'contact', label: 'Contact & Emails' },
    { id: 'localization', label: 'Currency' },
    { id: 'margins', label: 'Margins' },
    { id: 'channels', label: 'Channels' },
    { id: 'features', label: 'Feature Flags' },
    { id: 'integrations', label: 'Integrations' },
    { id: 'credentials', label: 'Connection keys' },
];

const requestedTab = typeof window !== 'undefined'
    ? new URLSearchParams(window.location.search).get('tab')
    : null;
const activeTab = ref(tabs.some((tab) => tab.id === requestedTab) ? requestedTab : 'company');
const tabStrip = ref(null);

const scrollActiveTabIntoView = () => {
    const button = tabStrip.value?.querySelector(`[data-tab="${activeTab.value}"]`);
    button?.scrollIntoView({ inline: 'center', block: 'nearest' });
};

const selectTab = (tabId) => {
    activeTab.value = tabId;
    const url = new URL(window.location.href);
    url.searchParams.set('tab', tabId);
    window.history.replaceState({}, '', url);
    nextTick(scrollActiveTabIntoView);
};

onMounted(() => {
    nextTick(scrollActiveTabIntoView);
});

const form = useForm({
    company_name: props.settings.company_name ?? '',
    company_address: props.settings.company_address ?? '',
    support_email: props.settings.support_email ?? '',
    support_phone: props.settings.support_phone ?? '',
    noreply_email: props.settings.noreply_email ?? '',
    info_email: props.settings.info_email ?? '',
    feedback_email: props.settings.feedback_email ?? '',
    tax_id: props.settings.tax_id ?? '',
    logo_path: props.settings.logo_path ?? '',
    default_currency: props.settings.default_currency ?? 'LYD',
    timezone: props.settings.timezone ?? 'UTC',
    locale: props.settings.locale ?? 'en',
    default_commission_percent: props.settings.default_commission_percent ?? '',
    channel_email_enabled: Boolean(props.settings.channel_email_enabled),
    channel_sms_enabled: Boolean(props.settings.channel_sms_enabled),
    channel_whatsapp_enabled: Boolean(props.settings.channel_whatsapp_enabled),
    channel_push_enabled: Boolean(props.settings.channel_push_enabled),
    email_from_name: props.settings.email_from_name ?? '',
    mail_mailer: props.settings.mail_mailer ?? '',
    mail_host: props.settings.mail_host ?? '',
    mail_port: props.settings.mail_port ?? '',
    mail_encryption: props.settings.mail_encryption ?? '',
    mail_username: props.settings.mail_username ?? '',
    mail_password: '',
    clear_mail_password: false,
    sms_sender_name: props.settings.sms_sender_name ?? '',
    sms_endpoint: props.settings.sms_endpoint ?? '',
    sms_token: '',
    clear_sms_token: false,
    whatsapp_sender_name: props.settings.whatsapp_sender_name ?? '',
    whatsapp_endpoint: props.settings.whatsapp_endpoint ?? '',
    whatsapp_token: '',
    clear_whatsapp_token: false,
    hotel_provider_base_url: props.settings.hotel_provider_base_url ?? '',
    hotel_provider_token: '',
    clear_hotel_provider_token: false,
    provider_api_ssl_verify: Boolean(props.settings.provider_api_ssl_verify),
    provider_api_timeout: Number(props.settings.provider_api_timeout) > 0
        ? Number(props.settings.provider_api_timeout)
        : 60,
    feature_maintenance_mode: Boolean(props.settings.feature_maintenance_mode),
    feature_chat_enabled: Boolean(props.settings.feature_chat_enabled),
    feature_legacy_order_create: Boolean(props.settings.feature_legacy_order_create),
    section: 'company',
});

const smsTokenSet = computed(() => Boolean(props.settings.sms_token_set));
const whatsappTokenSet = computed(() => Boolean(props.settings.whatsapp_token_set));
const hotelProviderTokenSet = computed(() => Boolean(props.settings.hotel_provider_token_set));
const mailPasswordSet = computed(() => Boolean(props.settings.mail_password_set));

const flashSuccess = computed(() => page.props.flash?.success ?? '');
const flashError = computed(() => page.props.flash?.error ?? '');

const activeTabMeta = computed(() => tabs.find((tab) => tab.id === activeTab.value) ?? tabs[0]);

const advBalanceLabel = computed(() => {
    if (!props.adv_wallet?.available || props.adv_wallet.balance === null) {
        return '—';
    }

    return String(props.adv_wallet.balance);
});

const advStatusTone = computed(() => {
    if (!props.adv_wallet?.configured) {
        return 'idle';
    }
    if (props.adv_wallet.error) {
        return 'error';
    }
    if (props.adv_wallet.exhausted) {
        return 'exhausted';
    }

    return 'ok';
});

const testMailForm = useForm({
    recipient: '',
});

const fieldClass =
    'w-full rounded-xl border border-slate-200/90 bg-white px-3.5 py-2.5 text-sm text-slate-900 shadow-[inset_0_1px_0_rgba(255,255,255,0.6)] outline-none transition placeholder:text-slate-400 focus:border-[#2f6db8]/70 focus:ring-4 focus:ring-[#2f6db8]/12';

const submit = () => {
    form.section = activeTab.value;
    form.transform((data) => ({
        ...data,
        default_commission_percent:
            data.default_commission_percent === '' || data.default_commission_percent === null
                ? null
                : Number(data.default_commission_percent),
        logo_path: data.logo_path || null,
        support_email: data.support_email || null,
        support_phone: data.support_phone || null,
        noreply_email: data.noreply_email || null,
        info_email: data.info_email || null,
        feedback_email: data.feedback_email || null,
        sms_endpoint: data.sms_endpoint || null,
        whatsapp_endpoint: data.whatsapp_endpoint || null,
        sms_token: data.clear_sms_token ? null : (data.sms_token || null),
        whatsapp_token: data.clear_whatsapp_token ? null : (data.whatsapp_token || null),
        hotel_provider_base_url: data.hotel_provider_base_url || null,
        hotel_provider_token: data.clear_hotel_provider_token ? null : (data.hotel_provider_token || null),
        provider_api_ssl_verify: Boolean(data.provider_api_ssl_verify),
        provider_api_timeout: Math.max(5, Math.min(180, Number(data.provider_api_timeout) || 60)),
        mail_mailer: data.mail_mailer || null,
        mail_host: data.mail_host || null,
        mail_port:
            data.mail_port === '' || data.mail_port === null ? null : Number(data.mail_port),
        mail_encryption: data.mail_encryption || null,
        mail_username: data.mail_username || null,
        mail_password: data.clear_mail_password ? null : (data.mail_password || null),
    })).put(props.update_url, {
        preserveScroll: true,
    });
};

const sendTestMail = () => {
    testMailForm
        .transform((data) => ({
            recipient: typeof data.recipient === 'string' ? data.recipient.trim() || null : null,
        }))
        .post(props.test_mail_url, {
            preserveScroll: true,
            onFinish: () => {
                testMailForm.recipient = testMailForm.recipient ?? '';
            },
        });
};

const formatUpdatedAt = (value) => {
    if (!value) {
        return '';
    }

    const date = new Date(value);
    if (Number.isNaN(date.getTime())) {
        return value;
    }

    return new Intl.DateTimeFormat(locale.value === 'ar' ? 'ar-LY' : 'en-GB', {
        dateStyle: 'medium',
        timeStyle: 'short',
    }).format(date);
};

const modeBadgeClass = (mode) => {
    if (mode === 'configured') {
        return 'bg-emerald-50 text-emerald-800 ring-1 ring-emerald-200/80';
    }

    if (mode === 'simulated') {
        return 'bg-amber-50 text-amber-800 ring-1 ring-amber-200/80';
    }

    return 'bg-rose-50 text-rose-800 ring-1 ring-rose-200/80';
};
</script>

<template>
    <AdminLayout
        title="Settings"
        description="Company profile, mailboxes, message channels, and feature switches."
    >
        <Head :title="t('Settings')" />
        <section class="space-y-5">
            <header class="rounded-[1.75rem] border border-slate-200/80 bg-white p-5 shadow-sm sm:px-6">
                <div class="flex flex-wrap items-center gap-2 text-xs text-slate-500">
                    <span class="rounded-lg bg-slate-50 px-3 py-1.5 ring-1 ring-slate-200/80">
                        {{ t('Version') }} {{ settings.settings_version }}
                    </span>
                    <span v-if="settings.updated_at" class="rounded-lg bg-slate-50 px-3 py-1.5 ring-1 ring-slate-200/80">
                        {{ formatUpdatedAt(settings.updated_at) }}
                    </span>
                </div>

                <div
                    v-if="flashSuccess || flashError"
                    class="mt-4 space-y-2"
                >
                    <p
                        v-if="flashSuccess"
                        class="rounded-xl bg-emerald-50/90 px-4 py-3 text-sm text-emerald-800 ring-1 ring-emerald-100"
                    >
                        {{ translateText(flashSuccess) }}
                    </p>
                    <p
                        v-if="flashError"
                        class="rounded-xl bg-rose-50/90 px-4 py-3 text-sm text-rose-800 ring-1 ring-rose-100"
                    >
                        {{ translateText(flashError) }}
                    </p>
                </div>
            </header>

            <nav
                class="overflow-x-auto rounded-[1.5rem] border border-slate-200/80 bg-white/90 p-1.5 shadow-sm backdrop-blur"
                aria-label="Settings sections"
            >
                <div ref="tabStrip" class="flex min-w-max gap-1">
                    <button
                        v-for="tab in tabs"
                        :key="tab.id"
                        type="button"
                        :data-tab="tab.id"
                        class="rounded-xl px-4 py-2.5 text-sm font-medium transition"
                        :class="activeTab === tab.id
                            ? 'bg-[#2f6db8] text-white shadow-sm shadow-[#2f6db8]/25'
                            : 'text-slate-600 hover:bg-slate-50 hover:text-slate-900'"
                        @click="selectTab(tab.id)"
                    >
                        {{ t(tab.label) }}
                    </button>
                </div>
            </nav>

            <form
                class="overflow-hidden rounded-[1.75rem] border border-slate-200/80 bg-white shadow-sm"
                @submit.prevent="submit"
            >
                <div class="border-b border-slate-100 bg-slate-50/60 px-6 py-4 sm:px-8">
                    <h3 class="text-base font-semibold text-slate-900">{{ t(activeTabMeta.label) }}</h3>
                    <p class="mt-0.5 text-sm text-slate-500">
                        <template v-if="activeTab === 'channels'">
                            {{ t('Manage delivery channels and review ADV.ly messaging quota.') }}
                        </template>
                        <template v-else-if="activeTab === 'contact'">
                            {{ t('Customer-facing contacts and outbound mail delivery.') }}
                        </template>
                        <template v-else-if="activeTab === 'integrations'">
                            {{ t('Review channel health. Connection links and tokens are saved in Connection keys.') }}
                        </template>
                        <template v-else-if="activeTab === 'credentials'">
                            {{ t('Save tokens and connection links here. Other screens only show whether a connection is ready.') }}
                        </template>
                        <template v-else>
                            {{ t('Edit this section, then save when you are ready.') }}
                        </template>
                    </p>
                </div>

                <div class="space-y-8 p-6 sm:p-8">
                    <div v-show="activeTab === 'company'" class="grid gap-5 md:grid-cols-2">
                        <label class="block text-sm">
                            <span class="mb-1.5 block font-medium text-slate-700">{{ t('Company name') }}</span>
                            <input v-model="form.company_name" type="text" :class="fieldClass" />
                        </label>
                        <label class="block text-sm">
                            <span class="mb-1.5 block font-medium text-slate-700">{{ t('Tax ID') }}</span>
                            <input v-model="form.tax_id" type="text" :class="fieldClass" />
                        </label>
                        <label class="block text-sm md:col-span-2">
                            <span class="mb-1.5 block font-medium text-slate-700">{{ t('Address') }}</span>
                            <textarea v-model="form.company_address" rows="2" :class="fieldClass" />
                        </label>
                        <label class="block text-sm md:col-span-2">
                            <span class="mb-1.5 block font-medium text-slate-700">{{ t('Logo path (optional)') }}</span>
                            <input
                                v-model="form.logo_path"
                                type="text"
                                :class="fieldClass"
                                :placeholder="t('storage path or URL')"
                            />
                        </label>
                    </div>

                    <div v-show="activeTab === 'contact'" class="space-y-8">
                        <section class="rounded-2xl bg-slate-50/70 p-5 ring-1 ring-slate-100">
                            <h4 class="text-sm font-semibold text-slate-900">{{ t('Customer contact') }}</h4>
                            <p class="mt-1 text-sm text-slate-500">
                                {{ t('Shown in the app, email footers, and Reply-To for notifications.') }}
                            </p>
                            <div class="mt-4 grid gap-4 md:grid-cols-2">
                                <label class="block text-sm">
                                    <span class="mb-1.5 block font-medium text-slate-700">{{ t('Support email') }}</span>
                                    <input v-model="form.support_email" type="email" :class="fieldClass" placeholder="support@booke.ly" />
                                </label>
                                <label class="block text-sm">
                                    <span class="mb-1.5 block font-medium text-slate-700">{{ t('Support phone') }}</span>
                                    <input v-model="form.support_phone" type="text" :class="fieldClass" placeholder="+218…" />
                                </label>
                            </div>
                        </section>

                        <section class="rounded-2xl bg-slate-50/70 p-5 ring-1 ring-slate-100">
                            <h4 class="text-sm font-semibold text-slate-900">{{ t('Notification & mailbox emails') }}</h4>
                            <p class="mt-1 text-sm text-slate-500">
                                {{ t('Mailbox roles and display names used as From/Reply-To across the app.') }}
                            </p>
                            <div class="mt-4 grid gap-4 md:grid-cols-2">
                                <label class="block text-sm">
                                    <span class="mb-1.5 block font-medium text-slate-700">{{ t('No-reply / From email') }}</span>
                                    <input v-model="form.noreply_email" type="email" :class="fieldClass" placeholder="no-reply@booke.ly" />
                                    <span class="mt-1.5 block text-xs text-slate-500">{{ t('Used as From for OTPs, bookings, and system notifications.') }}</span>
                                </label>
                                <label class="block text-sm">
                                    <span class="mb-1.5 block font-medium text-slate-700">{{ t('Email from name') }}</span>
                                    <input v-model="form.email_from_name" type="text" :class="fieldClass" />
                                </label>
                                <label class="block text-sm">
                                    <span class="mb-1.5 block font-medium text-slate-700">{{ t('Info email') }}</span>
                                    <input v-model="form.info_email" type="email" :class="fieldClass" placeholder="info@booke.ly" />
                                </label>
                                <label class="block text-sm">
                                    <span class="mb-1.5 block font-medium text-slate-700">{{ t('Feedback email') }}</span>
                                    <input v-model="form.feedback_email" type="email" :class="fieldClass" placeholder="feedback@booke.ly" />
                                </label>
                            </div>
                        </section>

                        <section class="rounded-2xl bg-slate-50/70 p-5 ring-1 ring-slate-100">
                            <h4 class="text-sm font-semibold text-slate-900">{{ t('SMTP delivery') }}</h4>
                            <p class="mt-1 text-sm text-slate-500">
                                {{ t('Configure the outbound mail server here. Leave the mailer empty to keep the saved server default until you save SMTP values.') }}
                            </p>
                            <div class="mt-4 grid gap-4 md:grid-cols-2">
                                <label class="block text-sm">
                                    <span class="mb-1.5 block font-medium text-slate-700">{{ t('Mailer') }}</span>
                                    <select v-model="form.mail_mailer" :class="fieldClass">
                                        <option value="">{{ t('Use saved server default') }}</option>
                                        <option value="smtp">SMTP</option>
                                        <option value="log">{{ t('Log only (dev)') }}</option>
                                    </select>
                                </label>
                                <label class="block text-sm">
                                    <span class="mb-1.5 block font-medium text-slate-700">{{ t('SMTP host') }}</span>
                                    <input v-model="form.mail_host" type="text" :class="fieldClass" placeholder="smtp.example.com" />
                                </label>
                                <label class="block text-sm">
                                    <span class="mb-1.5 block font-medium text-slate-700">{{ t('SMTP port') }}</span>
                                    <input v-model="form.mail_port" type="number" min="1" max="65535" :class="fieldClass" placeholder="587" />
                                </label>
                                <label class="block text-sm">
                                    <span class="mb-1.5 block font-medium text-slate-700">{{ t('Encryption') }}</span>
                                    <select v-model="form.mail_encryption" :class="fieldClass">
                                        <option value="">{{ t('Auto / none') }}</option>
                                        <option value="tls">TLS</option>
                                        <option value="ssl">SSL</option>
                                        <option value="none">{{ t('None') }}</option>
                                    </select>
                                </label>
                                <label class="block text-sm">
                                    <span class="mb-1.5 block font-medium text-slate-700">{{ t('SMTP username') }}</span>
                                    <input v-model="form.mail_username" type="text" :class="fieldClass" autocomplete="off" />
                                </label>
                                <div class="block text-sm md:col-span-2">
                                    <p class="text-sm text-slate-600">
                                        {{ t('The SMTP password is saved in Connection keys.') }}
                                    </p>
                                    <button
                                        type="button"
                                        class="mt-2 text-sm font-medium text-[#2f6db8] hover:underline"
                                        @click="selectTab('credentials')"
                                    >
                                        {{ t('Open connection keys') }}
                                    </button>
                                </div>
                            </div>
                            <div class="mt-4 flex flex-wrap items-end gap-3 rounded-xl border border-dashed border-slate-200 bg-white/70 p-4">
                                <label class="block min-w-[200px] flex-1 text-sm">
                                    <span class="mb-1.5 block font-medium text-slate-700">{{ t('Test recipient (optional)') }}</span>
                                    <input
                                        v-model="testMailForm.recipient"
                                        type="email"
                                        name="test_mail_recipient"
                                        autocomplete="off"
                                        :class="fieldClass"
                                        :placeholder="t('e.g. you@example.com')"
                                    />
                                </label>
                                <button
                                    type="button"
                                    class="rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-sm font-medium text-slate-800 transition hover:border-slate-300 hover:bg-slate-50 disabled:opacity-60"
                                    :disabled="testMailForm.processing"
                                    @click="sendTestMail"
                                >
                                    {{ testMailForm.processing ? t('Sending…') : t('Send test email') }}
                                </button>
                            </div>
                            <p v-if="testMailForm.errors.recipient" class="mt-2 text-sm text-rose-700">
                                {{ testMailForm.errors.recipient }}
                            </p>
                        </section>
                    </div>

                    <div v-show="activeTab === 'localization'" class="grid gap-5 md:grid-cols-3">
                        <label class="block text-sm">
                            <span class="mb-1.5 block font-medium text-slate-700">{{ t('Default currency') }}</span>
                            <input v-model="form.default_currency" type="text" maxlength="3" :class="fieldClass" />
                        </label>
                        <label class="block text-sm">
                            <span class="mb-1.5 block font-medium text-slate-700">{{ t('Timezone') }}</span>
                            <input v-model="form.timezone" type="text" :class="fieldClass" />
                        </label>
                        <label class="block text-sm">
                            <span class="mb-1.5 block font-medium text-slate-700">{{ t('Locale') }}</span>
                            <input v-model="form.locale" type="text" :class="fieldClass" />
                        </label>
                    </div>

                    <div v-show="activeTab === 'margins'" class="max-w-xl space-y-4">
                        <p class="rounded-xl bg-slate-50 px-4 py-3 text-sm leading-6 text-slate-600 ring-1 ring-slate-100">
                            {{ t('Resolution order: payload hints → provider commission → platform default → zero margin. Historical orders are never rewritten.') }}
                        </p>
                        <label class="block text-sm">
                            <span class="mb-1.5 block font-medium text-slate-700">{{ t('Default commission %') }}</span>
                            <input
                                v-model="form.default_commission_percent"
                                type="number"
                                min="0"
                                max="100"
                                step="0.01"
                                :class="fieldClass"
                            />
                        </label>
                    </div>

                    <div v-show="activeTab === 'channels'" class="space-y-6">
                        <div
                            v-if="adv_wallet?.configured"
                            class="relative overflow-hidden rounded-2xl p-5 ring-1"
                            :class="{
                                'bg-gradient-to-br from-rose-50 via-white to-rose-50/40 ring-rose-200/80': advStatusTone === 'exhausted' || advStatusTone === 'error',
                                'bg-gradient-to-br from-[#eef5fb] via-white to-slate-50 ring-[#2f6db8]/20': advStatusTone === 'ok',
                            }"
                        >
                            <div class="flex flex-col gap-5 sm:flex-row sm:items-center sm:justify-between">
                                <div class="min-w-0">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <p class="text-[11px] font-semibold  text-[#2f6db8]">
                                            ADV.ly
                                        </p>
                                        <span
                                            class="rounded-md px-2 py-0.5 text-[11px] font-medium"
                                            :class="{
                                                'bg-emerald-100 text-emerald-800': advStatusTone === 'ok',
                                                'bg-rose-100 text-rose-800': advStatusTone === 'exhausted' || advStatusTone === 'error',
                                            }"
                                        >
                                            <template v-if="advStatusTone === 'ok'">{{ t('Connected') }}</template>
                                            <template v-else-if="advStatusTone === 'exhausted'">{{ t('Quota empty') }}</template>
                                            <template v-else>{{ t('Unavailable') }}</template>
                                        </span>
                                    </div>
                                    <h4 class="mt-2 text-lg font-semibold text-slate-950">
                                        {{ t('ADV.ly SMS wallet') }}
                                    </h4>
                                    <p class="mt-1 text-sm text-slate-600">
                                        {{ adv_wallet.name || 'SMS Wallet' }}
                                        <span v-if="adv_wallet.team_id" class="text-slate-400"> · {{ t('team :id', { id: adv_wallet.team_id }) }}</span>
                                    </p>
                                </div>
                                <div class="shrink-0 rounded-2xl bg-white/80 px-5 py-4 text-center shadow-sm ring-1 ring-slate-200/70 sm:min-w-[140px]">
                                    <p class="text-xs font-semibold text-slate-500">
                                        {{ t('Quota balance') }}
                                    </p>
                                    <p
                                        class="mt-1 text-3xl font-semibold tabular-nums"
                                        :class="advStatusTone === 'exhausted' ? 'text-rose-700' : 'text-slate-950'"
                                    >
                                        {{ advBalanceLabel }}
                                    </p>
                                </div>
                            </div>

                            <p
                                v-if="advStatusTone === 'exhausted'"
                                class="mt-4 text-sm leading-6 text-rose-800"
                            >
                                {{ t('ADV quota is exhausted. Top up the wallet on ADV.ly so SMS/OTP can send. Admins are emailed when this happens.') }}
                            </p>
                            <p
                                v-else-if="advStatusTone === 'error'"
                                class="mt-4 text-sm leading-6 text-rose-800"
                            >
                                {{ t('Could not load ADV wallet balance.') }}
                                <span class="text-rose-700/80">{{ adv_wallet.error }}</span>
                            </p>
                            <p
                                v-else
                                class="mt-4 text-sm leading-6 text-slate-600"
                            >
                                {{ t('ADV.ly is connected. SMS and OTP use this wallet balance.') }}
                            </p>
                        </div>

                        <div class="grid gap-3 sm:grid-cols-2">
                            <label class="flex cursor-pointer items-center justify-between gap-3 rounded-2xl bg-slate-50/80 px-4 py-3.5 ring-1 ring-slate-100 transition hover:bg-slate-50">
                                <span>
                                    <span class="block text-sm font-medium text-slate-900">{{ t('Email enabled') }}</span>
                                    <span class="mt-0.5 block text-xs text-slate-500">{{ t('From name and mailbox addresses are under Contact & Emails.') }}</span>
                                </span>
                                <input v-model="form.channel_email_enabled" type="checkbox" class="h-4 w-4 rounded border-slate-300 text-[#2f6db8] focus:ring-[#2f6db8]/30" />
                            </label>
                            <label class="flex cursor-pointer items-center justify-between gap-3 rounded-2xl bg-slate-50/80 px-4 py-3.5 ring-1 ring-slate-100 transition hover:bg-slate-50">
                                <span>
                                    <span class="block text-sm font-medium text-slate-900">{{ t('Push enabled') }}</span>
                                    <span class="mt-0.5 block text-xs text-slate-500">
                                        {{ t('Upload the Firebase service account file from Notifications.') }}
                                        <a :href="notifications_url" class="font-medium text-[#2f6db8] hover:underline" @click.stop>
                                            {{ t('Open notifications setup') }}
                                        </a>
                                    </span>
                                </span>
                                <input v-model="form.channel_push_enabled" type="checkbox" class="h-4 w-4 rounded border-slate-300 text-[#2f6db8] focus:ring-[#2f6db8]/30" />
                            </label>
                        </div>

                        <section class="rounded-2xl bg-slate-50/70 p-5 ring-1 ring-slate-100">
                            <div class="flex flex-wrap items-start justify-between gap-3">
                                <div>
                                    <h4 class="text-sm font-semibold text-slate-900">{{ t('SMS gateway') }}</h4>
                                    <p class="mt-1 text-sm text-slate-500">
                                        {{ t('Turn SMS on here. The endpoint and token are saved in Connection keys.') }}
                                    </p>
                                </div>
                                <label class="inline-flex items-center gap-2 rounded-lg bg-white px-3 py-1.5 text-sm text-slate-700 ring-1 ring-slate-200">
                                    <input v-model="form.channel_sms_enabled" type="checkbox" class="rounded border-slate-300 text-[#2f6db8] focus:ring-[#2f6db8]/30" />
                                    {{ t('SMS enabled') }}
                                </label>
                            </div>
                            <div class="mt-4 grid gap-4 md:grid-cols-2">
                                <label class="block text-sm">
                                    <span class="mb-1.5 block font-medium text-slate-700">{{ t('SMS sender name') }}</span>
                                    <input v-model="form.sms_sender_name" type="text" :class="fieldClass" />
                                </label>
                                <div class="block text-sm md:col-span-2">
                                    <p class="text-sm text-slate-600">
                                        {{ smsTokenSet ? t('SMS link and token are saved.') : t('SMS link and token are not saved yet.') }}
                                    </p>
                                    <button
                                        type="button"
                                        class="mt-2 text-sm font-medium text-[#2f6db8] hover:underline"
                                        @click="selectTab('credentials')"
                                    >
                                        {{ t('Open connection keys') }}
                                    </button>
                                </div>
                            </div>
                        </section>

                        <section class="rounded-2xl bg-slate-50/70 p-5 ring-1 ring-slate-100">
                            <div class="flex flex-wrap items-start justify-between gap-3">
                                <div>
                                    <h4 class="text-sm font-semibold text-slate-900">{{ t('WhatsApp gateway') }}</h4>
                                    <p class="mt-1 text-sm text-slate-500">
                                        {{ t('Turn WhatsApp on here. The endpoint and token are saved in Connection keys.') }}
                                    </p>
                                </div>
                                <label class="inline-flex items-center gap-2 rounded-lg bg-white px-3 py-1.5 text-sm text-slate-700 ring-1 ring-slate-200">
                                    <input v-model="form.channel_whatsapp_enabled" type="checkbox" class="rounded border-slate-300 text-[#2f6db8] focus:ring-[#2f6db8]/30" />
                                    {{ t('WhatsApp enabled') }}
                                </label>
                            </div>
                            <div class="mt-4 grid gap-4 md:grid-cols-2">
                                <label class="block text-sm">
                                    <span class="mb-1.5 block font-medium text-slate-700">{{ t('WhatsApp sender name') }}</span>
                                    <input v-model="form.whatsapp_sender_name" type="text" :class="fieldClass" />
                                </label>
                                <div class="block text-sm md:col-span-2">
                                    <p class="text-sm text-slate-600">
                                        {{ whatsappTokenSet ? t('WhatsApp link and token are saved.') : t('WhatsApp link and token are not saved yet.') }}
                                    </p>
                                    <button
                                        type="button"
                                        class="mt-2 text-sm font-medium text-[#2f6db8] hover:underline"
                                        @click="selectTab('credentials')"
                                    >
                                        {{ t('Open connection keys') }}
                                    </button>
                                </div>
                            </div>
                        </section>
                    </div>

                    <div v-show="activeTab === 'features'" class="grid gap-3 max-w-2xl">
                        <label class="flex cursor-pointer items-center justify-between gap-3 rounded-2xl bg-slate-50/80 px-4 py-3.5 ring-1 ring-slate-100">
                            <span>
                                <span class="block text-sm font-medium text-slate-900">{{ t('Maintenance mode') }}</span>
                                <span v-if="!can_manage_sensitive_flags" class="mt-0.5 block text-xs text-slate-500">{{ t('super admin only') }}</span>
                            </span>
                            <input
                                v-model="form.feature_maintenance_mode"
                                type="checkbox"
                                class="h-4 w-4 rounded border-slate-300 text-[#2f6db8] focus:ring-[#2f6db8]/30"
                                :disabled="!can_manage_sensitive_flags"
                            />
                        </label>
                        <label class="flex cursor-pointer items-center justify-between gap-3 rounded-2xl bg-slate-50/80 px-4 py-3.5 ring-1 ring-slate-100">
                            <span class="text-sm font-medium text-slate-900">{{ t('Support chat enabled') }}</span>
                            <input v-model="form.feature_chat_enabled" type="checkbox" class="h-4 w-4 rounded border-slate-300 text-[#2f6db8] focus:ring-[#2f6db8]/30" />
                        </label>
                        <label class="flex cursor-pointer items-center justify-between gap-3 rounded-2xl bg-slate-50/80 px-4 py-3.5 ring-1 ring-slate-100">
                            <span>
                                <span class="block text-sm font-medium text-slate-900">{{ t('Legacy order create') }}</span>
                                <span v-if="!can_manage_sensitive_flags" class="mt-0.5 block text-xs text-slate-500">{{ t('super admin only') }}</span>
                            </span>
                            <input
                                v-model="form.feature_legacy_order_create"
                                type="checkbox"
                                class="h-4 w-4 rounded border-slate-300 text-[#2f6db8] focus:ring-[#2f6db8]/30"
                                :disabled="!can_manage_sensitive_flags"
                            />
                        </label>
                    </div>

                    <div v-show="activeTab === 'integrations'" class="space-y-6">
                        <section class="rounded-2xl bg-slate-50/70 p-5 ring-1 ring-slate-100">
                            <div class="flex flex-wrap items-start justify-between gap-3">
                                <div>
                                    <h4 class="text-sm font-semibold text-slate-900">{{ t('Flight Agency API') }}</h4>
                                    <p class="mt-1 text-sm text-slate-500">
                                        {{ t('The agency link and token are managed in Settings.') }}
                                    </p>
                                </div>
                                <span
                                    class="rounded-md px-2.5 py-1 text-xs font-medium"
                                    :class="settings.hotel_provider_configured
                                        ? 'bg-emerald-50 text-emerald-800 ring-1 ring-emerald-200/80'
                                        : 'bg-amber-50 text-amber-900 ring-1 ring-amber-200/80'"
                                >
                                    {{ settings.hotel_provider_configured ? t('Connected') : t('Not connected') }}
                                </span>
                            </div>
                            <button
                                type="button"
                                class="mt-4 text-sm font-medium text-[#2f6db8] hover:underline"
                                @click="selectTab('credentials')"
                            >
                                {{ t('Open connection keys') }}
                            </button>
                        </section>

                        <div class="grid gap-3">
                            <p class="text-sm font-medium text-slate-800">{{ t('Channel health') }}</p>
                            <div
                                v-for="status in channel_statuses"
                                :key="status.channel"
                                class="flex flex-wrap items-center justify-between gap-3 rounded-2xl bg-slate-50/80 px-4 py-3.5 ring-1 ring-slate-100"
                            >
                                <div>
                                    <p class="text-sm font-medium text-slate-900">{{ t(status.channel) }}</p>
                                    <p class="text-xs text-slate-500">{{ status.provider }}</p>
                                </div>
                                <div class="flex items-center gap-2">
                                    <span
                                        class="rounded-md px-2.5 py-1 text-xs font-medium"
                                        :class="status.enabled ? 'bg-[#2f6db8] text-white' : 'bg-slate-200/80 text-slate-600'"
                                    >
                                        {{ status.enabled ? t('Enabled') : t('Disabled') }}
                                    </span>
                                    <span class="rounded-md px-2.5 py-1 text-xs font-medium" :class="modeBadgeClass(status.mode)">
                                        {{ t(status.mode) }}
                                    </span>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div v-show="activeTab === 'credentials'" class="space-y-6">
                        <p class="text-sm text-slate-600">
                            {{ t('These values stay in Settings. Leave a token blank to keep the saved one.') }}
                        </p>

                        <section class="rounded-2xl bg-slate-50/70 p-5 ring-1 ring-slate-100">
                            <div class="flex flex-wrap items-start justify-between gap-3">
                                <div>
                                    <h4 class="text-sm font-semibold text-slate-900">{{ t('Flight Agency API') }}</h4>
                                    <p class="mt-1 text-sm text-slate-500">
                                        {{ t('Used for flights, hotel search, and agent booking.') }}
                                    </p>
                                </div>
                                <span
                                    class="rounded-md px-2.5 py-1 text-xs font-medium"
                                    :class="settings.hotel_provider_configured
                                        ? 'bg-emerald-50 text-emerald-800 ring-1 ring-emerald-200/80'
                                        : 'bg-amber-50 text-amber-900 ring-1 ring-amber-200/80'"
                                >
                                    {{ settings.hotel_provider_configured ? t('Connected') : t('Not connected') }}
                                </span>
                            </div>
                            <div class="mt-4 grid gap-4 md:grid-cols-2">
                                <label class="block text-sm md:col-span-2">
                                    <span class="mb-1.5 block font-medium text-slate-700">{{ t('Agency base URL') }}</span>
                                    <input
                                        v-model="form.hotel_provider_base_url"
                                        type="url"
                                        :class="fieldClass"
                                        placeholder="https://atom.ly/agency/median/api/v1"
                                    />
                                </label>
                                <label class="block text-sm md:col-span-2">
                                    <span class="mb-1.5 block font-medium text-slate-700">{{ t('Agency token') }}</span>
                                    <input
                                        v-model="form.hotel_provider_token"
                                        type="password"
                                        autocomplete="new-password"
                                        :class="fieldClass"
                                        :placeholder="hotelProviderTokenSet ? '•••••••• (saved — enter new to replace)' : t('Paste token')"
                                    />
                                    <span v-if="hotelProviderTokenSet" class="mt-1.5 flex flex-wrap items-center gap-3 text-xs text-slate-500">
                                        <span>{{ t('Token is saved.') }}</span>
                                        <label class="inline-flex items-center gap-1.5 text-rose-700">
                                            <input v-model="form.clear_hotel_provider_token" type="checkbox" class="rounded border-slate-300" />
                                            {{ t('Clear token') }}
                                        </label>
                                    </span>
                                </label>
                                <label class="block text-sm">
                                    <span class="mb-1.5 block font-medium text-slate-700">{{ t('Agency timeout (seconds)') }}</span>
                                    <input
                                        v-model.number="form.provider_api_timeout"
                                        type="number"
                                        min="5"
                                        max="180"
                                        step="1"
                                        :class="fieldClass"
                                    />
                                    <span class="mt-1 block text-xs text-slate-500">
                                        {{ t('How long Booke waits for Agency before failing (5–180). Does not fix a blocked server network.') }}
                                    </span>
                                </label>
                                <label class="flex items-start gap-2.5 rounded-xl border border-amber-200 bg-amber-50/70 px-3.5 py-3 text-sm text-amber-950 md:col-span-2">
                                    <input
                                        v-model="form.provider_api_ssl_verify"
                                        type="checkbox"
                                        class="mt-0.5 h-4 w-4 rounded border-slate-300 text-[#2f6db8] focus:ring-[#2f6db8]/30"
                                    />
                                    <span>
                                        <span class="block font-medium">{{ t('Verify agency SSL certificate') }}</span>
                                        <span class="mt-1 block text-xs leading-snug text-amber-900/80">{{ t('Keep unchecked if Fill missing returns no fares / timeouts. Re-enable after TLS is confirmed.') }}</span>
                                    </span>
                                </label>
                            </div>
                        </section>

                        <section class="rounded-2xl bg-slate-50/70 p-5 ring-1 ring-slate-100">
                            <h4 class="text-sm font-semibold text-slate-900">{{ t('SMS gateway') }}</h4>
                            <p class="mt-1 text-sm text-slate-500">
                                {{ t('Needs an API endpoint and a bearer token. Leave the token blank to keep the current one.') }}
                            </p>
                            <div class="mt-4 grid gap-4 md:grid-cols-2">
                                <label class="block text-sm md:col-span-2">
                                    <span class="mb-1.5 block font-medium text-slate-700">{{ t('SMS endpoint') }}</span>
                                    <input v-model="form.sms_endpoint" type="url" :class="fieldClass" placeholder="https://…" />
                                </label>
                                <label class="block text-sm md:col-span-2">
                                    <span class="mb-1.5 block font-medium text-slate-700">{{ t('SMS token') }}</span>
                                    <input
                                        v-model="form.sms_token"
                                        type="password"
                                        autocomplete="new-password"
                                        :class="fieldClass"
                                        :placeholder="smsTokenSet ? '•••••••• (saved — enter new to replace)' : t('Paste token')"
                                    />
                                    <span v-if="smsTokenSet" class="mt-1.5 flex flex-wrap items-center gap-3 text-xs text-slate-500">
                                        <span>{{ t('Token is saved.') }}</span>
                                        <label class="inline-flex items-center gap-1.5 text-rose-700">
                                            <input v-model="form.clear_sms_token" type="checkbox" class="rounded border-slate-300" />
                                            {{ t('Clear token') }}
                                        </label>
                                    </span>
                                </label>
                            </div>
                        </section>

                        <section class="rounded-2xl bg-slate-50/70 p-5 ring-1 ring-slate-100">
                            <h4 class="text-sm font-semibold text-slate-900">{{ t('WhatsApp gateway') }}</h4>
                            <p class="mt-1 text-sm text-slate-500">
                                {{ t('Needs an API endpoint and a bearer token. Leave the token blank to keep the current one.') }}
                            </p>
                            <div class="mt-4 grid gap-4 md:grid-cols-2">
                                <label class="block text-sm md:col-span-2">
                                    <span class="mb-1.5 block font-medium text-slate-700">{{ t('WhatsApp endpoint') }}</span>
                                    <input v-model="form.whatsapp_endpoint" type="url" :class="fieldClass" placeholder="https://…" />
                                </label>
                                <label class="block text-sm md:col-span-2">
                                    <span class="mb-1.5 block font-medium text-slate-700">{{ t('WhatsApp token') }}</span>
                                    <input
                                        v-model="form.whatsapp_token"
                                        type="password"
                                        autocomplete="new-password"
                                        :class="fieldClass"
                                        :placeholder="whatsappTokenSet ? '•••••••• (saved — enter new to replace)' : t('Paste token')"
                                    />
                                    <span v-if="whatsappTokenSet" class="mt-1.5 flex flex-wrap items-center gap-3 text-xs text-slate-500">
                                        <span>{{ t('Token is saved.') }}</span>
                                        <label class="inline-flex items-center gap-1.5 text-rose-700">
                                            <input v-model="form.clear_whatsapp_token" type="checkbox" class="rounded border-slate-300" />
                                            {{ t('Clear token') }}
                                        </label>
                                    </span>
                                </label>
                            </div>
                        </section>

                        <section class="rounded-2xl bg-slate-50/70 p-5 ring-1 ring-slate-100">
                            <h4 class="text-sm font-semibold text-slate-900">{{ t('SMTP password') }}</h4>
                            <p class="mt-1 text-sm text-slate-500">
                                {{ t('The mail server address stays under Contact and Emails. Only the password is saved here.') }}
                            </p>
                            <label class="mt-4 block text-sm">
                                <span class="mb-1.5 block font-medium text-slate-700">{{ t('SMTP password') }}</span>
                                <input
                                    v-model="form.mail_password"
                                    type="password"
                                    autocomplete="new-password"
                                    :class="fieldClass"
                                    :placeholder="mailPasswordSet ? '•••••••• (saved — enter new to replace)' : t('Paste password')"
                                />
                                <span v-if="mailPasswordSet" class="mt-1.5 flex flex-wrap items-center gap-3 text-xs text-slate-500">
                                    <span>{{ t('Password is saved.') }}</span>
                                    <label class="inline-flex items-center gap-1.5 text-rose-700">
                                        <input v-model="form.clear_mail_password" type="checkbox" class="rounded border-slate-300" />
                                        {{ t('Clear password') }}
                                    </label>
                                </span>
                            </label>
                        </section>

                        <section class="rounded-2xl bg-slate-50/70 p-5 ring-1 ring-slate-100">
                            <h4 class="text-sm font-semibold text-slate-900">{{ t('Firebase credentials') }}</h4>
                            <p class="mt-1 text-sm text-slate-500">
                                {{ t('Upload the Firebase service account file from Notifications. The file is stored on the server.') }}
                            </p>
                            <a :href="notifications_url" class="mt-3 inline-flex text-sm font-medium text-[#2f6db8] hover:underline">
                                {{ t('Open notifications setup') }}
                            </a>
                        </section>
                    </div>
                </div>

                <div
                    class="flex flex-col gap-3 border-t border-slate-100 bg-slate-50/50 px-6 py-4 sm:flex-row sm:items-center sm:justify-between sm:px-8"
                >
                    <div v-if="Object.keys(form.errors).length" class="text-sm text-rose-700">
                        <p v-for="(error, key) in form.errors" :key="key">{{ error }}</p>
                    </div>
                    <p v-else class="text-sm text-slate-500">
                        {{ t('Changes apply after you save this section.') }}
                    </p>
                    <button
                        type="submit"
                        class="inline-flex items-center justify-center rounded-xl bg-[#2f6db8] px-5 py-2.5 text-sm font-semibold text-white shadow-sm shadow-[#2f6db8]/25 transition hover:bg-[#255991] disabled:opacity-60"
                        :disabled="form.processing"
                    >
                        {{ form.processing ? t('Saving…') : t('Save settings') }}
                    </button>
                </div>
            </form>
        </section>
    </AdminLayout>
</template>
