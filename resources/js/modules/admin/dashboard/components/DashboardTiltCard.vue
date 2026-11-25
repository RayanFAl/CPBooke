<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';

const props = defineProps({
    intensity: {
        type: Number,
        default: 5,
    },
    disabled: {
        type: Boolean,
        default: false,
    },
});

const rootEl = ref(null);
const reduceMotion = ref(false);
const isCoarsePointer = ref(false);
const transformStyle = ref('perspective(1000px) rotateX(0deg) rotateY(0deg) translateY(0px) scale(1)');
const glareStyle = ref({
    opacity: 0,
    background: 'radial-gradient(circle at 50% 50%, rgba(125,211,252,0.22), transparent 55%)',
});

const canTilt = computed(() => !props.disabled && !reduceMotion.value && !isCoarsePointer.value);

const resetTilt = () => {
    transformStyle.value = 'perspective(1000px) rotateX(0deg) rotateY(0deg) translateY(0px) scale(1)';
    glareStyle.value = {
        ...glareStyle.value,
        opacity: 0,
    };
};

const onPointerMove = (event) => {
    if (!canTilt.value || !rootEl.value) {
        return;
    }

    const rect = rootEl.value.getBoundingClientRect();
    const x = (event.clientX - rect.left) / rect.width;
    const y = (event.clientY - rect.top) / rect.height;
    const rotateY = (x - 0.5) * props.intensity;
    const rotateX = (0.5 - y) * props.intensity;

    transformStyle.value = `perspective(1000px) rotateX(${rotateX.toFixed(2)}deg) rotateY(${rotateY.toFixed(2)}deg) translateY(-3px) scale(1.01)`;
    glareStyle.value = {
        opacity: 0.55,
        background: `radial-gradient(circle at ${(x * 100).toFixed(1)}% ${(y * 100).toFixed(1)}%, rgba(125,211,252,0.28), transparent 58%)`,
    };
};

const syncMotionPrefs = () => {
    reduceMotion.value = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    isCoarsePointer.value = window.matchMedia('(pointer: coarse)').matches;
};

onMounted(() => {
    syncMotionPrefs();
    window.matchMedia('(prefers-reduced-motion: reduce)').addEventListener?.('change', syncMotionPrefs);
    window.matchMedia('(pointer: coarse)').addEventListener?.('change', syncMotionPrefs);
});

onBeforeUnmount(() => {
    window.matchMedia('(prefers-reduced-motion: reduce)').removeEventListener?.('change', syncMotionPrefs);
    window.matchMedia('(pointer: coarse)').removeEventListener?.('change', syncMotionPrefs);
});
</script>

<template>
    <div
        ref="rootEl"
        class="dashboard-tilt relative will-change-transform"
        :style="{ transform: transformStyle, transition: canTilt ? 'transform 180ms ease-out' : 'none' }"
        @pointermove="onPointerMove"
        @pointerleave="resetTilt"
    >
        <div
            class="pointer-events-none absolute inset-0 z-10 rounded-[inherit] transition-opacity duration-200"
            :style="glareStyle"
        />
        <slot />
    </div>
</template>
