<script setup>
import { computed, ref, watch } from 'vue';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import AdminLayout from '../../layouts/AdminLayout.vue';
import AdminBadge from '../../components/AdminBadge.vue';
import AdminButton from '../../components/AdminButton.vue';
import TemplateManager from '../components/TemplateManager.vue';
import FirebaseSettingsPanel from '../components/FirebaseSettingsPanel.vue';
import { useAdminLocale } from '../../composables/useAdminLocale';
import { useAdminConfirm } from '../../composables/useAdminConfirm';

const props = defineProps({
    dashboard: { type: Object, required: true },
});

const { t, isArabic, translateText } = useAdminLocale();
const { confirm } = useAdminConfirm();
const page = usePage();

const previewMode = ref('phone');
const previewLocale = ref('ar');
const activitySearch = ref('');
const showFailedOnly = ref(false);
const showAdvancedFilters = ref(false);

const tabAliases = {
    overview: 'status',
    channels: 'status',
    logs: 'status',
    templates: 'messages',
    tools: 'send',
    status: 'status',
    messages: 'messages',
    send: 'send',
    compose: 'send',
    activity: 'status',
};

const requestedParams = new URLSearchParams(typeof window === 'undefined' ? '' : window.location.search);
const activeTab = ref(tabAliases[requestedParams.get('tab')] ?? 'send');
const showFirebaseSetup = ref(requestedParams.get('setup') === 'firebase');

const flashSuccess = computed(() => page.props.flash?.success ?? '');
const flashError = computed(() => page.props.flash?.error ?? '');

const failedLogs = computed(() => props.dashboard.failed_logs ?? []);
const recentLogs = computed(() => props.dashboard.logs ?? []);
const failedCount = computed(() => props.dashboard.metrics?.failed_logs ?? failedLogs.value.length);
const sentCount = computed(() => props.dashboard.metrics?.sent_logs ?? 0);
const firebase = computed(() => props.dashboard.firebase ?? {
    configured: false,
    project_id: null,
    client_email: null,
    path: '',
    has_backup: false,
});

const tabs = computed(() => [
    { id: 'send', label: t('Compose') },
    { id: 'status', label: t('Activity') },
    { id: 'messages', label: t('Templates') },
]);

const pushTargets = computed(() => props.dashboard.push_targets ?? []);
const pushAudienceCount = computed(() => props.dashboard.push_audience_count ?? pushTargets.value.length);
const templates = computed(() => props.dashboard.templates ?? []);
const templateCategories = computed(() => props.dashboard.template_categories ?? []);
const availableChannels = computed(() => props.dashboard.available_channels ?? ['in_app', 'email', 'push', 'sms', 'whatsapp']);

const pushForm = useForm({
    user_id: 'all',
    title: '',
    body: '',
});

const selectedTemplateId = ref('');

const activeTemplates = computed(() =>
    (templates.value ?? []).filter((item) => item.is_active !== false),
);

const filteredActivityLogs = computed(() => {
    const query = activitySearch.value.trim().toLowerCase();
    const source = showFailedOnly.value ? failedLogs.value : recentLogs.value;

    if (!query) {
        return source;
    }

    return source.filter((log) => {
        const haystack = [
            log.template_code,
            log.template_label,
            log.template_label_ar,
            log.channel,
            log.status,
            log.user?.name,
            log.user?.email,
            log.created_at,
        ]
            .filter(Boolean)
            .join(' ')
            .toLowerCase();

        return haystack.includes(query);
    });
});

const templateLabel = (template) => {
    if (!template) {
        return '';
    }

    return isArabic.value
        ? (template.label_ar || template.name || template.code)
        : (template.label || template.name || template.code);
};

const isPreviewArabic = computed(() => previewLocale.value === 'ar');

const contentFromTemplate = (template, locale = previewLocale.value) => {
    if (!template) {
        return { title: '', body: '' };
    }

    if (locale === 'ar') {
        return {
            title: template.translations?.ar?.subject || template.subject || template.label_ar || template.name || '',
            body: template.translations?.ar?.body || template.body || '',
        };
    }

    return {
        title: template.subject || template.label || template.name || '',
        body: template.body || '',
    };
};

