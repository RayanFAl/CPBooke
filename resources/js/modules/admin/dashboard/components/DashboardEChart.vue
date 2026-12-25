<script setup>
import { onBeforeUnmount, onMounted, ref, watch } from 'vue';
import * as echarts from 'echarts/core';
import { BarChart, LineChart, PieChart } from 'echarts/charts';
import {
    GridComponent,
    LegendComponent,
    TitleComponent,
    TooltipComponent,
} from 'echarts/components';
import { CanvasRenderer } from 'echarts/renderers';

echarts.use([
    BarChart,
    LineChart,
    PieChart,
    GridComponent,
    LegendComponent,
    TitleComponent,
    TooltipComponent,
    CanvasRenderer,
]);

const props = defineProps({
    option: {
        type: Object,
        required: true,
    },
    height: {
        type: String,
        default: '280px',
    },
    empty: {
        type: Boolean,
        default: false,
    },
    emptyLabel: {
        type: String,
        default: 'No data available yet.',
    },
    compactEmpty: {
        type: Boolean,
        default: false,
    },
});

const emit = defineEmits(['chart-click']);

const chartEl = ref(null);
let chart = null;
let resizeObserver = null;
let mediaQuery = null;

const chartFontFamily = () => {
    const isArabic = document.documentElement.lang === 'ar' || document.documentElement.dir === 'rtl';

    return isArabic
        ? "'IBM Plex Sans Arabic', 'IBM Plex Sans', 'Segoe UI', Tahoma, sans-serif"
        : "'IBM Plex Sans', 'IBM Plex Sans Arabic', 'Segoe UI', sans-serif";
};

const applyOption = () => {
    if (!chart || props.empty) {
        return;
    }

    const fontFamily = chartFontFamily();

    chart.setOption({
        ...props.option,
        textStyle: {
            ...(props.option?.textStyle || {}),
            fontFamily,
        },
    }, true);
};

const handleResize = () => {
    chart?.resize({ animation: { duration: 180 } });
};

onMounted(() => {
    if (!chartEl.value || props.empty) {
        return;
    }

    chart = echarts.init(chartEl.value, null, {
        renderer: 'canvas',
        useDirtyRect: true,
    });

    applyOption();

    chart.on('click', (params) => {
        emit('chart-click', params);
    });

    resizeObserver = new ResizeObserver(() => handleResize());
    resizeObserver.observe(chartEl.value);

    mediaQuery = window.matchMedia('(prefers-reduced-motion: reduce)');
    mediaQuery.addEventListener?.('change', applyOption);

    window.addEventListener('resize', handleResize);
});

watch(
    () => [props.option, props.empty],
    () => {
        if (props.empty) {
            chart?.clear();
            return;
        }

        if (!chart && chartEl.value) {
            chart = echarts.init(chartEl.value, null, {
                renderer: 'canvas',
                useDirtyRect: true,
            });
            chart.on('click', (params) => {
                emit('chart-click', params);
            });
        }

        applyOption();
        handleResize();
    },
    { deep: true },
);

onBeforeUnmount(() => {
    window.removeEventListener('resize', handleResize);
    mediaQuery?.removeEventListener?.('change', applyOption);
    resizeObserver?.disconnect();
    chart?.dispose();
    chart = null;
});
</script>

<template>
    <div
        class="dashboard-echart relative w-full"
        :style="empty && compactEmpty ? undefined : { minHeight: height }"
    >
        <div
            v-if="empty"
            class="flex w-full flex-col items-center justify-center gap-3 rounded-2xl border border-white/5 bg-white/[0.025] px-4 text-center"
            :class="compactEmpty ? 'min-h-[7.5rem] py-5' : 'h-full'"
            :style="compactEmpty ? undefined : { height, minHeight: '7.5rem' }"
        >
            <p class="max-w-xs text-sm leading-6 text-slate-400">
                {{ emptyLabel }}
            </p>
            <div v-if="$slots.emptyAction" class="flex flex-wrap items-center justify-center gap-2">
                <slot name="emptyAction" />
            </div>
        </div>
        <div
            v-show="!empty"
            ref="chartEl"
            class="h-full w-full"
            :style="{ height }"
        />
    </div>
</template>
