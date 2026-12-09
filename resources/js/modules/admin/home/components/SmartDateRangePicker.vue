<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { useAdminLocale } from '../../composables/useAdminLocale';

const props = defineProps({
    checkIn: { type: String, default: '' },
    checkOut: { type: String, default: '' },
    checkInLabel: { type: String, default: '' },
    checkOutLabel: { type: String, default: '' },
    minDate: { type: String, default: '' },
});

const emit = defineEmits(['update:checkIn', 'update:checkOut']);

const { t, isArabic } = useAdminLocale();

const open = ref(false);
const view = ref(new Date());
const picking = ref('in'); // 'in' | 'out'
const hoverDay = ref('');
const triggerEl = ref(null);
const panelEl = ref(null);
const panelStyle = ref({});

const toKey = (date) => {
    const y = date.getFullYear();
    const m = String(date.getMonth() + 1).padStart(2, '0');
    const d = String(date.getDate()).padStart(2, '0');
    return `${y}-${m}-${d}`;
};

const todayKey = () => {
    const d = new Date();
    d.setHours(0, 0, 0, 0);
    return toKey(d);
};

const floorMin = computed(() => {
    const today = todayKey();
    if (!props.minDate) return today;
    return props.minDate > today ? props.minDate : today;
});

const parseKey = (key) => {
    if (!key || !/^\d{4}-\d{2}-\d{2}$/.test(key)) return null;
    const [y, m, d] = key.split('-').map(Number);
    const date = new Date(y, m - 1, d);
    date.setHours(0, 0, 0, 0);
    return date;
};

const addDays = (key, days) => {
    const date = parseKey(key);
    if (!date) return '';
    date.setDate(date.getDate() + days);
    return toKey(date);
};

const formatDisplay = (key) => {
    const date = parseKey(key);
    if (!date) return '—';
    try {
        return new Intl.DateTimeFormat(isArabic.value ? 'ar' : 'en', {
            weekday: 'short',
            day: 'numeric',
            month: 'short',
        }).format(date);
    } catch {
        return key;
    }
};

const monthTitle = computed(() => {
    try {
        return new Intl.DateTimeFormat(isArabic.value ? 'ar' : 'en', {
            month: 'long',
            year: 'numeric',
        }).format(view.value);
    } catch {
        return `${view.value.getMonth() + 1}/${view.value.getFullYear()}`;
    }
});

const weekdayLabels = computed(() => {
    const base = new Date(2024, 0, 7); // Sunday
    return Array.from({ length: 7 }, (_, i) => {
        const d = new Date(base);
        d.setDate(base.getDate() + i);
        try {
            return new Intl.DateTimeFormat(isArabic.value ? 'ar' : 'en', { weekday: 'narrow' }).format(d);
        } catch {
            return ['S', 'M', 'T', 'W', 'T', 'F', 'S'][i];
        }
    });
});

const calendarDays = computed(() => {
    const year = view.value.getFullYear();
    const month = view.value.getMonth();
    const first = new Date(year, month, 1);
    const startPad = first.getDay();
    const daysInMonth = new Date(year, month + 1, 0).getDate();
    const cells = [];

    for (let i = 0; i < startPad; i += 1) {
        cells.push({ key: `pad-${i}`, empty: true });
    }

    for (let day = 1; day <= daysInMonth; day += 1) {
        const date = new Date(year, month, day);
        cells.push({
            key: toKey(date),
            day,
            empty: false,
        });
    }

    return cells;
});

const nights = computed(() => {
    const a = parseKey(props.checkIn);
    const b = parseKey(props.checkOut);
    if (!a || !b || b <= a) return 0;
    return Math.round((b - a) / 86400000);
});

const inLabel = computed(() => props.checkInLabel || t('Check-in'));
const outLabel = computed(() => props.checkOutLabel || t('Check-out'));

const activeMin = computed(() => {
    if (picking.value === 'out' && props.checkIn) {
        const next = addDays(props.checkIn, 1);
        return next > floorMin.value ? next : floorMin.value;
    }
    return floorMin.value;
});

const rangeEnd = computed(() => {
    if (picking.value === 'out' && hoverDay.value && props.checkIn && hoverDay.value > props.checkIn) {
        return hoverDay.value;
    }
    return props.checkOut;
});

const isDisabled = (key) => key < activeMin.value;

const isInRange = (key) => {
    if (!props.checkIn || !rangeEnd.value) return false;
    if (rangeEnd.value <= props.checkIn) return false;
    return key > props.checkIn && key < rangeEnd.value;
};

