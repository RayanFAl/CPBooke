<script setup>
import AdminLayout from '../../layouts/AdminLayout.vue';
import AdminEmptyState from '../../components/AdminEmptyState.vue';
import RoleBadge from '../components/RoleBadge.vue';
import UserStatusBadge from '../components/UserStatusBadge.vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { computed, reactive, ref, watch } from 'vue';
import { useAdminLocale } from '../../composables/useAdminLocale';

const props = defineProps({
    users: {
        type: Object,
        required: true,
    },
    filters: {
        type: Object,
        required: true,
    },
    roles: {
        type: Array,
        required: true,
    },
    audience: {
        type: String,
        default: 'customer',
    },
});

const page = usePage();
const { locale, t, paginationLabel, isArabic } = useAdminLocale();
const isTeamDirectory = computed(() => props.audience === 'team');
const indexRouteName = computed(() => (isTeamDirectory.value ? 'admin.team.index' : 'admin.customers.index'));
const showRouteName = computed(() => (isTeamDirectory.value ? 'admin.team.show' : 'admin.customers.show'));
const pageTitle = computed(() => (isTeamDirectory.value ? t('Team') : t('Customers')));
const emptyColspan = computed(() => (isTeamDirectory.value ? 4 : 5));

const filterForm = reactive({
    search: props.filters.email ?? props.filters.phone ?? props.filters.name ?? '',
    status: props.filters.status ?? '',
    role: props.filters.role ?? '',
    created_from: '',
    created_to: '',
});

const localUsers = ref([]);

const cloneUser = (user) => ({ ...user });

watch(
    () => props.users.data,
    (rows) => {
        localUsers.value = rows.map(cloneUser);
    },
    { immediate: true },
);

const permissions = computed(() => page.props.auth.user?.permissions ?? []);
const canCreateUsers = computed(() => isTeamDirectory.value && permissions.value.includes('users.create'));

const roleLabelMap = computed(() =>
    Object.fromEntries(props.roles.map((role) => [role.name, role.label])),
);

const totalCount = computed(() => props.users.total ?? localUsers.value.length);

const matchesDateRange = (user) => {
    if (!filterForm.created_from && !filterForm.created_to) {
        return true;
    }

    if (!user.created_at) {
        return false;
    }

    const createdDate = user.created_at.slice(0, 10);

    if (filterForm.created_from && createdDate < filterForm.created_from) {
        return false;
    }

    if (filterForm.created_to && createdDate > filterForm.created_to) {
        return false;
    }

    return true;
};

const displayedUsers = computed(() => localUsers.value.filter((user) => matchesDateRange(user)));

const hasActiveFilters = computed(() => Object.values(filterForm).some((value) => value !== ''));

const activeFilterChips = computed(() => {
    const chips = [];

    if (filterForm.search) {
        chips.push(`${t('Search')}: ${filterForm.search}`);
    }

    if (filterForm.status) {
        chips.push(`${t('Status')}: ${t(filterForm.status === 'active' ? 'Active' : 'Inactive')}`);
    }

    if (isTeamDirectory.value && filterForm.role) {
        chips.push(`${t('Role')}: ${t(filterForm.role === 'unassigned' ? 'No role' : (roleLabelMap.value[filterForm.role] ?? filterForm.role))}`);
    }

    if (filterForm.created_from || filterForm.created_to) {
        chips.push(`${t('Created')}: ${filterForm.created_from || t('Any')} ${isArabic.value ? '←' : '→'} ${filterForm.created_to || t('Any')}`);
    }

    return chips;
});

const smartSearchPayload = () => {
    const payload = {};
    const search = filterForm.search.trim();

    if (!search) {
        return payload;
    }

    if (search.includes('@')) {
        payload.email = search;
        return payload;
    }

    if (/^[+()\d\s-]{4,}$/.test(search)) {
        payload.phone = search;
        return payload;
    }

    payload.name = search;
    return payload;
};

const applyFilters = () => {
    router.get(
        route(indexRouteName.value),
        {
            ...smartSearchPayload(),
            ...(filterForm.status ? { status: filterForm.status } : {}),
            ...(isTeamDirectory.value && filterForm.role ? { role: filterForm.role } : {}),
        },
        {
            preserveScroll: true,
            preserveState: true,
            replace: true,
        },
    );
};

