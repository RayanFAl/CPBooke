<script setup>
import { Link, usePage } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import { navigationItems } from '../config/navigation';
import { useAdminLocale } from '../composables/useAdminLocale';

const props = defineProps({
    collapsed: {
        type: Boolean,
        default: false,
    },
});

const emit = defineEmits(['toggle-collapse', 'navigate']);

const page = usePage();
const { t, isArabic } = useAdminLocale();

const user = computed(() => page.props.auth.user);
const permissions = computed(() => user.value?.permissions ?? []);
const companyName = computed(() => {
    const name = String(page.props.platform?.company_name ?? '').trim();

    if (!name || ['BookNow', 'Booke', 'بوكي', 'CPBooke', 'Laravel'].includes(name)) {
        return 'Booke';
    }

    return name;
});

const isActive = (item) => {
    const url = page.url.split('?')[0];

    if (item.inactiveWhenStartsWith && (
        url === item.inactiveWhenStartsWith
        || url.startsWith(`${item.inactiveWhenStartsWith}/`)
    )) {
        return false;
    }

    if (item.matchExact) {
        return url === item.startsWith;
    }

    return url === item.startsWith || url.startsWith(`${item.startsWith}/`);
};

const canAccessItem = (item) => {
    if (item.permission && !permissions.value.includes(item.permission)) {
        return false;
    }

    return true;
};

const visibleNavigationItems = computed(() =>
    navigationItems
        .map((item) => {
            if (!item.children) {
                return canAccessItem(item) ? item : null;
            }

            const children = item.children.filter(canAccessItem);

            if (children.length === 0) {
                return null;
            }

            return { ...item, children };
        })
        .filter(Boolean),
);

const openGroupLabel = ref(null);

const groupHasActiveChild = (group) =>
    (group.children ?? []).some((child) => isActive(child));

const activeGroupLabel = computed(() => {
    const activeGroup = visibleNavigationItems.value.find(
        (item) => item.children && groupHasActiveChild(item),
    );

    return activeGroup?.label ?? null;
});

const isGroupOpen = (group) => {
    if (props.collapsed) {
        return false;
    }

    return openGroupLabel.value === group.label;
};

const syncOpenGroupToRoute = () => {
    openGroupLabel.value = activeGroupLabel.value;
};

const toggleGroup = (group) => {
    if (props.collapsed) {
        emit('toggle-collapse');
        openGroupLabel.value = group.label;
        return;
    }

    openGroupLabel.value = openGroupLabel.value === group.label ? null : group.label;
};

watch(
    () => page.url,
    () => {
        syncOpenGroupToRoute();
    },
    { immediate: true },
);

watch(
    () => props.collapsed,
    (collapsed) => {
        if (!collapsed) {
            syncOpenGroupToRoute();
        }
    },
);