const dayClass = (key) => {
    if (isDisabled(key)) return 'cursor-not-allowed text-slate-300';
    const isStart = key === props.checkIn;
    const isEnd = key === props.checkOut
        || (picking.value === 'out' && key === hoverDay.value && key > props.checkIn);
    if (isStart || isEnd) return 'bg-slate-950 text-white hover:bg-slate-800';
    if (isInRange(key)) return 'bg-slate-100 text-slate-900 hover:bg-slate-200';
    if (key === todayKey()) return 'font-semibold text-slate-950 ring-1 ring-inset ring-slate-300 hover:bg-slate-50';
    return 'text-slate-800 hover:bg-slate-50';
};

const shiftMonth = (delta) => {
    view.value = new Date(view.value.getFullYear(), view.value.getMonth() + delta, 1);
};

const focusMonth = (key) => {
    const anchor = parseKey(key) || parseKey(floorMin.value) || new Date();
    view.value = new Date(anchor.getFullYear(), anchor.getMonth(), 1);
};

const updatePanelPosition = () => {
    const el = triggerEl.value;
    if (!el) return;

    const rect = el.getBoundingClientRect();
    const width = Math.min(Math.max(rect.width, 320), 400);
    const gap = 8;
    const estimatedHeight = 460;
    const spaceBelow = window.innerHeight - rect.bottom - gap;
    const openUp = spaceBelow < estimatedHeight && rect.top > spaceBelow;

    let left = rect.left;
    if (left + width > window.innerWidth - 12) {
        left = Math.max(12, window.innerWidth - width - 12);
    }
    if (left < 12) left = 12;

    const style = {
        position: 'fixed',
        left: `${left}px`,
        width: `${width}px`,
        zIndex: 9999,
    };

    if (openUp) {
        style.bottom = `${window.innerHeight - rect.top + gap}px`;
        style.top = 'auto';
    } else {
        style.top = `${rect.bottom + gap}px`;
        style.bottom = 'auto';
    }

    panelStyle.value = style;
};

const openPicker = async (which = 'in') => {
    picking.value = which === 'out' ? 'out' : 'in';
    open.value = true;
    focusMonth(which === 'out' ? (props.checkOut || props.checkIn) : (props.checkIn || floorMin.value));
    await nextTick();
    updatePanelPosition();
};

const closePicker = () => {
    open.value = false;
    hoverDay.value = '';
};

const setPicking = (which) => {
    picking.value = which;
    focusMonth(which === 'out' ? (props.checkOut || props.checkIn) : (props.checkIn || floorMin.value));
};

const selectDay = (key) => {
    if (isDisabled(key)) return;

    if (picking.value === 'in') {
        emit('update:checkIn', key);
        if (!props.checkOut || props.checkOut <= key) {
            emit('update:checkOut', addDays(key, 1));
        }
        picking.value = 'out';
        return;
    }

    if (!props.checkIn) {
        emit('update:checkIn', key);
        emit('update:checkOut', addDays(key, 1));
        picking.value = 'out';
        return;
    }

    if (key <= props.checkIn) {
        emit('update:checkIn', key);
        emit('update:checkOut', addDays(key, 1));
        picking.value = 'out';
        return;
    }

    emit('update:checkOut', key);
};

const onDocPointer = (event) => {
    if (!open.value) return;
    const target = event.target;
    if (triggerEl.value?.contains(target) || panelEl.value?.contains(target)) return;
    closePicker();
};

const onViewportChange = () => {
    if (!open.value) return;
    updatePanelPosition();
};

watch(
    () => [props.checkIn, props.checkOut],
    ([inn, out]) => {
        if (inn && out && out <= inn) {
            emit('update:checkOut', addDays(inn, 1));
        }
    },
);

onMounted(() => {
    document.addEventListener('pointerdown', onDocPointer);
    window.addEventListener('resize', onViewportChange);
    window.addEventListener('scroll', onViewportChange, true);
});

onBeforeUnmount(() => {
    document.removeEventListener('pointerdown', onDocPointer);
    window.removeEventListener('resize', onViewportChange);
    window.removeEventListener('scroll', onViewportChange, true);
});
</script>