const applyTemplate = (templateId, { switchChannel = true } = {}) => {
    selectedTemplateId.value = templateId === null || templateId === undefined ? '' : String(templateId);

    if (!selectedTemplateId.value) {
        return;
    }

    const template = activeTemplates.value.find((item) => String(item.id) === selectedTemplateId.value);

    if (!template) {
        return;
    }

    const content = contentFromTemplate(template, previewLocale.value);
    pushForm.title = content.title;
    pushForm.body = content.body;

    if (!switchChannel) {
        return;
    }

    const channels = template.channels ?? [];

    if (channels.includes('email') && !channels.includes('push')) {
        previewMode.value = 'email';
    } else if (channels.includes('push')) {
        previewMode.value = 'phone';
    }
};

const setPreviewLocale = (locale) => {
    previewLocale.value = locale;

    if (selectedTemplateId.value) {
        applyTemplate(selectedTemplateId.value, { switchChannel: false });
    }
};

const syncTemplates = () => {
    router.post(route('admin.notifications.templates.sync'), {}, { preserveScroll: true });
};

const hasPreviewContent = computed(() => Boolean(pushForm.title.trim() || pushForm.body.trim()));
const previewTitle = computed(() => pushForm.title.trim() || t('Notification title'));
const previewBody = computed(() => pushForm.body.trim() || t('Your message will appear here'));
const titleCount = computed(() => pushForm.title?.length ?? 0);
const bodyCount = computed(() => pushForm.body?.length ?? 0);
const canSend = computed(() => firebase.value.configured && pushAudienceCount.value > 0);
const previewDir = computed(() => (isPreviewArabic.value ? 'rtl' : 'ltr'));

const selectedTarget = computed(() => {
    if (String(pushForm.user_id) === 'all') {
        return null;
    }

    return pushTargets.value.find((item) => String(item.id) === String(pushForm.user_id)) ?? null;
});

const recipientLabel = computed(() => {
    if (String(pushForm.user_id) === 'all') {
        return `${t('Everyone')} · ${pushAudienceCount.value}`;
    }

    return selectedTarget.value?.name || selectedTarget.value?.email || t('Customer');
});

const emailToLabel = computed(() => {
    if (String(pushForm.user_id) === 'all') {
        return t('Everyone');
    }

    return selectedTarget.value?.email || selectedTarget.value?.name || t('Customer');
});

const layoutTitle = computed(() => (showFirebaseSetup.value ? 'Firebase Settings' : 'Notifications'));
const layoutDescription = computed(() => (
    showFirebaseSetup.value
        ? 'Upload the Firebase file so phone notifications can be sent.'
        : 'Write a message, review past sends, and edit reusable templates.'
));

const changeTab = (tabId) => {
    if (!tabs.value.some((tab) => tab.id === tabId)) {
        return;
    }

    activeTab.value = tabId;
};

const openFirebaseSettings = () => {
    showFirebaseSetup.value = true;
};

const closeFirebaseSettings = () => {
    showFirebaseSetup.value = false;
};

watch(activeTab, (tabId) => {
    if (typeof window === 'undefined' || showFirebaseSetup.value) {
        return;
    }

    const url = new URL(window.location.href);
    url.searchParams.set('tab', tabId);
    window.history.replaceState({}, '', url);
});

watch(showFirebaseSetup, (open) => {
    if (typeof window === 'undefined') {
        return;
    }

    const url = new URL(window.location.href);

    if (open) {
        url.searchParams.set('setup', 'firebase');
    } else {
        url.searchParams.delete('setup');
        url.searchParams.set('tab', activeTab.value);
    }

    window.history.replaceState({}, '', url);
});

const sendTestPush = async () => {
    if (String(pushForm.user_id) === 'all') {
        if (!await confirm({
            title: t('Confirm action'),
            message: t('Send this message to everyone with the app?'),
            confirmLabel: t('Send'),
        })) {
            return;
        }
    }

    pushForm.post(route('admin.notifications.push-test'), { preserveScroll: true });
};

