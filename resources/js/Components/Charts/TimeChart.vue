<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { hideTip, showTip } from './chartTip';

// One measure over time or along a scale, as a line or as columns.
// points: [{ label, value (null = no data), note? }].
const props = defineProps({
    points: { type: Array, required: true },
    type: { type: String, default: 'line' },
    unit: { type: String, required: true },
    decimals: { type: Number, default: 0 },
    // Start the axis just under the lowest value instead of at zero. Lines only.
    zoom: { type: Boolean, default: false },
    ceiling: { type: Number, default: null },
    height: { type: Number, default: 240 },
    description: { type: String, required: true },
});

const PAD = { top: 22, right: 22, bottom: 28, left: 46 };

const root = ref(null);
const width = ref(600);
const active = ref(null);
let observer;
onMounted(() => {
    observer = new ResizeObserver(([entry]) => { width.value = Math.max(entry.contentRect.width, 220); });
    observer.observe(root.value);
});
onBeforeUnmount(() => observer?.disconnect());

const fmt = (v) => v.toLocaleString(undefined, { minimumFractionDigits: props.decimals, maximumFractionDigits: props.decimals });

// Round tick values that enclose the data.
const ticks = computed(() => {
    const values = props.points.map((p) => p.value).filter((v) => v !== null);
    const high = props.ceiling ?? Math.max(...values, 1);
    const low = props.zoom ? Math.min(...values, high) : 0;
    const smallest = props.decimals ? 0.05 : 1;
    const raw = Math.max((high - low) / 4, smallest);
    const power = 10 ** Math.floor(Math.log10(raw) + 1e-9);
    const step = [1, 2, 5, 10].map((m) => m * power).find((s) => s >= raw - 1e-9);
    const count = Math.max(Math.ceil((high - low) / step - 1e-9), 1);
    // Zoomed axes hang from the ceiling, so a perfect score is the top line.
    const base = props.zoom ? high - count * step : 0;
    return Array.from({ length: count + 1 }, (_, i) => +(base + i * step).toFixed(2));
});

const plotWidth = computed(() => width.value - PAD.left - PAD.right);
const slot = computed(() => plotWidth.value / props.points.length);
const x = (i) => PAD.left + slot.value * (i + 0.5);
const y = (v) => {
    const low = ticks.value[0];
    const high = ticks.value[ticks.value.length - 1];
    return PAD.top + (1 - (v - low) / (high - low)) * (props.height - PAD.top - PAD.bottom);
};
const baseline = props.height - PAD.bottom;

// Unbroken runs of data; a step without data interrupts the line.
const runs = computed(() => {
    const list = [];
    let run = null;
    props.points.forEach((p, i) => {
        if (p.value === null) { run = null; return; }
        if (!run) list.push((run = []));
        run.push([x(i), y(p.value)]);
    });
    return list;
});
const line = (run) => run.map(([a, b], i) => `${i ? 'L' : 'M'}${a},${b}`).join('');
const area = (run) => `${line(run)}L${run[run.length - 1][0]},${baseline}L${run[0][0]},${baseline}Z`;

const barWidth = computed(() => Math.max(Math.min(slot.value - 2, 24), 1));
const column = (i, v) => {
    const w = barWidth.value;
    const h = baseline - y(v);
    const r = Math.min(4, h, w / 2);
    return `M${x(i) - w / 2},${baseline}v${-(h - r)}q0,${-r} ${r},${-r}h${w - 2 * r}q${r},0 ${r},${r}v${h - r}Z`;
};

// As many x labels as fit side by side.
const labelEvery = computed(() => {
    const longest = Math.max(...props.points.map((p) => p.label.length));
    return Math.ceil((longest * 7 + 12) / slot.value);
});

// Only the highest column, or the latest point of a line, is labelled.
const labelled = computed(() => {
    const values = props.points.map((p) => p.value);
    if (props.type === 'column') {
        const max = Math.max(...values);
        return max > 0 ? values.indexOf(max) : -1;
    }
    return values.findLastIndex((v) => v !== null);
});