<template>
    <div>
        <div ref="triggerEl" class="grid grid-cols-2 gap-2">
            <button
                type="button"
                class="rounded-xl border bg-white px-3 py-3 text-start transition"
                :class="open && picking === 'in' ? 'border-slate-950 ring-1 ring-slate-950' : 'border-slate-300 hover:border-slate-400'"
                @click="open && picking === 'in' ? closePicker() : openPicker('in')"
            >
                <p class="text-[11px] font-semibold uppercase tracking-wide text-slate-500">{{ inLabel }}</p>
                <p class="mt-0.5 text-sm font-semibold text-slate-950">{{ formatDisplay(checkIn) }}</p>
            </button>
            <button
                type="button"
                class="rounded-xl border bg-white px-3 py-3 text-start transition"
                :class="open && picking === 'out' ? 'border-slate-950 ring-1 ring-slate-950' : 'border-slate-300 hover:border-slate-400'"
                @click="open && picking === 'out' ? closePicker() : openPicker('out')"
            >
                <p class="text-[11px] font-semibold uppercase tracking-wide text-slate-500">{{ outLabel }}</p>
                <p class="mt-0.5 text-sm font-semibold text-slate-950">{{ formatDisplay(checkOut) }}</p>
            </button>
        </div>
        <p v-if="nights > 0" class="mt-1.5 text-xs text-slate-500">
            {{ nights }} {{ nights === 1 ? t('night') : t('nights') }}
        </p>

        <Teleport to="body">
            <div
                v-if="open"
                class="fixed inset-0 z-[9998] bg-slate-950/20"
                @click="closePicker"
            />
            <div
                v-if="open"
                ref="panelEl"
                class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl"
                :style="panelStyle"
                @click.stop
            >
                <div class="grid grid-cols-2 gap-2 border-b border-slate-100 p-3">
                    <button
                        type="button"
                        class="rounded-xl px-3 py-2 text-start transition"
                        :class="picking === 'in' ? 'bg-slate-950 text-white' : 'bg-slate-100 text-slate-700 hover:bg-slate-200'"
                        @click="setPicking('in')"
                    >
                        <p class="text-[11px] opacity-70">{{ inLabel }}</p>
                        <p class="text-sm font-semibold">{{ formatDisplay(checkIn) }}</p>
                    </button>
                    <button
                        type="button"
                        class="rounded-xl px-3 py-2 text-start transition"
                        :class="picking === 'out' ? 'bg-slate-950 text-white' : 'bg-slate-100 text-slate-700 hover:bg-slate-200'"
                        @click="setPicking('out')"
                    >
                        <p class="text-[11px] opacity-70">{{ outLabel }}</p>
                        <p class="text-sm font-semibold">{{ formatDisplay(checkOut) }}</p>
                    </button>
                </div>

                <div class="flex items-center justify-between border-b border-slate-100 px-3 py-2.5">
                    <button type="button" class="rounded-lg px-2 py-1 text-slate-600 hover:bg-slate-100" @click="shiftMonth(-1)">‹</button>
                    <p class="text-sm font-semibold text-slate-950">{{ monthTitle }}</p>
                    <button type="button" class="rounded-lg px-2 py-1 text-slate-600 hover:bg-slate-100" @click="shiftMonth(1)">›</button>
                </div>

                <div class="px-3 pt-2">
                    <p class="mb-2 text-xs text-slate-500">
                        {{ picking === 'in' ? t('Select check-in date') : t('Select check-out date') }}
                    </p>
                    <div class="mb-2 grid grid-cols-7 gap-1 text-center text-[11px] font-medium text-slate-400">
                        <span v-for="(label, idx) in weekdayLabels" :key="idx">{{ label }}</span>
                    </div>
                    <div class="grid grid-cols-7 gap-1 pb-3">
                        <template v-for="cell in calendarDays" :key="cell.key">
                            <span v-if="cell.empty" class="h-9" />
                            <button
                                v-else
                                type="button"
                                class="h-9 rounded-lg text-sm transition"
                                :class="dayClass(cell.key)"
                                :disabled="isDisabled(cell.key)"
                                @mouseenter="hoverDay = cell.key"
                                @mouseleave="hoverDay = ''"
                                @click="selectDay(cell.key)"
                            >
                                {{ cell.day }}
                            </button>
                        </template>
                    </div>
                </div>

                <div class="flex justify-end border-t border-slate-100 px-3 py-2.5">
                    <button type="button" class="text-xs font-medium text-slate-600 hover:text-slate-900" @click="closePicker">
                        {{ t('Done') }}
                    </button>
                </div>
            </div>
        </Teleport>
    </div>
</template>