const retryLog = (id) => {
    useForm({}).post(route('admin.notifications.retry', id), { preserveScroll: true });
};

const channelName = (channel) => {
    const map = {
        in_app: t('App'),
        email: t('Email'),
        push: t('Phone'),
        sms: t('SMS'),
        whatsapp: t('WhatsApp'),
    };

    return map[channel] ?? channel;
};

const formatWhen = (value) => {
    if (!value) {
        return '—';
    }

    const date = new Date(value);

    if (Number.isNaN(date.getTime())) {
        return value;
    }

    return new Intl.DateTimeFormat(isArabic.value ? 'ar-LY' : 'en-GB', {
        dateStyle: 'medium',
        timeStyle: 'short',
    }).format(date);
};

const statusLabel = (status) => {
    const map = {
        sent: t('Sent'),
        delivered: t('Delivered'),
        pending: t('Sending…'),
        queued: t('Sending…'),
        failed: t('Failed'),
    };

    return map[String(status || '').toLowerCase()] ?? status;
};

const statusVariant = (status) => {
    const map = {
        sent: 'success',
        delivered: 'success',
        pending: 'warning',
        queued: 'warning',
        failed: 'error',
    };

    return map[String(status || '').toLowerCase()] ?? 'neutral';
};

const logLabel = (log) => {
    if (!log) {
        return t('Unknown');
    }

    return isArabic.value
        ? (log.template_label_ar || log.template_code)
        : (log.template_label || log.template_code);
};
</script>

