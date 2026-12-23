<script setup>
import { hideTip, percent, showTip } from './chartTip';

// 100% stacked bars: rows are [{ label, total, average, counts }], with counts
// in the order of `series` ([{ label, color }]). The average ends each bar.
const props = defineProps({
    rows: { type: Array, required: true },
    series: { type: Array, required: true },
});

const lines = (row) => [
    { value: row.average.toFixed(2), label: 'average out of 5' },
    ...props.series.map((s, i) => ({ value: percent(row.counts[i], row.total), label: `${s.label} (${row.counts[i].toLocaleString()})`, color: s.color })),
];
const describe = (row) => `${row.label}: ` + lines(row).map((l) => `${l.value} ${l.label}`).join(', ');
</script>

<template>
    <div>
        <div class="legend">
            <span v-for="s in series" :key="s.label"><i class="swatch" :style="{ background: s.color }"></i>{{ s.label }}</span>
        </div>
        <ul class="stack-list">
            <li class="stack-row stack-caption" aria-hidden="true"><span></span><span></span><span>Average</span></li>
            <li v-for="row in rows" :key="row.label" class="stack-row" tabindex="0" :aria-label="describe(row)"
                @pointermove="showTip($event, row.label, lines(row))" @pointerleave="hideTip"
                @focus="showTip($event, row.label, lines(row))" @blur="hideTip">
                <span class="stack-label">{{ row.label }}</span>
                <span class="stack-bar">
                    <template v-for="(s, i) in series" :key="s.label">
                        <span v-if="row.counts[i]" class="stack-part" :style="{ flexGrow: row.counts[i], background: s.color }"></span>
                    </template>
                </span>
                <span class="stack-value">{{ row.average.toFixed(2) }}</span>
            </li>
        </ul>
    </div>
</template>

<style scoped>
.legend { display: flex; flex-wrap: wrap; gap: 6px 16px; font-size: 0.78rem; color: #526a85; }
.swatch { display: inline-block; width: 10px; height: 10px; margin-right: 6px; border-radius: 3px; }
.stack-list { list-style: none; margin: 0; padding: 0; }
.stack-row { display: grid; grid-template-columns: minmax(90px, 32%) 1fr 52px; gap: 12px; align-items: center; padding: 7px 4px; border-radius: 6px; font-size: 0.82rem; }
.stack-row:not(.stack-caption):hover { background: #f5f9ff; }
.stack-row:focus-visible { outline: 2px solid #2f66b3; }
.stack-caption { padding-bottom: 0; font-size: 0.74rem; color: #526a85; text-align: right; }
.stack-label { color: #365272; }
.stack-bar { display: flex; gap: 2px; height: 16px; }
.stack-part { flex-basis: 0; min-width: 1px; }
.stack-part:last-child { border-radius: 0 4px 4px 0; }
.stack-value { color: #10214a; font-weight: 700; text-align: right; font-variant-numeric: tabular-nums; }
</style>