const pick = (i, event) => {
    active.value = i;
    const p = props.points[i];
    showTip(event, p.note ? `${p.label} (${p.note})` : p.label, [
        p.value === null ? { value: 'No data', label: '' } : { value: fmt(p.value), label: props.unit },
    ]);
};
const onPointer = (event) => {
    const at = event.clientX - event.currentTarget.getBoundingClientRect().left - PAD.left;
    pick(Math.min(Math.max(Math.floor(at / slot.value), 0), props.points.length - 1), event);
};
const last = () => props.points.length - 1;
// Built by hand: the tooltip should sit at the picked point, not mid-chart.
const pickAt = (i, el) => {
    const box = el.getBoundingClientRect();
    pick(i, { clientX: box.left + x(i), clientY: box.top + y(props.points[i].value ?? ticks.value[0]) });
};
const onKey = (event) => {
    const now = Math.min(active.value ?? last(), last());
    const next = { ArrowLeft: Math.max(now - 1, 0), ArrowRight: Math.min(now + 1, last()), Home: 0, End: last() }[event.key];
    if (next === undefined) return;
    event.preventDefault();
    pickAt(next, event.currentTarget);
};
const clear = () => { active.value = null; hideTip(); };
</script>

<template>
    <div ref="root" class="time-chart">
        <svg :width="width" :height="height" role="img" :aria-label="description" tabindex="0"
            @pointermove="onPointer" @pointerleave="clear" @focus="$event.currentTarget.matches(':focus-visible') && pickAt(last(), $event.currentTarget)" @blur="clear" @keydown="onKey">
            <g v-for="t in ticks" :key="t">
                <line :x1="PAD.left" :x2="width - PAD.right" :y1="y(t)" :y2="y(t)" :class="t === ticks[0] ? 'axis' : 'grid'" />
                <text :x="PAD.left - 8" :y="y(t) + 4" text-anchor="end" class="tick">{{ fmt(t) }}</text>
            </g>

            <template v-if="type === 'column'">
                <template v-for="(p, i) in points" :key="i">
                    <path v-if="p.value" :d="column(i, p.value)" class="mark" :class="{ dim: active !== null && active !== i }" />
                </template>
            </template>
            <template v-else>
                <line v-if="active !== null && points[active]" :x1="x(active)" :x2="x(active)" :y1="PAD.top" :y2="baseline" class="crosshair" />
                <g v-for="(run, r) in runs" :key="r">
                    <path v-if="!zoom" :d="area(run)" class="area" />
                    <path :d="line(run)" class="line" />
                    <circle v-if="run.length === 1" :cx="run[0][0]" :cy="run[0][1]" r="4" class="dot" />
                </g>
                <template v-for="i in new Set([labelled, active])" :key="`dot-${i}`">
                    <circle v-if="points[i] && points[i].value !== null" :cx="x(i)" :cy="y(points[i].value)" r="5" class="dot" />
                </template>
            </template>

            <text v-if="points[labelled]" :x="x(labelled)" :y="y(points[labelled].value) - 9" text-anchor="middle" class="value">{{ fmt(points[labelled].value) }}</text>

            <template v-for="(p, i) in points" :key="`x-${i}`">
                <text v-if="(points.length - 1 - i) % labelEvery === 0" :x="x(i)" :y="height - 8" text-anchor="middle" class="tick">{{ p.label }}</text>
            </template>
        </svg>
    </div>
</template>

<style scoped>
.time-chart { min-width: 0; overflow: hidden; }
svg { display: block; border-radius: 6px; }
svg:focus { outline: none; }
svg:focus-visible { outline: 2px solid #2f66b3; outline-offset: -2px; }
.grid { stroke: #e6eef8; }
.axis { stroke: #b8c7d9; }
.crosshair { stroke: #8ba1ba; }
.tick { font-size: 11px; fill: #526a85; font-variant-numeric: tabular-nums; }
.value { font-size: 12px; font-weight: 700; fill: #10214a; paint-order: stroke; stroke: #fff; stroke-width: 3px; }
.mark { fill: #2f66b3; transition: opacity 0.15s ease; }
.mark.dim { opacity: 0.55; }
.line { fill: none; stroke: #2f66b3; stroke-width: 2; stroke-linejoin: round; stroke-linecap: round; }
.area { fill: #2f66b3; opacity: 0.1; }
.dot { fill: #2f66b3; stroke: #fff; stroke-width: 2; }
</style>