<template>
    <Head :title="t(layoutTitle)" />

    <AdminLayout :title="layoutTitle" :description="layoutDescription">
        <section class="space-y-4">
            <p v-if="flashSuccess" class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">
                {{ translateText(flashSuccess) }}
            </p>
            <p v-if="flashError" class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">
                {{ translateText(flashError) }}
            </p>

            <FirebaseSettingsPanel
                v-if="showFirebaseSetup"
                :firebase="firebase"
                @close="closeFirebaseSettings"
            />

            <template v-else>
                <div class="rounded-2xl border border-slate-200 bg-white shadow-sm">
                    <div class="flex flex-col gap-3 border-b border-slate-200 px-4 py-4 sm:flex-row sm:items-center sm:justify-between sm:px-5">
                        <div class="flex flex-wrap items-center gap-x-4 gap-y-1 text-sm text-slate-500">
                            <span>
                                <span class="font-semibold text-slate-800 tabular-nums">{{ sentCount }}</span>
                                {{ t('Sent') }}
                            </span>
                            <span class="hidden h-3 w-px bg-slate-200 sm:inline-block" />
                            <span>
                                <span
                                    class="font-semibold tabular-nums"
                                    :class="failedCount > 0 ? 'text-rose-600' : 'text-slate-800'"
                                >{{ failedCount }}</span>
                                {{ t('Failed') }}
                            </span>
                        </div>

                        <button
                            type="button"
                            class="inline-flex items-center gap-2 self-start rounded-xl border border-slate-200 px-3 py-2 text-xs font-semibold transition hover:bg-slate-50"
                            :class="firebase.configured
                                ? 'text-emerald-700'
                                : 'text-amber-700'"
                            @click="openFirebaseSettings"
                        >
                            <span
                                class="h-1.5 w-1.5 rounded-full"
                                :class="firebase.configured ? 'bg-emerald-500' : 'bg-amber-500'"
                            />
                            {{ t('Firebase Settings') }}
                            · {{ firebase.configured ? t('Ready') : t('Setup') }}
                        </button>
                    </div>

                    <div class="px-3 py-3 sm:px-4">
                        <nav class="flex gap-1 overflow-x-auto" :aria-label="t('Notifications workspace')">
                            <button
                                v-for="tab in tabs"
                                :key="tab.id"
                                type="button"
                                class="inline-flex shrink-0 items-center rounded-xl px-3.5 py-2 text-sm font-medium transition"
                                :class="activeTab === tab.id
                                    ? 'bg-[#2f6db8] text-white shadow-sm'
                                    : 'bg-slate-50 text-slate-600 hover:bg-slate-100'"
                                :aria-current="activeTab === tab.id ? 'page' : undefined"
                                @click="changeTab(tab.id)"
                            >
                                {{ tab.label }}
                            </button>
                        </nav>
                    </div>
                </div>

                <!-- Compose -->
                <div v-show="activeTab === 'send'" class="grid items-start gap-4 xl:grid-cols-[1.15fr_0.85fr]">
                    <form
                        class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm"
                        @submit.prevent="sendTestPush"
                    >
                        <div class="space-y-5 p-4 sm:p-5">
                            <section class="space-y-3">
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <h2 class="text-sm font-semibold text-slate-950">{{ t('Content') }}</h2>
                                    <div class="inline-flex rounded-full bg-slate-100 p-0.5">
                                        <button
                                            type="button"
                                            class="rounded-full px-2.5 py-1 text-[0.7rem] font-semibold transition"
                                            :class="previewLocale === 'ar' ? 'bg-[#2f6db8] text-white' : 'text-slate-500'"
                                            @click="setPreviewLocale('ar')"
                                        >
                                            العربية
                                        </button>
                                        <button
                                            type="button"
                                            class="rounded-full px-2.5 py-1 text-[0.7rem] font-semibold transition"
                                            :class="previewLocale === 'en' ? 'bg-[#2f6db8] text-white' : 'text-slate-500'"
                                            @click="setPreviewLocale('en')"
                                        >
                                            English
                                        </button>
                                    </div>
                                </div>

                                <div class="rounded-xl border border-slate-200 bg-slate-50/70 p-3">
                                    <div class="flex flex-wrap items-center justify-between gap-2">
                                        <span class="text-sm font-medium text-slate-700">{{ t('Templates') }}</span>
                                        <button
                                            v-if="activeTemplates.length === 0"
                                            type="button"
                                            class="text-xs font-semibold text-[#2f6db8] hover:underline"
                                            @click="syncTemplates"
                                        >
                                            {{ t('Sync') }}
                                        </button>
                                        <button
                                            v-else
                                            type="button"
                                            class="text-xs font-semibold text-[#2f6db8] hover:underline"
                                            @click="changeTab('messages')"
                                        >
                                            {{ t('Manage') }}
                                        </button>
                                    </div>

                                    <p v-if="activeTemplates.length === 0" class="mt-2 text-sm text-slate-500">
                                        {{ t('No templates yet. Press Sync.') }}
                                    </p>
                                    <select
                                        v-else
                                        :value="selectedTemplateId"
                                        class="mt-2 w-full rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-sm font-medium text-slate-900 outline-none transition focus:border-[#2f6db8]"
                                        @change="applyTemplate($event.target.value)"
                                    >
                                        <option value="">{{ t('Custom message') }}</option>
                                        <option
                                            v-for="template in activeTemplates"
                                            :key="template.id"
                                            :value="template.id"
                                        >
                                            {{ templateLabel(template) }}
                                        </option>
                                    </select>
                                    <p class="mt-2 text-xs text-slate-500">
                                        {{ t('Customer emails use Arabic by default when the account language is Arabic.') }}
                                    </p>
                                </div>

                                <label class="block">
                                    <div class="mb-1.5 flex items-center justify-between gap-3">
                                        <span class="text-sm font-medium text-slate-700">{{ t('Title') }}</span>
                                        <span class="text-xs tabular-nums text-slate-400">{{ titleCount }}/120</span>
                                    </div>
                                    <input
                                        v-model="pushForm.title"
                                        type="text"
                                        maxlength="120"
                                        :dir="previewDir"
                                        :placeholder="t('Notification title')"
                                        class="w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-base font-semibold text-slate-950 outline-none transition placeholder:font-normal placeholder:text-slate-300 focus:border-[#2f6db8]"
                                        required
                                    >
                                </label>

                                <label class="block">
                                    <div class="mb-1.5 flex items-center justify-between gap-3">
                                        <span class="text-sm font-medium text-slate-700">{{ t('Message') }}</span>
                                        <span class="text-xs tabular-nums text-slate-400">{{ bodyCount }}/500</span>
                                    </div>
                                    <textarea
                                        v-model="pushForm.body"
                                        rows="6"
                                        maxlength="500"
                                        :dir="previewDir"
                                        :placeholder="t('Your message will appear here')"
                                        class="w-full resize-none rounded-xl border border-slate-200 bg-white px-3.5 py-3 text-sm leading-6 text-slate-800 outline-none transition placeholder:text-slate-300 focus:border-[#2f6db8]"
                                        required
                                    />
                                </label>
                            </section>

                            <section class="space-y-3 border-t border-slate-100 pt-5">
                                <h2 class="text-sm font-semibold text-slate-950">{{ t('Delivery') }}</h2>

                                <label class="block">
                                    <span class="mb-1.5 block text-sm font-medium text-slate-700">{{ t('To') }}</span>
                                    <select
                                        v-model="pushForm.user_id"
                                        class="w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-sm font-medium text-slate-900 outline-none transition focus:border-[#2f6db8]"
                                        required
                                    >
                                        <option value="all">{{ t('Everyone') }} ({{ pushAudienceCount }})</option>
                                        <option v-for="target in pushTargets" :key="target.id" :value="target.id">
                                            {{ target.name || target.email }}
                                        </option>
                                    </select>
                                </label>

                                <div class="rounded-xl bg-slate-50 px-3 py-2.5 text-sm text-slate-600">
                                    {{ t('Recipient') }}: {{ recipientLabel }}
                                </div>
                            </section>
                        </div>

                        <div class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-200 bg-slate-50/70 px-4 py-3.5 sm:px-5">
                            <p class="text-sm text-slate-500">
                                <span v-if="!firebase.configured" class="text-amber-700">
                                    {{ t('Setup') }} Firebase —
                                    <button type="button" class="font-semibold underline" @click="openFirebaseSettings">
                                        {{ t('Open settings') }}
                                    </button>
                                </span>
                                <span v-else-if="pushAudienceCount === 0" class="text-amber-700">{{ t('No phones registered yet.') }}</span>
                                <span v-else>{{ t('Phone') }} · {{ pushAudienceCount }} {{ t('devices') }}</span>
                            </p>
                            <AdminButton
                                type="submit"
                                :processing="pushForm.processing"
                                :disabled="!canSend"
                            >
                                {{ String(pushForm.user_id) === 'all' ? t('Send to everyone') : t('Send') }}
                            </AdminButton>
                        </div>
                    </form>

                    <aside
                        class="relative flex min-h-[30rem] flex-col overflow-hidden rounded-2xl border border-slate-200 shadow-sm"
                        :class="previewMode === 'phone' ? 'bg-[#0b1524]' : 'bg-[#f4f6f9]'"
                    >
                        <div
                            class="relative z-10 flex flex-wrap items-center justify-between gap-3 border-b px-4 py-3.5"
                            :class="previewMode === 'phone' ? 'border-white/10' : 'border-slate-200 bg-white'"
                        >
                            <div>
                                <p class="text-sm font-semibold" :class="previewMode === 'phone' ? 'text-white' : 'text-slate-950'">
                                    {{ t('Live preview') }}
                                </p>
                                <p class="mt-0.5 text-xs" :class="previewMode === 'phone' ? 'text-white/45' : 'text-slate-500'">
                                    {{ t('What the customer will see') }}
                                </p>
                            </div>

                            <div
                                class="inline-flex rounded-full p-1"
                                :class="previewMode === 'phone' ? 'bg-white/10' : 'bg-slate-100'"
                            >
                                <button
                                    type="button"
                                    class="rounded-full px-3 py-1.5 text-xs font-semibold transition"
                                    :class="previewMode === 'phone'
                                        ? 'bg-[#2f6db8] text-white shadow-sm'
                                        : 'text-slate-500 hover:text-slate-800'"
                                    @click="previewMode = 'phone'"
                                >
                                    {{ t('Phone') }}
                                </button>
                                <button
                                    type="button"
                                    class="rounded-full px-3 py-1.5 text-xs font-semibold transition"
                                    :class="previewMode === 'email'
                                        ? 'bg-white text-slate-950 shadow-sm ring-1 ring-slate-200'
                                        : (previewMode === 'phone' ? 'text-white/55 hover:text-white' : 'text-slate-500')"
                                    @click="previewMode = 'email'"
                                >
                                    {{ t('Email') }}
                                </button>
                            </div>
                        </div>

                        <div v-show="previewMode === 'phone'" class="relative z-10 flex flex-1 items-center justify-center px-5 py-7">
                            <div class="w-full max-w-[260px]">
                                <div class="rounded-[2.2rem] bg-gradient-to-b from-[#3a4456] to-[#1a212c] p-[8px] ring-1 ring-white/10">
                                    <div class="relative overflow-hidden rounded-[1.85rem] bg-[#101826]">
                                        <div class="absolute inset-0 bg-[radial-gradient(circle_at_35%_15%,rgba(47,109,184,0.45),transparent_45%),linear-gradient(165deg,#1c2a40_0%,#0d1420_58%,#152033_100%)]" />
                                        <div class="relative px-4 pb-8 pt-3">
                                            <div class="mx-auto mb-4 h-[1.3rem] w-[6rem] rounded-full bg-black/85" />
                                            <div class="flex items-center justify-between px-0.5 text-[0.65rem] font-medium text-white/65">
                                                <span>9:41</span>
                                                <span class="h-2 w-3 rounded-[1px] border border-white/45">
                                                    <span class="m-[1px] block h-full w-2/3 rounded-[1px] bg-white/75" />
                                                </span>
                                            </div>
                                            <div class="mt-8 text-center">
                                                <p class="text-[2.8rem] font-thin leading-none tracking-tight text-white">9:41</p>
                                                <p class="mt-1.5 text-xs font-medium text-white/50">{{ t('Today') }}</p>
                                            </div>
                                            <div
                                                class="mt-7 origin-top transition"
                                                :class="hasPreviewContent ? 'translate-y-0 opacity-100' : 'translate-y-1 opacity-65'"
                                            >
                                                <div class="rounded-[1.15rem] border border-white/12 bg-white/15 p-3 backdrop-blur-xl" :dir="previewDir">
                                                    <div class="flex items-start gap-2.5">
                                                        <div class="flex h-9 w-9 shrink-0 items-center justify-center overflow-hidden rounded-[0.75rem] bg-white">
                                                            <img src="/images/app_logo.png" alt="Booke" class="h-full w-full object-cover">
                                                        </div>
                                                        <div class="min-w-0 flex-1">
                                                            <div class="flex items-center justify-between gap-2">
                                                                <p class="truncate text-[0.65rem] font-semibold text-white/65">Booke</p>
                                                                <p class="text-[0.62rem] text-white/35">{{ t('now') }}</p>
                                                            </div>
                                                            <p class="mt-1 truncate text-sm font-semibold text-white">{{ previewTitle }}</p>
                                                            <p class="mt-0.5 line-clamp-3 text-[0.78rem] leading-5 text-white/70">{{ previewBody }}</p>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div v-show="previewMode === 'email'" class="relative z-10 flex flex-1 items-stretch p-4">
                            <div class="flex w-full flex-col overflow-hidden rounded-xl border border-slate-200 bg-white">
                                <div class="flex items-center gap-1.5 border-b border-slate-100 bg-slate-50 px-4 py-3">
                                    <span class="h-2.5 w-2.5 rounded-full bg-[#ff5f57]" />
                                    <span class="h-2.5 w-2.5 rounded-full bg-[#febc2e]" />
                                    <span class="h-2.5 w-2.5 rounded-full bg-[#28c840]" />
                                    <span class="ms-3 truncate text-xs font-medium text-slate-400">{{ t('Inbox') }} · Booke</span>
                                </div>
                                <div class="border-b border-slate-100 px-4 py-3.5">
                                    <div class="flex items-start gap-3">
                                        <div class="flex h-9 w-9 shrink-0 items-center justify-center overflow-hidden rounded-full bg-[#2f6db8]/10 ring-1 ring-[#2f6db8]/15">
                                            <img src="/images/app_logo.png" alt="Booke" class="h-6 w-6 object-cover">
                                        </div>
                                        <div class="min-w-0 flex-1">
                                            <div class="flex items-center justify-between gap-2">
                                                <p class="truncate text-sm font-semibold text-slate-950">Booke</p>
                                                <p class="shrink-0 text-[0.7rem] text-slate-400">{{ t('Today') }}</p>
                                            </div>
                                            <p class="mt-0.5 truncate text-xs text-slate-500">{{ t('To') }}: {{ emailToLabel }}</p>
                                        </div>
                                    </div>
                                </div>
                                <div class="flex-1 px-4 py-4" :dir="previewDir">
                                    <p class="text-base font-semibold text-slate-950" :class="hasPreviewContent ? 'opacity-100' : 'opacity-50'">
                                        {{ previewTitle }}
                                    </p>
                                    <div class="mt-3 whitespace-pre-wrap text-sm leading-6 text-slate-600" :class="hasPreviewContent ? 'opacity-100' : 'opacity-50'">
                                        {{ previewBody }}
                                    </div>
                                </div>
                            </div>
                        </div>
                    </aside>
                </div>

                <!-- Activity -->
                <div v-show="activeTab === 'status'" class="space-y-4">
                    <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:p-5">
                        <div class="flex flex-col gap-3 lg:flex-row lg:items-end">
                            <label class="min-w-0 flex-1 space-y-1.5 text-sm font-medium text-slate-700">
                                <span>{{ t('Search') }}</span>
                                <input
                                    v-model="activitySearch"
                                    type="search"
                                    class="w-full rounded-xl border border-slate-200 px-3 py-2.5 text-sm outline-none transition focus:border-[#2f6db8]"
                                    :placeholder="t('Template, recipient, channel…')"
                                >
                            </label>
                            <button
                                type="button"
                                class="inline-flex items-center justify-center rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm font-medium text-slate-700 transition hover:bg-slate-50"
                                @click="showAdvancedFilters = !showAdvancedFilters"
                            >
                                {{ showAdvancedFilters ? t('Hide filters') : t('More filters') }}
                            </button>
                        </div>

                        <div v-show="showAdvancedFilters" class="mt-3 rounded-xl border border-slate-200 bg-slate-50/70 px-3 py-3">
                            <label class="inline-flex items-center gap-2 text-sm text-slate-700">
                                <input
                                    v-model="showFailedOnly"
                                    type="checkbox"
                                    class="rounded border-slate-300 text-[#2f6db8] focus:ring-[#2f6db8]"
                                >
                                <span>{{ t('Show failed only') }}</span>
                            </label>
                        </div>
                    </div>

                    <div
                        v-if="failedLogs.length && !showFailedOnly"
                        class="overflow-hidden rounded-2xl border border-rose-200 bg-white shadow-sm"
                    >
                        <div class="border-b border-rose-100 bg-rose-50/80 px-4 py-3">
                            <h3 class="text-sm font-semibold text-rose-900">{{ t('Failed') }}</h3>
                        </div>
                        <div class="divide-y divide-slate-100">
                            <div
                                v-for="log in failedLogs.slice(0, 5)"
                                :key="`fail-${log.id}`"
                                class="flex flex-col gap-3 px-4 py-3.5 sm:flex-row sm:items-center sm:justify-between"
                            >
                                <div class="min-w-0">
                                    <p class="truncate text-sm font-semibold text-slate-950">{{ logLabel(log) }}</p>
                                    <p class="mt-1 truncate text-sm text-slate-500">
                                        {{ log.user.name || log.user.email }} · {{ channelName(log.channel) }}
                                    </p>
                                </div>
                                <AdminButton size="sm" @click="retryLog(log.id)">{{ t('Retry') }}</AdminButton>
                            </div>
                        </div>
                    </div>

                    <div class="space-y-3 md:hidden">
                        <article
                            v-for="log in filteredActivityLogs"
                            :key="`card-${log.id}`"
                            class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm"
                        >
                            <div class="flex items-start justify-between gap-3">
                                <div class="min-w-0">
                                    <p class="truncate text-sm font-semibold text-slate-950">{{ logLabel(log) }}</p>
                                    <p class="mt-1 text-sm text-slate-500">{{ log.user.name || log.user.email }}</p>
                                </div>
                                <AdminBadge :variant="statusVariant(log.status)" :label="statusLabel(log.status)" />
                            </div>
                            <p class="mt-2 text-xs text-slate-500">
                                {{ channelName(log.channel) }} · {{ formatWhen(log.created_at) }}
                            </p>
                            <div v-if="String(log.status).toLowerCase() === 'failed'" class="mt-3">
                                <AdminButton size="sm" @click="retryLog(log.id)">{{ t('Retry') }}</AdminButton>
                            </div>
                        </article>
                        <p v-if="filteredActivityLogs.length === 0" class="rounded-2xl border border-slate-200 bg-white px-4 py-8 text-center text-sm text-slate-500">
                            {{ recentLogs.length === 0 ? t('Nothing sent yet.') : t('No results.') }}
                        </p>
                    </div>

                    <div class="hidden overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm md:block">
                        <div class="overflow-x-auto">
                            <table class="min-w-full divide-y divide-slate-200">
                                <thead class="bg-slate-50">
                                    <tr class="text-start text-xs font-semibold text-slate-500">
                                        <th class="px-4 py-3">{{ t('Notification') }}</th>
                                        <th class="px-4 py-3">{{ t('Recipient') }}</th>
                                        <th class="px-4 py-3">{{ t('Channel') }}</th>
                                        <th class="px-4 py-3">{{ t('Status') }}</th>
                                        <th class="px-4 py-3">{{ t('Sent') }}</th>
                                        <th class="px-4 py-3"></th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100 text-sm text-slate-700">
                                    <tr
                                        v-for="log in filteredActivityLogs"
                                        :key="log.id"
                                        class="align-top transition hover:bg-slate-50/80"
                                    >
                                        <td class="px-4 py-3.5 font-medium text-slate-900">{{ logLabel(log) }}</td>
                                        <td class="px-4 py-3.5">{{ log.user.name || log.user.email }}</td>
                                        <td class="px-4 py-3.5">{{ channelName(log.channel) }}</td>
                                        <td class="px-4 py-3.5">
                                            <AdminBadge :variant="statusVariant(log.status)" :label="statusLabel(log.status)" />
                                        </td>
                                        <td class="px-4 py-3.5 text-slate-500">{{ formatWhen(log.created_at) }}</td>
                                        <td class="px-4 py-3.5 text-end">
                                            <AdminButton
                                                v-if="String(log.status).toLowerCase() === 'failed'"
                                                size="sm"
                                                @click="retryLog(log.id)"
                                            >
                                                {{ t('Retry') }}
                                            </AdminButton>
                                        </td>
                                    </tr>
                                    <tr v-if="filteredActivityLogs.length === 0">
                                        <td colspan="6" class="px-4 py-10 text-center text-sm text-slate-500">
                                            {{ recentLogs.length === 0 ? t('Nothing sent yet.') : t('No results.') }}
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <!-- Templates -->
                <div v-show="activeTab === 'messages'">
                    <TemplateManager
                        :templates="templates"
                        :template-categories="templateCategories"
                        :available-channels="availableChannels"
                    />
                </div>
            </template>
        </section>
    </AdminLayout>
</template>
