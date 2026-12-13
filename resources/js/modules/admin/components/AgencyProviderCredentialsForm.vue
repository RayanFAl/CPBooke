<script setup>
import { onMounted, reactive, ref, watch } from 'vue';
import { useAdminLocale } from '../composables/useAdminLocale';

const props = defineProps({
    statusUrl: { type: String, required: true },
    saveUrl: { type: String, required: true },
    testUrl: { type: String, default: '' },
    modelValue: { type: Boolean, default: false },
});

const emit = defineEmits(['update:modelValue', 'saved']);

const { t } = useAdminLocale();

const busy = ref(false);
const testing = ref(false);
const error = ref('');
const message = ref('');
const testResult = ref('');
const testOk = ref(null);
const configured = ref(Boolean(props.modelValue));

const form = reactive({
    base_url: 'https://atom.ly/agency/median/api/v1',
    token: '',
    token_set: false,
    // Default off until agency TLS is confirmed healthy on the host.
    ssl_verify: false,
    timeout: 60,
});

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
    form.base_url = data.base_url || form.base_url || 'https://atom.ly/agency/median/api/v1';
    form.token_set = Boolean(data.token_set);
    form.ssl_verify = Boolean(data.ssl_verify);
    form.timeout = Number(data.timeout) > 0 ? Number(data.timeout) : 60;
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

const save = async () => {
    busy.value = true;
    error.value = '';
    message.value = '';

    try {
        const { response, body } = await apiFetch(props.saveUrl, {
            method: 'POST',
            body: JSON.stringify({
                hotel_provider_base_url: form.base_url,
                hotel_provider_token: form.token || null,
                provider_api_ssl_verify: Boolean(form.ssl_verify),
                provider_api_timeout: Math.max(5, Math.min(180, Number(form.timeout) || 60)),
            }),
        });

        if (!response.ok || body.success === false) {
            error.value = body.message || t('Could not save Agency credentials.');
            return;
        }

        form.token = '';
        applyStatus(body?.data || {});
        message.value = t('Agency credentials saved. You can search cities now.');
        emit('saved', body?.data || {});
    } catch {
        error.value = t('Could not save Agency credentials.');
    } finally {
        busy.value = false;
    }
};

const testConnection = async () => {
    if (!props.testUrl) {
        return;
    }

    testing.value = true;
    error.value = '';
    message.value = '';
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
                    {{ t('Same as PROVIDER_API_BASE_URL + PROVIDER_API_TOKEN for flights (and hotels). Saved in Settings — no .env.') }}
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

        <div class="grid gap-3">
            <label class="block text-sm">
                <span class="mb-1.5 block font-medium text-slate-700">
                    {{ t('Agency base URL') }}
                    <span class="ms-1 font-mono text-xs font-normal text-slate-400">PROVIDER_API_BASE_URL</span>
                </span>
                <input
                    v-model="form.base_url"
                    type="url"
                    class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2.5 text-sm"
                    placeholder="https://atom.ly/agency/median/api/v1"
                >
            </label>
            <label class="block text-sm">
                <span class="mb-1.5 block font-medium text-slate-700">
                    {{ t('Agency token') }}
                    <span class="ms-1 font-mono text-xs font-normal text-slate-400">PROVIDER_API_TOKEN</span>
                </span>
                <input
                    v-model="form.token"
                    type="password"
                    autocomplete="new-password"
                    class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2.5 text-sm"
                    :placeholder="form.token_set ? '•••••••• (saved — enter new to replace)' : t('Paste token')"
                >
            </label>
            <label class="block text-sm">
                <span class="mb-1.5 block font-medium text-slate-700">
                    {{ t('Agency timeout (seconds)') }}
                    <span class="ms-1 font-mono text-xs font-normal text-slate-400">PROVIDER_API_DEFAULT_TIMEOUT</span>
                </span>
                <input
                    v-model.number="form.timeout"
                    type="number"
                    min="5"
                    max="180"
                    step="1"
                    class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2.5 text-sm"
                >
                <span class="mt-1 block text-xs text-slate-500">
                    {{ t('How long Booke waits for Agency before failing (5–180). Does not fix a blocked server network.') }}
                </span>
            </label>
            <label class="flex items-start gap-2.5 rounded-xl border border-amber-200 bg-amber-50/70 px-3.5 py-3 text-sm text-amber-950">
                <input
                    v-model="form.ssl_verify"
                    type="checkbox"
                    class="mt-0.5 h-4 w-4 rounded border-slate-300 text-[#2f6db8] focus:ring-[#2f6db8]/30"
                >
                <span>
                    <span class="block font-medium">{{ t('Verify agency SSL certificate') }}</span>
                        <span class="mt-1 block text-xs leading-snug text-amber-900/80">
                            {{ t('Keep unchecked if Fill missing returns no fares / timeouts. Re-enable after TLS is confirmed.') }}
                        </span>
                </span>
            </label>
        </div>

        <div class="flex flex-wrap items-center gap-3">
            <button
                type="button"
                class="rounded-xl bg-slate-900 px-4 py-2 text-sm font-medium text-white disabled:opacity-60"
                :disabled="busy || !form.base_url"
                @click="save"
            >
                {{ busy ? t('Saving…') : t('Save Agency credentials') }}
            </button>
            <button
                v-if="testUrl"
                type="button"
                class="rounded-xl border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-800 disabled:opacity-60"
                :disabled="testing || !configured"
                @click="testConnection"
            >
                {{ testing ? t('Testing…') : t('Test agency connection') }}
            </button>
            <p v-if="message" class="text-sm text-emerald-700">{{ message }}</p>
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
