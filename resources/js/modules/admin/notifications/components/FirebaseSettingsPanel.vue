<script setup>
import { computed, ref } from 'vue';
import { useForm, usePage } from '@inertiajs/vue3';
import AdminBadge from '../../components/AdminBadge.vue';
import AdminButton from '../../components/AdminButton.vue';
import { useAdminConfirm } from '../../composables/useAdminConfirm';
import { useAdminLocale } from '../../composables/useAdminLocale';

const props = defineProps({
    firebase: {
        type: Object,
        required: true,
    },
});

const emit = defineEmits(['close']);

const { t } = useAdminLocale();
const { confirm } = useAdminConfirm();
const page = usePage();

const firebaseInput = ref(null);
const firebaseForm = useForm({ credentials: null });
const firebaseTestForm = useForm({});
const firebaseDisconnectForm = useForm({});
const firebaseRestoreForm = useForm({});

const permissions = computed(() => page.props.auth?.user?.permissions ?? []);
const canManageFirebase = computed(() => permissions.value.includes('notifications.manage-templates'));

const projectLabel = computed(() => props.firebase.project_id || t('No project connected'));
const accountLabel = computed(() => props.firebase.client_email || t('Not available'));

const onFirebaseSelected = (event) => {
    firebaseForm.credentials = event.target.files?.[0] ?? null;
};

const uploadFirebase = () => {
    if (!firebaseForm.credentials) {
        return;
    }

    firebaseForm.post(route('admin.notifications.firebase-credentials'), {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            firebaseForm.reset('credentials');

            if (firebaseInput.value) {
                firebaseInput.value.value = '';
            }
        },
    });
};

const testFirebase = () => {
    firebaseTestForm.post(route('admin.notifications.firebase-test'), { preserveScroll: true });
};

const disconnectFirebase = async () => {
    if (!await confirm({
        title: t('Confirm action'),
        message: t('Hide the current Firebase file temporarily? You can upload again or restore later.'),
        confirmLabel: t('Disconnect'),
    })) {
        return;
    }

    firebaseDisconnectForm.post(route('admin.notifications.firebase-disconnect'), { preserveScroll: true });
};

const restoreFirebase = () => {
    firebaseRestoreForm.post(route('admin.notifications.firebase-restore'), { preserveScroll: true });
};
</script>

<template>
    <section class="space-y-4">
        <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:p-5">
            <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                <div class="min-w-0">
                    <h2 class="text-base font-semibold text-slate-950">{{ t('Firebase Settings') }}</h2>
                    <p class="mt-1 text-sm text-slate-600">
                        {{ t('Configure FCM credentials used for push delivery.') }}
                    </p>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <AdminBadge
                        :variant="firebase.configured ? 'success' : 'warning'"
                        :label="firebase.configured ? t('Ready') : t('Setup')"
                    />
                    <AdminButton variant="secondary" size="sm" @click="emit('close')">
                        {{ t('Back to Notifications') }}
                    </AdminButton>
                </div>
            </div>

            <dl class="mt-5 grid gap-3 sm:grid-cols-2">
                <div class="rounded-xl border border-slate-200 bg-slate-50/70 px-4 py-3">
                    <dt class="text-xs font-semibold uppercase tracking-[0.14em] text-slate-400">{{ t('Project') }}</dt>
                    <dd class="mt-1 truncate text-sm font-medium text-slate-900">{{ projectLabel }}</dd>
                </div>
                <div class="rounded-xl border border-slate-200 bg-slate-50/70 px-4 py-3">
                    <dt class="text-xs font-semibold uppercase tracking-[0.14em] text-slate-400">{{ t('Service account') }}</dt>
                    <dd class="mt-1 truncate text-sm font-medium text-slate-900">{{ accountLabel }}</dd>
                </div>
            </dl>

            <div class="mt-4 flex flex-wrap gap-2">
                <AdminButton
                    variant="secondary"
                    size="sm"
                    :processing="firebaseTestForm.processing"
                    :disabled="!firebase.configured"
                    @click="testFirebase"
                >
                    {{ t('Test') }}
                </AdminButton>
                <AdminButton
                    v-if="canManageFirebase && firebase.configured"
                    variant="ghost"
                    size="sm"
                    :processing="firebaseDisconnectForm.processing"
                    @click="disconnectFirebase"
                >
                    {{ t('Disconnect') }}
                </AdminButton>
                <AdminButton
                    v-if="canManageFirebase && !firebase.configured && firebase.has_backup"
                    variant="secondary"
                    size="sm"
                    :processing="firebaseRestoreForm.processing"
                    @click="restoreFirebase"
                >
                    {{ t('Restore') }}
                </AdminButton>
            </div>
        </div>

        <div
            v-if="canManageFirebase"
            class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:p-5"
        >
            <h3 class="text-sm font-semibold text-slate-950">{{ t('Upload credentials') }}</h3>
            <p class="mt-1 text-sm text-slate-600">
                {{ t('Upload the Firebase service account JSON file. Credentials are stored securely on the server.') }}
            </p>

            <form class="mt-4 flex flex-col gap-3 sm:flex-row sm:items-end" @submit.prevent="uploadFirebase">
                <label class="block min-w-0 flex-1">
                    <span class="text-sm font-medium text-slate-700">{{ t('JSON file') }}</span>
                    <input
                        ref="firebaseInput"
                        type="file"
                        accept=".json,application/json"
                        class="mt-1.5 block w-full rounded-xl border border-dashed border-slate-300 bg-slate-50 px-4 py-4 text-sm text-slate-600 file:me-3 file:rounded-lg file:border-0 file:bg-[#2f6db8]/10 file:px-3 file:py-2 file:text-sm file:font-semibold file:text-[#255991]"
                        @change="onFirebaseSelected"
                    >
                    <p v-if="firebaseForm.errors.credentials" class="mt-1.5 text-sm text-rose-600">
                        {{ firebaseForm.errors.credentials }}
                    </p>
                </label>

                <AdminButton type="submit" :processing="firebaseForm.processing" :disabled="!firebaseForm.credentials">
                    {{ t('Upload') }}
                </AdminButton>
            </form>
        </div>

        <p v-else class="rounded-2xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">
            {{ t('You can view Firebase status, but uploading credentials requires template management permission.') }}
        </p>
    </section>
</template>
