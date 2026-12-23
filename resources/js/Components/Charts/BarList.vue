<script setup>
import { computed } from 'vue';
import { hideTip, percent, showTip } from './chartTip';

// Horizontal bars, one per row: [{ label, value, muted? }]. `unit` names what
// is counted. With `share`, bars show each row's part of the whole.
const props = defineProps({
    rows: { type: Array, required: true },
    unit: { type: String, default: 'surveys' },
    share: { type: Boolean, default: false },
});

const total = computed(() => props.rows.reduce((sum, r) => sum + r.value, 0));
const longest = computed(() => (props.share ? total.value : Math.max(...props.rows.map((r) => r.value))) || 1);
const show = (event, row) => showTip(event, row.label, [
    { value: row.value.toLocaleString(), label: props.unit },
    { value: percent(row.value, total.value), label: 'of the total' },
]);
</script>

<template>
    <ul class="bar-list">
        <li v-for="row in rows" :key="row.label" class="bar-row" tabindex="0"
            :aria-label="`${row.label}: ${row.value.toLocaleString()} ${unit}, ${percent(row.value, total)}`"
            @pointermove="show($event, row)" @pointerleave="hideTip" @focus="show($event, row)" @blur="hideTip">
            <span class="bar-label">{{ row.label }}</span>
            <span class="bar-track">
                <span class="bar-fill" :class="{ muted: row.muted }" :style="{ width: `calc((100% - 58px) * ${row.value / longest})` }"></span>
                <span class="bar-value">{{ share ? percent(row.value, total) : row.value.toLocaleString() }}</span>
            </span>
        </li>
    </ul>
</template>

<style scoped>
.bar-list { list-style: none; margin: 0; padding: 0; }
.bar-row { display: grid; grid-template-columns: minmax(90px, 40%) 1fr; gap: 12px; align-items: center; padding: 5px 4px; border-radius: 6px; font-size: 0.82rem; }
.bar-row:hover { background: #f5f9ff; }
.bar-row:focus-visible { outline: 2px solid #2f66b3; }
.bar-label { color: #365272; line-height: 1.25; }
.bar-track { display: flex; align-items: center; gap: 8px; min-width: 0; }
.bar-fill { height: 16px; border-radius: 0 4px 4px 0; background: #2f66b3; transition: width 0.4s ease; }
.bar-fill.muted { background: #a3b4c8; }
.bar-value { color: #10214a; font-weight: 700; font-variant-numeric: tabular-nums; }
@media (prefers-reduced-motion: reduce) { .bar-fill { transition: none; } }
</style>
