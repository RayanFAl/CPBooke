<script setup>
import { ref } from 'vue';
import Checkbox from '@/Components/Checkbox.vue';
import GuestLayout from '@/Layouts/GuestLayout.vue';
import AdminInput from '../../modules/admin/components/AdminInput.vue';
import { useAdminLocale } from '../../modules/admin/composables/useAdminLocale';
import { Head, Link, useForm } from '@inertiajs/vue3';

defineProps({
    canResetPassword: {
        type: Boolean,
    },
    status: {
        type: String,
    },
});

const form = useForm({
    email: '',
    password: '',
    remember: false,
});

const { t } = useAdminLocale();
const showPassword = ref(false);

const submit = () => {
    form.post(route('login'), {
        onFinish: () => form.reset('password'),
    });
};
</script>

<template>
    <GuestLayout>
        <Head :title="t('Admin Login')" />

        <div class="mb-6">
            <p class="text-sm font-semibold text-[#2f6db8]">
                {{ t('Staff access') }}
            </p>
            <h1 class="mt-2 text-2xl font-semibold tracking-tight text-slate-950">
                {{ t('Admin Login') }}
            </h1>
            <p class="mt-1.5 text-sm leading-6 text-slate-500">
                {{ t('Sign in with an administrator account to access the Booke control panel.') }}
            </p>
        </div>

        <div
            v-if="status"
            class="mb-5 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800"
        >
            {{ status }}
        </div>

        <form class="space-y-4" @submit.prevent="submit">
            <AdminInput
                id="email"
                v-model="form.email"
                type="email"
                :label="t('Email')"
                required
                autofocus
                autocomplete="username"
                :error="form.errors.email ? t(form.errors.email) : ''"
            />

            <div class="space-y-2">
                <div class="flex items-center justify-between gap-3">
                    <label for="password" class="text-sm font-medium text-slate-700">
                        {{ t('Password') }}
                    </label>
                    <Link
                        v-if="canResetPassword"
                        :href="route('password.request')"
                        class="text-sm font-medium text-[#2f6db8] transition hover:text-[#255991]"
                    >
                        {{ t('Forgot your password?') }}
                    </Link>
                </div>
                <AdminInput
                    id="password"
                    v-model="form.password"
                    :type="showPassword ? 'text' : 'password'"
                    required
                    autocomplete="current-password"
                    :error="form.errors.password"
                >
                    <template #suffix>
                        <button
                            type="button"
                            class="inline-flex h-8 w-8 items-center justify-center rounded-lg text-slate-400 transition hover:bg-slate-100 hover:text-slate-700 focus:outline-none focus:ring-2 focus:ring-[#2f6db8]/25"
                            :aria-label="showPassword ? t('Hide password') : t('Show password')"
                            :aria-pressed="showPassword"
                            :title="showPassword ? t('Hide password') : t('Show password')"
                            @click="showPassword = !showPassword"
                        >
                            <svg
                                v-if="showPassword"
                                class="h-[1.15rem] w-[1.15rem]"
                                viewBox="0 0 24 24"
                                fill="none"
                                stroke="currentColor"
                                stroke-width="1.8"
                                aria-hidden="true"
                            >
                                <path stroke-linecap="round" stroke-linejoin="round" d="M3 3l18 18" />
                                <path stroke-linecap="round" stroke-linejoin="round" d="M10.6 10.6a2 2 0 002.8 2.8" />
                                <path stroke-linecap="round" stroke-linejoin="round" d="M9.9 5.1A9.8 9.8 0 0112 5c5 0 8.5 4.2 9.5 6-.4.8-1.2 2-2.4 3.1M6.1 6.1C4.2 7.4 3 9.2 2.5 10c1 1.8 4.5 6 9.5 6 1.3 0 2.5-.3 3.6-.8" />
                            </svg>
                            <svg
                                v-else
                                class="h-[1.15rem] w-[1.15rem]"
                                viewBox="0 0 24 24"
                                fill="none"
                                stroke="currentColor"
                                stroke-width="1.8"
                                aria-hidden="true"
                            >
                                <path stroke-linecap="round" stroke-linejoin="round" d="M2.5 12S6 6 12 6s9.5 6 9.5 6-3.5 6-9.5 6-9.5-6-9.5-6z" />
                                <circle cx="12" cy="12" r="2.5" />
                            </svg>
                        </button>
                    </template>
                </AdminInput>
            </div>

            <label class="flex items-center gap-2.5 pt-1 text-sm text-slate-600">
                <Checkbox name="remember" v-model:checked="form.remember" />
                <span>{{ t('Remember me') }}</span>
            </label>

            <button
                type="submit"
                class="inline-flex w-full items-center justify-center gap-2 rounded-xl bg-[#2f6db8] px-4 py-3 text-sm font-semibold text-white transition hover:bg-[#255991] focus:outline-none focus:ring-2 focus:ring-[#2f6db8]/35 focus:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-60"
                :disabled="form.processing"
                :aria-busy="form.processing || undefined"
            >
                <svg
                    v-if="form.processing"
                    class="h-4 w-4 animate-spin"
                    viewBox="0 0 24 24"
                    fill="none"
                    aria-hidden="true"
                >
                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" />
                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z" />
                </svg>
                {{ t('Log in') }}
            </button>
        </form>
    </GuestLayout>
</template>