const resetFilters = () => {
    filterForm.search = '';
    filterForm.status = '';
    filterForm.role = '';
    filterForm.created_from = '';
    filterForm.created_to = '';

    router.get(route(indexRouteName.value), {}, {
        preserveScroll: true,
        preserveState: true,
        replace: true,
    });
};

const formatDateTime = (value) => {
    if (!value) {
        return t('Never');
    }

    return new Intl.DateTimeFormat(locale.value, {
        dateStyle: 'medium',
        timeStyle: 'short',
    }).format(new Date(value));
};

const relativeTime = (value) => {
    if (!value) {
        return t('Never');
    }

    const diff = new Date(value).getTime() - Date.now();
    const absSeconds = Math.abs(Math.round(diff / 1000));
    const formatter = new Intl.RelativeTimeFormat(locale.value, { numeric: 'auto' });

    if (absSeconds < 60) {
        return formatter.format(Math.round(diff / 1000), 'second');
    }

    const absMinutes = Math.abs(Math.round(diff / 60000));

    if (absMinutes < 60) {
        return formatter.format(Math.round(diff / 60000), 'minute');
    }

    const absHours = Math.abs(Math.round(diff / 3600000));

    if (absHours < 24) {
        return formatter.format(Math.round(diff / 3600000), 'hour');
    }

    return formatter.format(Math.round(diff / 86400000), 'day');
};

const userInitials = (user) => String(user.full_name || user.email || '?')
    .trim()
    .split(/\s+/)
    .filter(Boolean)
    .slice(0, 2)
    .map((part) => part[0])
    .join('')
    .toUpperCase();

const openUserPage = (user) => {
    router.visit(route(showRouteName.value, user.id), {
        preserveScroll: true,
    });
};

const users = computed(() => props.users);
</script>

