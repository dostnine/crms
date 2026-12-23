<script setup>
import { ref } from 'vue';

// A dashboard card holding one chart, which can be switched to the same
// figures as a table.
defineProps({
    title: { type: String, required: true },
    icon: { type: String, required: true },
    subtitle: { type: String, default: '' },
    columns: { type: Array, default: () => [] },
    rows: { type: Array, default: () => [] },
    empty: { type: Boolean, default: false },
});

const asTable = ref(false);
</script>

<template>
    <article class="chart-panel">
        <header class="chart-head">
            <h3 class="chart-title"><i :class="icon" class="me-2"></i>{{ title }}</h3>
            <button v-if="!empty" type="button" class="chart-toggle" :aria-pressed="asTable" :aria-label="`Show ${title} as a table`" @click="asTable = !asTable">
                <i :class="asTable ? 'ri-bar-chart-2-line' : 'ri-table-line'" class="me-1"></i>{{ asTable ? 'Chart' : 'Table' }}
            </button>
        </header>
        <div class="chart-body">
            <p v-if="subtitle && !empty" class="chart-subtitle">{{ subtitle }}</p>
            <p v-if="empty" class="chart-empty">No responses in this period.</p>
            <div v-else-if="asTable" class="chart-table-wrap" tabindex="0">
                <table class="chart-table">
                    <thead><tr><th v-for="c in columns" :key="c" scope="col">{{ c }}</th></tr></thead>
                    <tbody>
                        <tr v-for="(row, i) in rows" :key="i"><td v-for="(cell, j) in row" :key="j">{{ cell }}</td></tr>
                    </tbody>
                </table>
            </div>
            <slot v-else />
        </div>
    </article>
</template>

<style scoped>
.chart-panel { height: 100%; display: flex; flex-direction: column; border: 1px solid #e2ecfa; border-radius: 18px; overflow: hidden; background: #fff; box-shadow: 0 10px 28px rgba(13, 47, 84, 0.08); }
.chart-head { display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 12px 18px; background: linear-gradient(90deg, #10214a, #123a6b); }
.chart-title { margin: 0; color: #fff; font-size: 0.95rem; font-weight: 700; }
.chart-toggle { flex-shrink: 0; padding: 3px 11px; font-size: 0.75rem; font-weight: 600; color: #d6e6fb; background: rgba(125, 211, 252, 0.12); border: 1px solid rgba(125, 211, 252, 0.3); border-radius: 999px; }
.chart-toggle:hover { background: rgba(125, 211, 252, 0.25); color: #fff; }
.chart-toggle:focus-visible { outline: 2px solid #7dd3fc; outline-offset: 2px; }
.chart-body { flex: 1; padding: 16px 18px 18px; }
.chart-subtitle { margin: 0 0 14px; font-size: 0.82rem; color: #526a85; }
.chart-empty { margin: 0; padding: 48px 0; text-align: center; font-size: 0.88rem; color: #526a85; }
.chart-table-wrap { max-height: 340px; overflow: auto; }
.chart-table { width: 100%; font-size: 0.82rem; color: #365272; font-variant-numeric: tabular-nums; }
.chart-table th { position: sticky; top: 0; background: #f1f6fc; color: #10214a; }
.chart-table th, .chart-table td { padding: 6px 10px; border-bottom: 1px solid #e6eef8; text-align: left; }
</style>
