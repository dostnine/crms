<script setup>
import { computed, ref, watch } from 'vue'

// The comments and complaints of the all-units report preview. The search and
// filters only change what is on screen: Print and Excel are made by the server
// from the full list.
const props = defineProps({
  // { text, unit, subUnit, psto, isComplaint, date }, already sorted by unit
  entries: { type: Array, default: () => [] },
});

const PAGE_SIZE = 30;

const type = ref('all');
const unit = ref('');
const search = ref('');
const show_all = ref(false);

// Each entry keeps its number within its own kind, as in the printed lists.
const numbered = computed(() => {
  const counts = { complaint: 0, comment: 0 };
  return props.entries.map((entry) => {
    const kind = entry.isComplaint ? 'complaint' : 'comment';
    const office = [entry.subUnit, entry.psto].filter((name) => name && name !== 'N/A').join(' · ');
    const unit_name = entry.unit && entry.unit !== 'N/A' ? entry.unit : 'No unit recorded';
    return { ...entry, kind, office, unit: unit_name, number: ++counts[kind] };
  });
});

const units = computed(() => [...new Set(numbered.value.map((entry) => entry.unit))]);
const term = computed(() => search.value.trim().toLowerCase());

// Everything but the type, so each tab can show how many it would list.
const matched = computed(() => numbered.value.filter((entry) =>
  (!unit.value || entry.unit === unit.value)
  && (!term.value || [entry.text, entry.unit, entry.office].some((text) => String(text).toLowerCase().includes(term.value)))
));
const countOf = (kind) => matched.value.filter((entry) => entry.kind === kind).length;
const tabs = computed(() => [
  { value: 'all', label: 'All', count: matched.value.length },
  { value: 'complaint', label: 'Complaints', count: countOf('complaint') },
  { value: 'comment', label: 'Comments', count: countOf('comment') },
]);

const visible = computed(() => matched.value.filter((entry) => type.value === 'all' || entry.kind === type.value));

// Rows under their unit. `extra` rows wait behind "Show all".
const groups = computed(() => {
  const list = new Map();
  visible.value.forEach((entry, index) => {
    if (!list.has(entry.unit)) list.set(entry.unit, { unit: entry.unit, rows: [], extra: isExtra(index) });
    list.get(entry.unit).rows.push({ ...entry, extra: isExtra(index) });
  });
  return [...list.values()];
});
const isExtra = (index) => !show_all.value && index >= PAGE_SIZE;

const is_filtered = computed(() => type.value !== 'all' || unit.value !== '' || term.value !== '');
const clearFilters = () => {
  type.value = 'all';
  unit.value = '';
  search.value = '';
};

watch([type, unit, term], () => (show_all.value = false));
// Another report may not have the selected unit. Only then is it dropped: the
// page hands over a new array on every re-render, not just for a new report.
watch(units, (names) => {
  if (unit.value && !names.includes(unit.value)) unit.value = '';
});

// Splits a text around the search term so the matching parts can be marked.
const highlight = (text) => {
  const value = String(text ?? '');
  if (!term.value) return [{ text: value, hit: false }];
  const parts = [];
  const lower = value.toLowerCase();
  let from = 0;
  for (let at = lower.indexOf(term.value); at >= 0; at = lower.indexOf(term.value, from)) {
    parts.push({ text: value.slice(from, at), hit: false }, { text: value.slice(at, at + term.value.length), hit: true });
    from = at + term.value.length;
  }
  parts.push({ text: value.slice(from), hit: false });
  return parts.filter((part) => part.text);
};
</script>

<template>
  <div class="feedback">
    <div class="feedback-toolbar">
      <div class="feedback-tabs" role="group" aria-label="Show">
        <button
          v-for="tab in tabs"
          :key="tab.value"
          type="button"
          class="feedback-tab"
          :class="[`is-${tab.value}`, { active: type === tab.value }]"
          :aria-pressed="type === tab.value"
          @click="type = tab.value"
        >
          {{ tab.label }} <span class="feedback-tab-count">{{ tab.count.toLocaleString() }}</span>
        </button>
      </div>
      <select v-if="units.length > 1" v-model="unit" class="form-select form-select-sm feedback-unit" aria-label="Unit">
        <option value="">All units</option>
        <option v-for="name in units" :key="name" :value="name">{{ name }}</option>
      </select>
      <input
        v-model="search"
        type="search"
        class="form-control form-control-sm feedback-search"
        placeholder="Search feedback..."
        aria-label="Search feedback"
        autocomplete="off"
      >
      <button v-if="is_filtered" type="button" class="btn btn-sm btn-outline-secondary" @click="clearFilters">Clear</button>
    </div>

    <table v-if="visible.length" class="feedback-table">
      <thead>
        <tr>
          <th class="col-type">Type</th>
          <th class="col-office">Sub Unit / PSTO</th>
          <th>Feedback</th>
          <th class="col-date">Date</th>
        </tr>
      </thead>
      <tbody v-for="group in groups" :key="group.unit">
        <tr class="feedback-unit-row" :class="{ 'is-extra': group.extra }">
          <th colspan="4" scope="rowgroup">
            <template v-for="(part, i) in highlight(group.unit)" :key="i"><mark v-if="part.hit">{{ part.text }}</mark><template v-else>{{ part.text }}</template></template>
            <span class="feedback-unit-count">{{ group.rows.length }}</span>
          </th>
        </tr>
        <tr v-for="entry in group.rows" :key="entry.kind + entry.number" :class="[`row-${entry.kind}`, { 'is-extra': entry.extra }]">
          <td class="col-type"><span class="feedback-badge">{{ entry.kind === 'complaint' ? 'Complaint' : 'Comment' }} {{ entry.number }}</span></td>
          <td class="col-office"><template v-for="(part, i) in highlight(entry.office)" :key="i"><mark v-if="part.hit">{{ part.text }}</mark><template v-else>{{ part.text }}</template></template></td>
          <td class="feedback-text"><template v-for="(part, i) in highlight(entry.text)" :key="i"><mark v-if="part.hit">{{ part.text }}</mark><template v-else>{{ part.text }}</template></template></td>
          <td class="col-date">{{ entry.date }}</td>
        </tr>
      </tbody>
    </table>
    <p v-else class="feedback-empty">
      {{ is_filtered ? 'No feedback matches these filters.' : 'No written feedback for this period.' }}
    </p>

    <div v-if="visible.length > PAGE_SIZE" class="feedback-more">
      <span>Showing {{ show_all ? visible.length.toLocaleString() : PAGE_SIZE }} of {{ visible.length.toLocaleString() }}</span>
      <button type="button" class="btn btn-sm btn-outline-primary" @click="show_all = !show_all">
        {{ show_all ? 'Show fewer' : 'Show all' }}
      </button>
    </div>
  </div>