<template>
    <Head :title="pageTitle" />

    <AdminLayout
        :title="isTeamDirectory ? 'Team' : 'Customers'"
        :description="isTeamDirectory
            ? 'Browse staff accounts and manage roles.'
            : 'Open a customer to see the profile.'"
    >
        <section class="space-y-4">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <p class="text-sm text-slate-600">
                    <span class="font-semibold text-slate-950">{{ totalCount }}</span>
                    {{ t(isTeamDirectory ? (totalCount === 1 ? 'total team member' : 'total team members') : (totalCount === 1 ? 'total customer' : 'total customers')) }}
                </p>

                <Link
                    v-if="canCreateUsers"
                    :href="route('admin.team.create')"
                    class="inline-flex items-center justify-center rounded-xl bg-[#2f6db8] px-4 py-2.5 text-sm font-medium text-white transition hover:bg-[#255991]"
                >
                    {{ t('Add team member') }}
                </Link>
            </div>

            <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
                <form class="space-y-3" @submit.prevent="applyFilters">
                    <div class="grid gap-3 lg:grid-cols-[minmax(0,1.4fr)_repeat(2,minmax(0,0.7fr))] xl:grid-cols-[minmax(0,1.5fr)_repeat(3,minmax(0,0.7fr))_auto]">
                        <label class="block">
                            <span class="mb-1.5 block text-xs font-medium text-slate-500">{{ t('Search') }}</span>
                            <input
                                v-model="filterForm.search"
                                type="search"
                                class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm text-slate-900 outline-none transition placeholder:text-slate-400 focus:border-[#2f6db8] focus:ring-2 focus:ring-[#2f6db8]/15"
                                :placeholder="t('Name, email, or phone')"
                            >
                        </label>

                        <label class="block">
                            <span class="mb-1.5 block text-xs font-medium text-slate-500">{{ t('Status') }}</span>
                            <select
                                v-model="filterForm.status"
                                class="w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 pe-10 text-sm text-slate-900 outline-none transition focus:border-[#2f6db8] focus:ring-2 focus:ring-[#2f6db8]/15"
                            >
                                <option value="">{{ t('All') }}</option>
                                <option value="active">{{ t('Active') }}</option>
                                <option value="inactive">{{ t('Inactive') }}</option>
                            </select>
                        </label>

                        <label v-if="isTeamDirectory" class="block">
                            <span class="mb-1.5 block text-xs font-medium text-slate-500">{{ t('Role') }}</span>
                            <select
                                v-model="filterForm.role"
                                class="w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 pe-10 text-sm text-slate-900 outline-none transition focus:border-[#2f6db8] focus:ring-2 focus:ring-[#2f6db8]/15"
                            >
                                <option value="">{{ t('All') }}</option>
                                <option v-for="role in roles" :key="role.name" :value="role.name">
                                    {{ t(role.label) }}
                                </option>
                                <option value="unassigned">{{ t('No role') }}</option>
                            </select>
                        </label>

                        <label class="block">
                            <span class="mb-1.5 block text-xs font-medium text-slate-500">{{ t('From') }}</span>
                            <input
                                v-model="filterForm.created_from"
                                type="date"
                                class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm text-slate-900 outline-none transition focus:border-[#2f6db8] focus:ring-2 focus:ring-[#2f6db8]/15"
                            >
                        </label>

                        <label class="block">
                            <span class="mb-1.5 block text-xs font-medium text-slate-500">{{ t('To') }}</span>
                            <input
                                v-model="filterForm.created_to"
                                type="date"
                                class="w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm text-slate-900 outline-none transition focus:border-[#2f6db8] focus:ring-2 focus:ring-[#2f6db8]/15"
                            >
                        </label>

                        <div class="flex items-end gap-2">
                            <button
                                type="submit"
                                class="inline-flex h-[42px] flex-1 items-center justify-center rounded-xl bg-[#2f6db8] px-4 text-sm font-medium text-white transition hover:bg-[#255991]"
                            >
                                {{ t('Apply') }}
                            </button>
                            <button
                                type="button"
                                class="inline-flex h-[42px] items-center justify-center rounded-xl border border-slate-200 px-4 text-sm font-medium text-slate-700 transition hover:bg-slate-50 disabled:opacity-50"
                                :disabled="!hasActiveFilters"
                                @click="resetFilters"
                            >
                                {{ t('Reset') }}
                            </button>
                        </div>
                    </div>

                    <div v-if="activeFilterChips.length" class="flex flex-wrap gap-2">
                        <span
                            v-for="chip in activeFilterChips"
                            :key="chip"
                            class="rounded-lg bg-slate-100 px-2.5 py-1 text-xs font-medium text-slate-700"
                        >
                            {{ chip }}
                        </span>
                    </div>
                </form>
            </div>

            <div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
                <div class="hidden overflow-x-auto md:block">
                    <table class="admin-data-table min-w-full divide-y divide-slate-200 text-sm">
                        <thead class="bg-slate-50 text-xs font-semibold  text-slate-500">
                            <tr>
                                <th class="px-4 py-3">{{ isTeamDirectory ? t('Member') : t('Customer') }}</th>
                                <th v-if="!isTeamDirectory" class="px-4 py-3">{{ t('Phone') }}</th>
                                <th v-if="!isTeamDirectory" class="px-4 py-3">{{ t('Email') }}</th>
                                <th v-if="isTeamDirectory" class="px-4 py-3">{{ t('Role') }}</th>
                                <th class="px-4 py-3">{{ t('Status') }}</th>
                                <th class="px-4 py-3">{{ t('Last login') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 text-slate-700">
                            <tr
                                v-for="user in displayedUsers"
                                :key="user.id"
                                class="cursor-pointer transition hover:bg-[#2f6db8]/5"
                                role="link"
                                :aria-label="`${t('Open profile for')} ${user.full_name || user.email}`"
                                tabindex="0"
                                @click="openUserPage(user)"
                                @keydown.enter.prevent="openUserPage(user)"
                                @keydown.space.prevent="openUserPage(user)"
                            >
                                <td class="px-4 py-3.5">
                                    <div class="flex min-w-0 items-center gap-3">
                                        <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-[#2f6db8] text-xs font-semibold text-white">
                                            {{ userInitials(user) }}
                                        </div>
                                        <div class="min-w-0">
                                            <p class="truncate font-medium text-slate-950">{{ user.full_name }}</p>
                                            <p v-if="isTeamDirectory" class="mt-0.5 truncate text-xs text-slate-500" dir="ltr">{{ user.email }}</p>
                                        </div>
                                    </div>
                                </td>
                                <td v-if="!isTeamDirectory" class="px-4 py-3.5 text-slate-700">
                                    <span dir="ltr">{{ user.phone || '—' }}</span>
                                </td>
                                <td v-if="!isTeamDirectory" class="px-4 py-3.5">
                                    <span class="block max-w-[16rem] truncate text-slate-700" dir="ltr" :title="user.email">{{ user.email }}</span>
                                </td>
                                <td v-if="isTeamDirectory" class="px-4 py-3.5">
                                    <RoleBadge :role="user.role" />
                                </td>
                                <td class="px-4 py-3.5">
                                    <UserStatusBadge :active="user.is_active" />
                                </td>
                                <td class="px-4 py-3.5">
                                    <p class="font-medium text-slate-900">{{ relativeTime(user.last_login_at) }}</p>
                                    <p v-if="user.last_login_at" class="mt-0.5 text-xs text-slate-500">{{ formatDateTime(user.last_login_at) }}</p>
                                </td>
                            </tr>

                            <tr v-if="displayedUsers.length === 0">
                                <td :colspan="emptyColspan" class="px-4 py-8">
                                    <AdminEmptyState
                                        :title="isTeamDirectory ? 'No team members matched the current filter bar.' : 'No customers matched the current filter bar.'"
                                        description="Try changing the filters or search terms to find the user you need."
                                    />
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div v-if="displayedUsers.length === 0" class="md:hidden">
                    <AdminEmptyState
                        :title="isTeamDirectory ? 'No team members matched the current filter bar.' : 'No customers matched the current filter bar.'"
                        description="Try changing the filters or search terms to find the user you need."
                    />
                </div>

                <div v-else class="divide-y divide-slate-100 md:hidden">
                    <button
                        v-for="user in displayedUsers"
                        :key="`mobile-${user.id}`"
                        type="button"
                        class="block w-full px-4 py-4 text-start transition hover:bg-[#2f6db8]/5"
                        @click="openUserPage(user)"
                    >
                        <div class="flex items-start gap-3">
                            <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-[#2f6db8] text-xs font-semibold text-white">
                                {{ userInitials(user) }}
                            </div>
                            <div class="min-w-0 flex-1">
                                <div class="flex items-start justify-between gap-2">
                                    <p class="font-medium text-slate-950">{{ user.full_name }}</p>
                                    <UserStatusBadge :active="user.is_active" />
                                </div>
                                <p class="mt-1 truncate text-sm text-slate-600" dir="ltr">{{ user.email }}</p>
                                <p class="mt-1 text-sm text-slate-500"><span dir="ltr">{{ user.phone || '—' }}</span></p>
                                <div v-if="isTeamDirectory" class="mt-2">
                                    <RoleBadge :role="user.role" />
                                </div>
                                <p class="mt-2 text-xs text-slate-500">
                                    {{ t('Last login') }}: {{ relativeTime(user.last_login_at) }}
                                </p>
                            </div>
                        </div>
                    </button>
                </div>

                <div class="flex flex-col gap-3 border-t border-slate-200 px-4 py-3 sm:flex-row sm:items-center sm:justify-between">
                    <p class="text-sm text-slate-500">
                        {{ t('Showing') }} {{ users.from ?? 0 }} {{ t('to') }} {{ users.to ?? 0 }} {{ t('of') }} {{ users.total }} {{ t(isTeamDirectory ? 'team members.' : 'customers.') }}
                    </p>

                    <nav class="flex flex-wrap gap-2">
                        <component
                            :is="link.url ? Link : 'span'"
                            v-for="link in users.links"
                            :key="`${link.label}-${link.url}`"
                            :href="link.url"
                            class="rounded-lg px-3 py-1.5 text-sm font-medium transition"
                            :class="link.active ? 'bg-[#2f6db8] text-white' : 'border border-slate-200 text-slate-600 hover:bg-slate-50'"
                            v-html="paginationLabel(link.label)"
                        />
                    </nav>
                </div>
            </div>
        </section>
    </AdminLayout>
</template>