const iconPaths = {
    dashboard: 'M3 4a1 1 0 011-1h4a1 1 0 011 1v4a1 1 0 01-1 1H4a1 1 0 01-1-1V4zm10 0a1 1 0 011-1h4a1 1 0 011 1v4a1 1 0 01-1 1h-4a1 1 0 01-1-1V4zM3 14a1 1 0 011-1h4a1 1 0 011 1v4a1 1 0 01-1 1H4a1 1 0 01-1-1v-4zm10 0a1 1 0 011-1h4a1 1 0 011 1v4a1 1 0 01-1 1h-4a1 1 0 01-1-1v-4z',
    users: 'M7 8a3 3 0 116 0 3 3 0 01-6 0zm-4 8a4 4 0 018 0v1H3v-1zm9-1a4 4 0 018 0v1h-2v-1a6 6 0 00-3.5-5.47A5.98 5.98 0 0014 9a6 6 0 00-6 6v1h2v-1z',
    orders: 'M4 4h12v2H4V4zm0 4h12v10H4V8zm3 2v2h6v-2H7z',
    finance: 'M4 5.5A1.5 1.5 0 015.5 4h9A1.5 1.5 0 0116 5.5v9A1.5 1.5 0 0114.5 16h-9A1.5 1.5 0 014 14.5v-9zM7 8h6v1.5H7V8zm0 3h4v1.5H7V11z',
    governance: 'M10 2.5l6.5 3.75v7.5L10 17.5l-6.5-3.75v-7.5L10 2.5zm0 2.2L6 7.35v5.3l4 2.15 4-2.15v-5.3L10 4.7z',
    support: 'M3 5.5A2.5 2.5 0 015.5 3h9A2.5 2.5 0 0117 5.5v6A2.5 2.5 0 0114.5 14H9l-3.5 2.5V14H5.5A2.5 2.5 0 013 11.5v-6z',
    airports: 'M10 2a1 1 0 01.9.55l1.2 2.43 2.7.39a1 1 0 01.55 1.7l-1.95 1.9.46 2.69A1 1 0 0111.7 12l-2.4-1.26L7 12a1 1 0 01-.9-1.34l.46-2.69-1.95-1.9a1 1 0 01.55-1.7l2.7-.39L9.1 2.55A1 1 0 0110 2z',
    loyalty: 'M10 2.2l1.82 3.69 4.07.59-2.95 2.88.7 4.06L10 11.77l-3.64 1.69.7-4.06-2.95-2.88 4.07-.59L10 2.2z',
    notifications: 'M10 2a4 4 0 00-4 4v2.26A6 6 0 004 14h12a6 6 0 00-2-5.74V6a4 4 0 00-4-4zm0 16a2.5 2.5 0 002.45-2h-4.9A2.5 2.5 0 0010 18z',
    suppliers: 'M4 3.5A1.5 1.5 0 015.5 2h9A1.5 1.5 0 0116 3.5V6h1.25a.75.75 0 010 1.5H16v8A1.5 1.5 0 0114.5 17h-9A1.5 1.5 0 014 15.5v-8H2.75a.75.75 0 010-1.5H4V3.5zM5.5 3.5V6h9V3.5h-9zm0 4v8h9v-8h-9z',
    search: 'M8.5 3a5.5 5.5 0 104.383 8.823l3.09 3.09a.75.75 0 101.06-1.06l-3.09-3.09A5.5 5.5 0 008.5 3zm-4 5.5a4 4 0 118 0 4 4 0 01-8 0z',
    monitoring: 'M10 2a8 8 0 100 16 8 8 0 000-16zm0 3a.75.75 0 01.75.75v3.5l2.5 1.5a.75.75 0 11-.75 1.3l-2.875-1.725A.75.75 0 019.25 9.25V5.75A.75.75 0 0110 5z',
    health: 'M10 3.5a6.5 6.5 0 00-5.995 9.082L2.5 14.5l2.418-.505A6.5 6.5 0 1010 3.5zm-2.25 3a.75.75 0 000 1.5h1.5v1.5a.75.75 0 001.5 0V8h1.5a.75.75 0 000-1.5H11V5.5a.75.75 0 00-1.5 0V6.5H8.75a.75.75 0 00-.75-.75z',
    team: 'M6.5 3A1.5 1.5 0 005 4.5V16l5-2.5L15 16V4.5A1.5 1.5 0 0013.5 3h-7z',
    content: 'M5 3h7.5L16 6.5V17H5V3zm7.5 0V6.5H16',
    settings: 'M10 2a.75.75 0 01.75.75v.68c.62.16 1.2.44 1.72.82l.48-.48a.75.75 0 111.06 1.06l-.48.48c.10.0.1.3.82 1.72h.68a.75.75 0 010 1.5h-.68c-.16.62-.44 1.2-.82 1.72l.48.48a.75.75 0 11-1.06 1.06l-.48-.48a6.2 6.2 0 01-1.72.82v.68a.75.75 0 01-1.5 0v-.68a6.2 6.2 0 01-1.72-.82l-.48.48a.75.75 0 11-1.06-1.06l.48-.48A6.2 6.2 0 013.43 10.75H2.75a.75.75 0 010-1.5h.68c.16-.62.44-1.2.82-1.72l-.48-.48a.75.75 0 111.06-1.06l.48.48A6.2 6.2 0 019.25 3.43V2.75A.75.75 0 0110 2zm0 5.25a2.75 2.75 0 100 5.5 2.75 2.75 0 000-5.5z',
    wallet: 'M3.5 6.5A1.5 1.5 0 015 5h10a1.5 1.5 0 011.5 1.5V8H14a2 2 0 100 4h2.5v1.5A1.5 1.5 0 0115 15H5a1.5 1.5 0 01-1.5-1.5v-7zM14 10a1 1 0 110 2 1 1 0 010-2z',
    calendar: 'M6 2.75a.75.75 0 01.75.75V4h6.5v-.5a.75.75 0 011.5 0V4H16a1.5 1.5 0 011.5 1.5v10A1.5 1.5 0 0116 17H4a1.5 1.5 0 01-1.5-1.5v-10A1.5 1.5 0 014 4h1.25v-.5A.75.75 0 016 2.75zM4 8v7.5h12V8H4z',
    ticket: 'M3 6.5A1.5 1.5 0 014.5 5h11A1.5 1.5 0 0117 6.5V8a1.5 1.5 0 000 3v1.5A1.5 1.5 0 0115.5 14h-11A1.5 1.5 0 013 12.5V11a1.5 1.5 0 000-3V6.5z',
    rate: 'M3 13.5h2.2l2.1-4.2 2.4 5.4 2.2-3.4H17v1.5h-4.3l-1.7 2.6-2.5-5.6-1.6 3.2H3v-1.5z',
    shield: 'M10 2.5 16 5v4.4c0 3.5-2.3 6.4-6 7.6-3.7-1.2-6-4.1-6-7.6V5l6-2.5z',
    phone: 'M7 2h6a2 2 0 012 2v12a2 2 0 01-2 2H7a2 2 0 01-2-2V4a2 2 0 012-2zm0 1.5v11h6v-11H7zm2.25 12.25h1.5v1h-1.5v-1z',
    book: 'M5 3.5h9.5A1.5 1.5 0 0116 5v11.5H6.5A1.5 1.5 0 015 15V3.5zm1.5 1.5v9.2c.3-.1.6-.2 1-.2H14.5V5H6.5z',
};

