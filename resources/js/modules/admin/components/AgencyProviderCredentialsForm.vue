<script setup>
import { computed, onMounted, ref, watch } from 'vue';
import { usePage } from '@inertiajs/vue3';
import { useAdminLocale } from '../composables/useAdminLocale';

const props = defineProps({
    statusUrl: { type: String, required: true },
    testUrl: { type: String, default: '' },
    modelValue: { type: Boolean, default: false },
});

const emit = defineEmits(['update:modelValue']);

const { t } = useAdminLocale();
const page = usePage();

const testing = ref(false);
const error = ref('');
const testResult = ref('');
const testOk = ref(null);
const configured = ref(Boolean(props.modelValue));

const canManageSettings = computed(() => {
    const permissions = page.props.auth?.user?.permissions ?? [];
    return Array.isArray(permissions) && permissions.includes('settings.manage');
});

const settingsUrl = computed(() => `${route('admin.settings.index')}?tab=credentials`);

const csrfToken = () => document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';

const apiFetch = async (url, options = {}) => {
    const response = await fetch(url, {
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': csrfToken(),
            'X-Requested-With': 'XMLHttpRequest',
            ...(options.headers || {}),
        },
        ...options,
    });
    const body = await response.json().catch(() => ({}));
    return { response, body };
};

const applyStatus = (data = {}) => {
    configured.value = Boolean(data.configured);
    emit('update:modelValue', configured.value);
};

const loadStatus = async () => {
    try {
        const { body } = await apiFetch(props.statusUrl);
        applyStatus(body?.data || {});
    } catch {
        configured.value = false;
        emit('update:modelValue', false);
    }
};

const testConnection = async () => {
    if (!props.testUrl) {
        return;
    }

    testing.value = true;
    error.value = '';
    testResult.value = '';
    testOk.value = null;

    try {
        const { response, body } = await apiFetch(props.testUrl, {
            method: 'POST',
            body: JSON.stringify({}),
        });

        const detail = [
            body?.data?.code ? `code=${body.data.code}` : null,
            body?.data?.date ? `date=${body.data.date}` : null,
            body?.data?.ssl_verify === true ? 'ssl_verify=on' : (body?.data?.ssl_verify === false ? 'ssl_verify=off' : null),
            body?.data?.timeout ? `timeout=${body.data.timeout}s` : null,
            typeof body?.data?.offers_count === 'number' ? `offers=${body.data.offers_count}` : null,
        ].filter(Boolean).join(' · ');

        testOk.value = Boolean(response.ok && body.success !== false);
        testResult.value = [body.message || (testOk.value ? t('Agency connection OK') : t('Agency connection failed')), detail]
            .filter(Boolean)
            .join('\n');
    } catch {
        testOk.value = false;
        testResult.value = t('Agency connection failed');
    } finally {
        testing.value = false;
    }
};

watch(() => props.modelValue, (value) => {
    configured.value = Boolean(value);
});

onMounted(loadStatus);

defineExpose({ loadStatus, configured });
</script>

<template>
    <div class="space-y-3 rounded-xl border border-slate-200 bg-slate-50 px-4 py-4">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <p class="text-sm font-semibold text-slate-900">{{ t('Flight Agency API') }}</p>
                <p class="mt-1 text-xs text-slate-600">
                    {{ t('The agency link and token are managed in Settings.') }}
                </p>
            </div>
            <span
                class="rounded-md px-2.5 py-1 text-xs font-medium"
                :class="configured
                    ? 'bg-emerald-50 text-emerald-800 ring-1 ring-emerald-200/80'
                    : 'bg-amber-50 text-amber-900 ring-1 ring-amber-200/80'"
            >
                {{ configured ? t('Connected') : t('Not connected') }}
            </span>
        </div>

        <p v-if="!configured" class="text-sm text-slate-600">
            {{ canManageSettings
                ? t('Save the agency link and token in Settings, under Connection keys.')
                : t('Ask an administrator to save the agency link and token in Settings.') }}
        </p>

        <div class="flex flex-wrap items-center gap-3">
            <a
                v-if="canManageSettings"
                :href="settingsUrl"
                class="rounded-xl bg-[#2f6db8] px-4 py-2 text-sm font-medium text-white"
            >
                {{ t('Open connection keys') }}
            </a>
            <button
                v-if="testUrl"
                type="button"
                class="rounded-xl border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-800 disabled:opacity-60"
                :disabled="testing || !configured"
                @click="testConnection"
            >
                {{ testing ? t('Testing…') : t('Test agency connection') }}
            </button>
            <p v-if="error" class="text-sm text-rose-600">{{ error }}</p>
        </div>

        <pre
            v-if="testResult"
            class="whitespace-pre-wrap break-all rounded-xl border px-3 py-2 font-mono text-[12px] leading-5"
            :class="testOk
                ? 'border-emerald-200 bg-emerald-50 text-emerald-900'
                : 'border-rose-200 bg-rose-50 text-rose-900'"
        >{{ testResult }}</pre>
    </div>
</template>