</template>

<style scoped>
.feedback-toolbar {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px;
  margin: 6px 0 10px;
}
.feedback-tabs {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
  margin-right: auto;
}
.feedback-tab {
  padding: 6px 12px;
  border: 1px solid #c5d6ec;
  border-radius: 999px;
  background: #fff;
  color: #35506f;
  font-size: 13px;
  font-weight: 600;
}
.feedback-tab:hover {
  background: #eaf2ff;
}
.feedback-tab:focus-visible {
  outline: 3px solid rgba(42, 86, 143, 0.45);
  outline-offset: 1px;
}
.feedback-tab.active {
  border-color: #2a568f;
  background: #2a568f;
  color: #fff;
}
.feedback-tab.is-complaint.active {
  border-color: #b91c1c;
  background: #b91c1c;
}
.feedback-tab-count {
  margin-left: 4px;
  font-weight: 700;
}
.feedback-unit {
  width: auto;
  max-width: 260px;
}
.feedback-search {
  width: 220px;
}
.feedback-table {
  width: 100%;
  border-collapse: collapse;
  font-size: 13px;
  line-height: 1.45;
}
.feedback-table th,
.feedback-table td {
  padding: 8px 10px;
  border-bottom: 1px solid #dbe4ef;
  text-align: left;
  vertical-align: top;
}
.feedback-table thead th {
  border-bottom: 2px solid #2a568f;
  background: #e3f2fd;
  font-weight: 700;
}
.feedback-table .feedback-unit-row th {
  background: #f1f5fa;
  color: #12243a;
  font-weight: 700;
}
.feedback-unit-count {
  margin-left: 6px;
  color: #5b7088;
  font-weight: 600;
}
.col-type {
  width: 120px;
}
.col-office {
  width: 200px;
}
.col-date {
  width: 110px;
  white-space: nowrap;
}
.feedback-text {
  white-space: pre-line;
  overflow-wrap: anywhere;
}
.feedback-badge {
  display: inline-block;
  padding: 1px 8px;
  border-radius: 999px;
  background: #e3edfb;
  color: #1f4a80;
  font-size: 12px;
  font-weight: 600;
  white-space: nowrap;
}
.row-complaint .feedback-badge {
  background: #fde8e8;
  color: #b91c1c;
}
.row-complaint td:first-child {
  box-shadow: inset 3px 0 0 #dc2626;
}
.feedback mark {
  padding: 0;
  background: #ffe69c;
  color: inherit;
}
.feedback-empty {
  margin: 0;
  padding: 28px 12px;
  color: #5b7088;
  font-size: 13px;
  text-align: center;
}
.feedback-more {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 10px;
  padding: 12px 0 4px;
  color: #5b7088;
  font-size: 13px;
}

@media screen {
  .is-extra {
    display: none;
  }
}
@media screen and (max-width: 640px) {
  .feedback-unit,
  .feedback-search {
    width: 100%;
    max-width: none;
  }
  .feedback-table thead {
    display: none;
  }
  .feedback-table tr:not(.is-extra),
  .feedback-table tbody,
  .feedback-table th,
  .feedback-table td {
    display: block;
    width: auto;
  }
  .feedback-table td {
    padding: 3px 10px;
    border-bottom: 0;
  }
  .feedback-table td:empty {
    display: none;
  }
  .feedback-table tbody tr {
    padding: 6px 0;
    border-bottom: 1px solid #dbe4ef;
  }
  .row-complaint td:first-child {
    box-shadow: none;
  }
}
/* The browser's own print of this page: every row, no controls */
@media print {
  .feedback-toolbar,
  .feedback-more {
    display: none;
  }
}
</style>