const handleNavigate = () => {
    emit('navigate');
};

const itemClass = (active) => ([
    'group relative flex items-center rounded-lg text-[13px] font-medium transition-colors duration-150',
    props.collapsed ? 'justify-center px-2 py-2' : 'gap-2.5 px-2.5 py-2',
    active
        ? 'bg-[rgb(47_109_184)] text-white shadow-[0_8px_18px_-12px_rgba(47,109,184,0.9)]'
        : 'text-[#F8FAFC]/80 hover:bg-white/[0.06] hover:text-white',
]);
</script>

<template>
    <aside class="flex h-full min-h-0 w-full flex-col border-e border-white/[0.08] bg-[#0B1424] text-[#F8FAFC]">
        <div
            class="flex items-center gap-2 border-b border-white/[0.08] px-3 py-3.5"
            :class="collapsed ? 'justify-center' : 'px-3.5'"
        >
            <div
                class="flex min-w-0 flex-1 items-center gap-2.5"
                :class="collapsed ? 'justify-center' : ''"
            >
                <img
                    src="/images/app_logo.png"
                    alt="Booke"
                    class="h-9 w-9 shrink-0 rounded-lg object-contain"
                >
                <div class="min-w-0" :class="collapsed ? 'sr-only' : ''">
                    <p class="text-xs font-semibold text-[#F0B429]">
                        {{ companyName }}
                    </p>
                    <h1 class="mt-0.5 truncate text-sm font-semibold tracking-tight text-[#F8FAFC]">
                        {{ t('Control Panel') }}
                    </h1>
                </div>
            </div>

            <button
                type="button"
                class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-lg text-[#A8B5C7] transition hover:bg-white/[0.06] hover:text-white"
                :title="collapsed ? t('Expand sidebar') : t('Collapse sidebar')"
                :aria-label="collapsed ? t('Expand sidebar') : t('Collapse sidebar')"
                @click="emit('toggle-collapse')"
            >
                <svg
                    class="h-4 w-4 transition-transform duration-200"
                    :class="[
                        collapsed ? 'rotate-180' : '',
                        isArabic ? 'scale-x-[-1]' : '',
                    ]"
                    viewBox="0 0 20 20"
                    fill="currentColor"
                    aria-hidden="true"
                >
                    <path
                        fill-rule="evenodd"
                        d="M11.78 15.78a.75.75 0 01-1.06 0L5.47 10.53a.75.75 0 010-1.06l5.25-5.25a.75.75 0 111.06 1.06L7.06 10l4.72 4.72a.75.75 0 010 1.06z"
                        clip-rule="evenodd"
                    />
                </svg>
            </button>
        </div>

        <nav class="admin-sidebar-scroll flex-1 space-y-0.5 overflow-y-auto px-2 py-3">
            <template v-for="item in visibleNavigationItems" :key="item.label">
                <Link
                    v-if="!item.children"
                    :href="route(item.route)"
                    :class="itemClass(isActive(item))"
                    :title="collapsed ? t(item.label) : undefined"
                    @click="handleNavigate"
                >
                    <span
                        v-if="isActive(item) && !collapsed"
                        class="absolute inset-y-1 start-0 w-0.5 rounded-full bg-white/90"
                        aria-hidden="true"
                    />
                    <svg class="h-[18px] w-[18px] shrink-0" :class="isActive(item) ? 'text-white' : 'text-[#A8B5C7]'" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                        <path :d="iconPaths[item.icon] ?? iconPaths.dashboard" />
                    </svg>
                    <span v-if="!collapsed" class="truncate">{{ t(item.label) }}</span>
                </Link>

                <div v-else class="space-y-0.5">
                    <button
                        type="button"
                        class="flex w-full items-center rounded-lg text-[13px] font-medium transition-colors duration-150"
                        :class="[
                            collapsed ? 'justify-center px-2 py-2' : 'gap-2.5 px-2.5 py-2',
                            groupHasActiveChild(item)
                                ? 'bg-white/[0.04] text-white'
                                : 'text-[#F8FAFC]/75 hover:bg-white/[0.06] hover:text-white',
                        ]"
                        :title="collapsed ? t(item.label) : undefined"
                        :aria-expanded="isGroupOpen(item)"
                        @click="toggleGroup(item)"
                    >
                        <svg
                            class="h-[18px] w-[18px] shrink-0"
                            :class="groupHasActiveChild(item) ? 'text-white' : 'text-[#A8B5C7]'"
                            viewBox="0 0 20 20"
                            fill="currentColor"
                            aria-hidden="true"
                        >
                            <path :d="iconPaths[item.icon] ?? iconPaths.dashboard" />
                        </svg>
                        <span v-if="!collapsed" class="min-w-0 flex-1 truncate text-start">{{ t(item.label) }}</span>
                        <svg
                            v-if="!collapsed"
                            class="h-3.5 w-3.5 shrink-0 text-[#94A3B8] transition-transform duration-200"
                            :class="isGroupOpen(item) ? (isArabic ? '-rotate-90' : 'rotate-90') : (isArabic ? 'rotate-180' : '')"
                            viewBox="0 0 20 20"
                            fill="currentColor"
                            aria-hidden="true"
                        >
                            <path
                                fill-rule="evenodd"
                                d="M7.21 14.77a.75.75 0 01.02-1.06L11.168 10 7.23 6.29a.75.75 0 111.04-1.08l4.5 4.25a.75.75 0 010 1.08l-4.5 4.25a.75.75 0 01-1.06-.02z"
                                clip-rule="evenodd"
                            />
                        </svg>
                    </button>

                    <div
                        v-if="!collapsed"
                        class="grid transition-[grid-template-rows] duration-200 ease-out"
                        :class="isGroupOpen(item) ? 'grid-rows-[1fr]' : 'grid-rows-[0fr]'"
                    >
                        <div class="overflow-hidden">
                            <div class="ms-3 space-y-0.5 border-s border-white/[0.08] py-0.5 ps-2">
                                <Link
                                    v-for="child in item.children"
                                    :key="child.route"
                                    :href="route(child.route)"
                                    class="relative flex items-center gap-2.5 rounded-lg px-2.5 py-1.5 text-[12.5px] font-medium transition-colors duration-150"
                                    :class="isActive(child)
                                        ? 'bg-[rgb(47_109_184)] text-white'
                                        : 'text-[#94A3B8] hover:bg-white/[0.06] hover:text-[#F8FAFC]'"
                                    @click="handleNavigate"
                                >
                                    <span
                                        v-if="isActive(child)"
                                        class="absolute inset-y-1 start-0 w-0.5 rounded-full bg-white/90"
                                        aria-hidden="true"
                                    />
                                    <svg
                                        class="h-3.5 w-3.5 shrink-0"
                                        :class="isActive(child) ? 'text-white' : 'text-[#A8B5C7]'"
                                        viewBox="0 0 20 20"
                                        fill="currentColor"
                                        aria-hidden="true"
                                    >
                                        <path :d="iconPaths[child.icon] ?? iconPaths.dashboard" />
                                    </svg>
                                    <span class="truncate">{{ t(child.label) }}</span>
                                </Link>
                            </div>
                        </div>
                    </div>
                </div>
            </template>
        </nav>

        <div class="mt-auto border-t border-white/[0.08] p-2">
            <Link
                :href="route('logout')"
                method="post"
                as="button"
                class="flex w-full items-center rounded-lg text-[13px] font-medium text-[#F8FAFC]/75 transition hover:bg-white/[0.06] hover:text-white focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[rgb(47_109_184)]"
                :class="collapsed ? 'justify-center px-2 py-2' : 'gap-2.5 px-2.5 py-2'"
                :title="collapsed ? t('Logout') : undefined"
            >
                <svg class="h-[18px] w-[18px] shrink-0 text-[#A8B5C7]" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                    <path
                        fill-rule="evenodd"
                        d="M3 4.25A2.25 2.25 0 015.25 2h5.5A2.25 2.25 0 0113 4.25v2a.75.75 0 01-1.5 0v-2a.75.75 0 00-.75-.75h-5.5a.75.75 0 00-.75.75v11.5c0 .414.336.75.75.75h5.5a.75.75 0 00.75-.75v-2a.75.75 0 011.5 0v2A2.25 2.25 0 0110.75 18h-5.5A2.25 2.25 0 013 15.75V4.25z"
                        clip-rule="evenodd"
                    />
                    <path
                        fill-rule="evenodd"
                        d="M19 10a.75.75 0 00-.75-.75H8.704l1.048-.943a.75.75 0 10-1.004-1.114l-2.5 2.25a.75.75 0 000 1.114l2.5 2.25a.75.75 0 101.004-1.114l-1.048-.943h9.546A.75.75 0 0019 10z"
                        clip-rule="evenodd"
                    />
                </svg>
                <span v-if="!collapsed">{{ t('Logout') }}</span>
            </Link>
        </div>
    </aside>
</template>
