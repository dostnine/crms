<script setup>
import { computed, onBeforeUnmount } from 'vue';
import { hideTip, tip } from './chartTip';

onBeforeUnmount(hideTip);

// Flip to the other side of the pointer near the right and top edges.
const style = computed(() => {
    const left = tip.x > window.innerWidth - 240;
    const below = tip.y < 120;
    return {
        left: `${tip.x + (left ? -14 : 14)}px`,
        top: `${tip.y + (below ? 14 : -14)}px`,
        transform: `translate(${left ? '-100%' : '0'}, ${below ? '0' : '-100%'})`,
    };
});
</script>

<template>
    <Teleport to="body">
        <div v-if="tip.open" class="chart-tip" role="status" :style="style">
            <div class="chart-tip-title">{{ tip.title }}</div>
            <div v-for="row in tip.rows" :key="row.label" class="chart-tip-row">
                <span v-if="row.color" class="chart-tip-key" :style="{ background: row.color }"></span>
                <strong>{{ row.value }}</strong>
                <span>{{ row.label }}</span>
            </div>
        </div>
    </Teleport>
</template>

<style scoped>
.chart-tip { position: fixed; z-index: 2000; pointer-events: none; max-width: 260px; padding: 9px 12px; background: #fff; border: 1px solid #d8e5f5; border-radius: 10px; box-shadow: 0 10px 26px rgba(13, 47, 84, 0.2); font-size: 0.8rem; color: #526a85; }
.chart-tip-title { margin-bottom: 3px; font-weight: 600; }
.chart-tip-row { display: flex; align-items: center; gap: 6px; }
.chart-tip-row strong { color: #10214a; font-size: 0.9rem; }
.chart-tip-key { width: 12px; height: 3px; border-radius: 2px; }
</style>
