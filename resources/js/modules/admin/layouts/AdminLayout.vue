<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import AdminSidebar from '../components/AdminSidebar.vue';
import AdminBreadcrumbs from '../components/AdminBreadcrumbs.vue';
import AdminToastHost from '../components/AdminToastHost.vue';
import AdminConfirmDialog from '../components/AdminConfirmDialog.vue';
import AdminGlobalSearch from '../components/AdminGlobalSearch.vue';
import AdminMobileAppHeaderLink from '../components/AdminMobileAppHeaderLink.vue';
import AdminLocaleToggle from '../components/AdminLocaleToggle.vue';
import AdminInfoTip from '../components/AdminInfoTip.vue';
import { navigationItems } from '../config/navigation';
import { bindAdminNavigation } from '../composables/useAdminNavigation';
import { useAdminLocale } from '../composables/useAdminLocale';
import { useAdminPageHelp } from '../composables/useAdminPageHelp';
import { useAdminToast } from '../composables/useAdminToast';

const props = defineProps({
    title: {
        type: String,
        default: '',
    },
    description: {
        type: String,
        default: '',
    },
    eyebrow: {
        type: String,
        default: '',
    },
    translateTitle: {
        type: Boolean,
        default: true,
    },
    breadcrumbs: {
        type: Array,
        default: () => [],
    },
});

const routeMatchesItem = (item, url) => {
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

const resolveNavContext = (url) => {
    for (const item of navigationItems) {
        if (item.children?.length) {
            const child = item.children.find((entry) => routeMatchesItem(entry, url));

            if (child) {
                return {
                    group: item.label,
                    item: child.label,
                };
            }

            continue;
        }

        if (item.startsWith && routeMatchesItem(item, url)) {
            return {
                group: '',
                item: item.label,
            };
        }
    }

    return null;
};

const SIDEBAR_STORAGE_KEY = 'admin-sidebar-collapsed';
const MOBILE_MAX = 767;
const TABLET_MAX = 1023;

const readViewport = () => {
    if (typeof window === 'undefined') {
        return { mobile: false, tablet: false };
    }

    const width = window.innerWidth;

    return {
        mobile: width <= MOBILE_MAX,
        tablet: width > MOBILE_MAX && width <= TABLET_MAX,
    };
};

const page = usePage();
const initialViewport = readViewport();
const isMobile = ref(initialViewport.mobile);
const isTablet = ref(initialViewport.tablet);
const mobileSidebarOpen = ref(false);
const tabletExpanded = ref(false);
const desktopSidebarCollapsed = ref(
    typeof window !== 'undefined' && window.localStorage.getItem(SIDEBAR_STORAGE_KEY) === '1',
);

const user = computed(() => page.props.auth.user);
const flash = computed(() => page.props.flash ?? {});
const toast = useAdminToast();
const { isArabic, t, translateText } = useAdminLocale();
const { helpText } = useAdminPageHelp();

const navContext = computed(() => resolveNavContext(page.url.split('?')[0]));

const translatedEyebrow = computed(() => {
    if (props.eyebrow) {
        return t(props.eyebrow);
    }

    return navContext.value?.group ? t(navContext.value.group) : '';
});

const translatedTitle = computed(() => {
    if (props.title) {
        return props.translateTitle ? t(props.title) : props.title;
    }

    if (navContext.value?.item) {
        return t(navContext.value.item);
    }

    return '';
});

const translatedDescription = computed(() => (props.description ? t(props.description) : ''));

const displayName = computed(() => user.value?.full_name ?? user.value?.name ?? '');

const userInitials = computed(() => {
    const name = displayName.value.trim();

    if (!name) {
        return '?';
    }

    const parts = name.split(/\s+/).filter(Boolean);

    if (parts.length >= 2) {
        return `${parts[0][0]}${parts[parts.length - 1][0]}`.toUpperCase();
    }

    return name.slice(0, 2).toUpperCase();
});

const showSidebarRail = computed(() => !isMobile.value);

const railCollapsed = computed(() => {
    if (isTablet.value) {
        return !tabletExpanded.value;
    }

    return desktopSidebarCollapsed.value;
});

const toggleRailSidebar = () => {
    if (isTablet.value) {
        tabletExpanded.value = !tabletExpanded.value;
        return;
    }

    desktopSidebarCollapsed.value = !desktopSidebarCollapsed.value;
};

const openMobileSidebar = () => {
    mobileSidebarOpen.value = true;
};

const closeMobileSidebar = () => {
    mobileSidebarOpen.value = false;
};

const syncViewport = () => {
    const next = readViewport();
    const wasMobile = isMobile.value;
    const wasTablet = isTablet.value;

    isMobile.value = next.mobile;
    isTablet.value = next.tablet;

    if (next.mobile) {
        tabletExpanded.value = false;

        if (!wasMobile) {
            mobileSidebarOpen.value = false;
        }

        return;
    }

    mobileSidebarOpen.value = false;

    if (next.tablet && !wasTablet) {
        tabletExpanded.value = false;
    }
};

const onKeydown = (event) => {
    if (event.key === 'Escape' && mobileSidebarOpen.value) {
        closeMobileSidebar();
    }
};

watch(desktopSidebarCollapsed, (collapsed) => {
    if (typeof window === 'undefined') {
        return;
    }

    window.localStorage.setItem(SIDEBAR_STORAGE_KEY, collapsed ? '1' : '0');
});

watch(mobileSidebarOpen, (open) => {
    if (typeof document === 'undefined') {
        return;
    }

    document.body.style.overflow = open ? 'hidden' : '';
});

watch(
    flash,
    (value) => {
        if (value.success) {
            toast.success(translateText(value.success));
        }

        if (value.error) {
            toast.error(translateText(value.error));
        }

        if (value.info) {
            toast.info(translateText(value.info));
        }
    },
    { immediate: true },
);

onMounted(() => {
    bindAdminNavigation();
    syncViewport();
    window.addEventListener('resize', syncViewport, { passive: true });
    window.addEventListener('keydown', onKeydown);
});

onBeforeUnmount(() => {
    if (typeof window !== 'undefined') {
        window.removeEventListener('resize', syncViewport);
        window.removeEventListener('keydown', onKeydown);
    }

    if (typeof document !== 'undefined') {
        document.body.style.overflow = '';
    }
});

watch(
    () => page.url,
    () => {
        closeMobileSidebar();
    },
);
</script>

<template>
    <div
        class="admin-shell flex h-screen max-h-screen flex-col overflow-hidden bg-slate-100 text-slate-900 supports-[height:100dvh]:h-dvh supports-[height:100dvh]:max-h-dvh"
        :dir="isArabic ? 'rtl' : 'ltr'"
    >
        <a
            href="#main-content"
            class="skip-to-content"
        >
            {{ t('Skip to main content') }}
        </a>

        <div class="flex min-h-0 min-w-0 flex-1">
            <div
                v-if="showSidebarRail"
                class="z-30 flex h-full min-h-0 shrink-0 flex-col transition-[width] duration-300"
                :class="railCollapsed ? 'w-[4.25rem]' : 'w-64'"
            >
                <AdminSidebar
                    :collapsed="railCollapsed"
                    @toggle-collapse="toggleRailSidebar"
                />
            </div>

            <template v-if="isMobile">
                <div
                    v-if="mobileSidebarOpen"
                    class="fixed inset-0 z-40 bg-slate-950/55 backdrop-blur-[2px]"
                    aria-hidden="true"
                    @click="closeMobileSidebar"
                />

                <div
                    class="fixed inset-y-0 start-0 z-50 flex h-full w-[min(16rem,85vw)] max-w-[85vw] transform flex-col shadow-2xl transition duration-300"
                    :class="[
                        mobileSidebarOpen ? 'translate-x-0' : (isArabic ? 'translate-x-full' : '-translate-x-full'),
                        mobileSidebarOpen ? 'pointer-events-auto' : 'pointer-events-none',
                    ]"
                    role="dialog"
                    aria-modal="true"
                    :aria-hidden="!mobileSidebarOpen"
                >
                    <AdminSidebar
                        :collapsed="false"
                        @toggle-collapse="closeMobileSidebar"
                        @navigate="closeMobileSidebar"
                    />
                </div>
            </template>

            <div class="flex min-h-0 min-w-0 flex-1 flex-col overflow-hidden">
                <header class="shrink-0 border-b border-slate-200 bg-white/95 backdrop-blur">
                    <div class="flex items-center justify-between gap-2 px-4 py-3 sm:gap-4 sm:px-8">
                        <div class="flex min-w-0 flex-1 items-center gap-2 sm:gap-3">
                            <button
                                v-if="isMobile"
                                type="button"
                                class="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-xl text-slate-700 transition hover:bg-slate-100"
                                @click="openMobileSidebar"
                            >
                                <span class="sr-only">{{ t('Open navigation') }}</span>
                                <svg class="h-5 w-5" viewBox="0 0 20 20" fill="currentColor">
                                    <path
                                        fill-rule="evenodd"
                                        d="M3 5a1 1 0 011-1h12a1 1 0 110 2H4A1 1 0 013 5zm0 5a1 1 0 011-1h12a1 1 0 110 2H4a1 1 0 01-1-1zm1 4a1 1 0 100 2h12a1 1 0 100-2H4z"
                                        clip-rule="evenodd"
                                    />
                                </svg>
                            </button>

                            <button
                                v-else
                                type="button"
                                class="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-xl text-slate-700 transition hover:bg-slate-100"
                                :title="railCollapsed ? t('Expand sidebar') : t('Collapse sidebar')"
                                :aria-label="railCollapsed ? t('Expand sidebar') : t('Collapse sidebar')"
                                @click="toggleRailSidebar"
                            >
                                <svg class="h-5 w-5" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                                    <path
                                        fill-rule="evenodd"
                                        d="M3 5a1 1 0 011-1h12a1 1 0 110 2H4A1 1 0 013 5zm0 5a1 1 0 011-1h12a1 1 0 110 2H4a1 1 0 01-1-1zm1 4a1 1 0 100 2h12a1 1 0 100-2H4z"
                                        clip-rule="evenodd"
                                    />
                                </svg>
                            </button>

                            <div class="hidden min-w-0 sm:block">
                                <p v-if="translatedEyebrow" class="admin-eyebrow">
                                    {{ translatedEyebrow }}
                                </p>
                                <div class="flex min-w-0 items-center gap-2">
                                    <h1 class="truncate text-xl font-semibold leading-6 text-slate-950">
                                        {{ translatedTitle || t('Control Panel') }}
                                    </h1>
                                    <AdminInfoTip v-if="helpText" :text="helpText" />
                                </div>
                                <p v-if="translatedDescription" class="mt-0.5 hidden text-sm leading-5 text-slate-500 md:block">
                                    {{ translatedDescription }}
                                </p>
                            </div>
                        </div>

                        <div class="flex shrink-0 items-center gap-1.5 text-sm sm:gap-3">
                            <span class="hidden sm:inline-flex">
                                <AdminMobileAppHeaderLink />
                            </span>
                            <AdminGlobalSearch />

                            <AdminLocaleToggle tone="light" compact />

                            <Link
                                :href="route('profile.edit')"
                                class="flex items-center gap-2 rounded-xl p-1.5 transition hover:bg-slate-100 sm:max-w-none sm:px-2"
                                :title="displayName"
                            >
                                <span
                                    class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-[#2f6db8] text-xs font-semibold uppercase tracking-wide text-white"
                                    aria-hidden="true"
                                >
                                    {{ userInitials }}
                                </span>
                                <span class="hidden max-w-[10rem] truncate font-medium text-slate-900 sm:inline">
                                    {{ displayName }}
                                </span>
                            </Link>
                        </div>
                    </div>
                    <div class="border-t border-slate-100 px-4 py-2 sm:hidden">
                        <h1 class="truncate text-base font-semibold leading-6 text-slate-950">
                            {{ translatedTitle || t('Control Panel') }}
                        </h1>
                    </div>
                </header>

                <main
                    id="main-content"
                    class="min-h-0 min-w-0 flex-1 overflow-y-auto overflow-x-hidden overscroll-y-contain px-4 py-4 sm:px-8 sm:py-6"
                    tabindex="-1"
                >
                    <AdminBreadcrumbs v-if="breadcrumbs.length" :items="breadcrumbs" />

                    <slot />
                </main>
            </div>
        </div>

        <AdminToastHost />
        <AdminConfirmDialog />
    </div>
</template>
