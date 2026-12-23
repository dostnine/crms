<script setup>
import AppLayout from '@/Layouts/AppLayout.vue';
import DashboardCharts from '@/Components/Charts/DashboardCharts.vue';
import { Link, router } from '@inertiajs/vue3';
import { computed, reactive, ref, watch, onMounted, onUnmounted } from 'vue';

const props = defineProps({
    stats: { type: Object, default: () => ({}) },
    module_counts: { type: Object, default: () => ({}) },
    distribution: { type: Object, default: () => ({}) },
    charts: { type: Object, required: true },
    filters: {
        type: Object,
        default: () => ({ rating_filter: 'all', date_filter: 'all' }),
    },
    available_years: { type: Array, default: () => [] },
});

const ratingFilters = [
    { value: 'all', label: 'All Ratings', icon: 'ri-bar-chart-line' },
    { value: 'positive', label: 'Positive (4-5)', icon: 'ri-emotion-happy-line' },
    { value: 'neutral', label: 'Neutral (3)', icon: 'ri-emotion-normal-line' },
    { value: 'negative', label: 'Negative (1-2)', icon: 'ri-emotion-unhappy-line' },
];

// Mirrors the report builder: the period type is the top-level choice, and
// picking one reveals its selector defaulted to the current period.
const dateFilters = [
    { value: 'all', label: 'All Time' },
    { value: 'today', label: 'Today' },
    { value: 'week', label: 'This Week' },
    { value: 'month', label: 'By Month' },
    { value: 'quarter', label: 'By Quarter' },
    { value: 'year', label: 'By Year' },
    { value: 'range', label: 'Date Range', icon: 'ri-calendar-2-line' },
];

const monthOptions = [
    'January', 'February', 'March', 'April', 'May', 'June',
    'July', 'August', 'September', 'October', 'November', 'December',
].map((label, i) => ({ value: i + 1, label }));

const quarterOptions = [
    { value: 1, label: 'Q1 (Jan-Mar)' },
    { value: 2, label: 'Q2 (Apr-Jun)' },
    { value: 3, label: 'Q3 (Jul-Sep)' },
    { value: 4, label: 'Q4 (Oct-Dec)' },
];

const currentRatingFilter = computed(() => props.filters.rating_filter || 'all');
const currentDateFilter = computed(() => props.filters.date_filter || 'all');

// Which extra selector (if any) the chosen period needs.
const needsMonth = computed(() => currentDateFilter.value === 'month');
const needsQuarter = computed(() => currentDateFilter.value === 'quarter');
const needsYear = computed(() => ['month', 'quarter', 'year'].includes(currentDateFilter.value));
const needsRange = computed(() => currentDateFilter.value === 'range');

const now = new Date();

// Seeded from whatever the server resolved, so the pickers keep their values
// across reloads and default to the current period on first use.
const period = reactive({
    year: props.filters.year || now.getFullYear(),
    month: props.filters.month || now.getMonth() + 1,
    quarter: props.filters.quarter || Math.floor(now.getMonth() / 3) + 1,
    date_from: props.filters.date_from || '',
    date_to: props.filters.date_to || '',
});

const today = now.toLocaleDateString(undefined, {
    weekday: 'long', year: 'numeric', month: 'long', day: 'numeric',
});

const buildFilterUrl = (ratingFilter, dateFilter) => {
    const params = new URLSearchParams();
    if (ratingFilter !== 'all') params.set('rating_filter', ratingFilter);
    if (dateFilter !== 'all') params.set('date_filter', dateFilter);

    if (dateFilter === 'range') {
        if (period.date_from) params.set('date_from', period.date_from);
        if (period.date_to) params.set('date_to', period.date_to);
    } else if (['month', 'quarter', 'year'].includes(dateFilter)) {
        params.set('year', period.year);
        if (dateFilter === 'month') params.set('month', period.month);
        if (dateFilter === 'quarter') params.set('quarter', period.quarter);
    }

    const query = params.toString();
    return query ? `?${query}` : '/dashboard';
};

const reload = () => {
    router.get(buildFilterUrl(currentRatingFilter.value, currentDateFilter.value), {}, {
        preserveState: true,
        preserveScroll: true,
    });
};

// Dropdowns reload straight away; a date range waits for Apply since it needs
// both ends before it means anything.
const onPeriodChange = () => {
    if (!needsRange.value) reload();
};

const rangeReversed = computed(() => Boolean(period.date_from && period.date_to && period.date_from > period.date_to));
const canApplyRange = computed(() => Boolean(period.date_from || period.date_to) && !rangeReversed.value);

// Previous / next buttons beside the dropdowns. They stay within the years on
// offer and stop at the current period. `per` is how many periods a year has.
const stepTarget = (direction) => {
    const years = props.available_years;
    if (currentDateFilter.value === 'year') {
        // Years without data are not on the list, so step along the list itself.
        const sorted = [...years].sort((a, b) => a - b);
        const year = sorted[sorted.indexOf(period.year) + direction];
        return sorted.includes(period.year) && year <= now.getFullYear() ? { year } : null;
    }
    const field = currentDateFilter.value;
    const per = field === 'month' ? 12 : 4;
    const current = now.getFullYear() * per + Math.floor(now.getMonth() / (12 / per));
    const target = period.year * per + period[field] - 1 + direction;
    const year = Math.floor(target / per);
    return years.includes(year) && target <= current ? { year, [field]: (target % per) + 1 } : null;
};
const previousPeriod = computed(() => (needsYear.value ? stepTarget(-1) : null));
const nextPeriod = computed(() => (needsYear.value ? stepTarget(1) : null));
const goToPeriod = (target) => {
    if (!target) return;
    Object.assign(period, target);
    reload();
};

// What is filtered right now, each with the link that removes only that one.
const activeFilters = computed(() => {
    const list = [];
    const label = props.filters.period_label;
    if (currentDateFilter.value !== 'all' && label && label !== 'All Time') {
        list.push({ key: 'period', label, href: buildFilterUrl(currentRatingFilter.value, 'all') });
    }
    if (currentRatingFilter.value !== 'all') {
        const option = ratingFilters.find((r) => r.value === currentRatingFilter.value);
        list.push({ key: 'rating', label: option?.label, href: buildFilterUrl('all', currentDateFilter.value) });
    }
    return list;
});

// Shown while new figures are on their way.
const loading = ref(false);
const stopListening = [
    router.on('start', () => (loading.value = true)),
    router.on('finish', () => (loading.value = false)),
];
onUnmounted(() => stopListening.forEach((stop) => stop()));

const distributionStops = computed(() => {
    const vs = Number(props.distribution?.very_satisfied?.pct || 0);
    const s = Number(props.distribution?.satisfied?.pct || 0);
    const n = Number(props.distribution?.neutral?.pct || 0);
    const d = Number(props.distribution?.dissatisfied?.pct || 0);
    return {
        stop1: vs.toFixed(2),
        stop2: (vs + s).toFixed(2),
        stop3: (vs + s + n).toFixed(2),
        stop4: (vs + s + n + d).toFixed(2),
    };
});

// Every card reflects the selected period. "Active Users" and "Pending
// Reviews" were dropped: the first is a system-wide count that ignored the
// filter entirely, and the second was always 0 for this data.
const quickStats = computed(() => [
    { label: 'Total Surveys', key: 'total_surveys', icon: 'ri-survey-line', tone: 'blue', suffix: '', value: props.stats?.total_surveys ?? 0 },
    { label: 'Respondents', key: 'total_respondents', icon: 'ri-group-line', tone: 'teal', suffix: '', value: props.stats?.total_respondents ?? 0 },
    { label: 'Total Ratings', key: 'total_ratings', icon: 'ri-list-check-2', tone: 'indigo', suffix: '', value: props.stats?.total_ratings ?? 0 },
    { label: 'Satisfaction Rate', key: 'satisfaction_rate', icon: 'ri-star-smile-line', tone: 'green', suffix: '%', value: props.stats?.satisfaction_rate ?? 0 },
    { label: 'Average Rating', key: 'average_rating', icon: 'ri-speed-up-line', tone: 'amber', suffix: ' / 5', decimals: 2, value: props.stats?.average_rating ?? 0 },
]);

const filteredRatings = computed(() => {
    const total = props.stats?.filtered_total_ratings ?? 0;
    const pct = (v) => (total > 0 ? Math.round((v / total) * 100) : 0);
    return [
        { label: 'Very Satisfied', key: 'filtered_very_satisfied', icon: 'ri-emotion-happy-line', color: '#16a34a', value: props.stats?.filtered_very_satisfied ?? 0, pct: pct(props.stats?.filtered_very_satisfied ?? 0) },
        { label: 'Satisfied', key: 'filtered_satisfied', icon: 'ri-emotion-normal-line', color: '#2f66b3', value: props.stats?.filtered_satisfied ?? 0, pct: pct(props.stats?.filtered_satisfied ?? 0) },
        { label: 'Neutral', key: 'filtered_neutral', icon: 'ri-emotion-normal-line', color: '#d99a2b', value: props.stats?.filtered_neutral ?? 0, pct: pct(props.stats?.filtered_neutral ?? 0) },
        { label: 'Dissatisfied', key: 'filtered_dissatisfied', icon: 'ri-emotion-unhappy-line', color: '#e05260', value: props.stats?.filtered_dissatisfied ?? 0, pct: pct(props.stats?.filtered_dissatisfied ?? 0) },
    ];
});

const modules = [
    { title: 'User Accounts', description: 'Manage user accounts and permissions', href: '/accounts', icon: 'ri-user-settings-line', badgeKey: 'users', badgeSuffix: 'Users', tone: 'blue' },
    { title: 'Service Units', description: 'Configure service units and departments', href: '/service_units', icon: 'ri-building-line', badgeKey: 'units', badgeSuffix: 'Units', tone: 'green' },
    { title: 'Regions', description: 'Manage regional offices and locations', href: '/regions', icon: 'ri-map-pin-line', badgeKey: 'regions', badgeSuffix: 'Regions', tone: 'cyan' },
    { title: 'PSTOs', description: 'Handle PSTO configurations and operations', href: '/pstos', icon: 'ri-store-2-line', badgeKey: 'pstos', badgeSuffix: 'PSTOs', tone: 'coral' },
];

// Count-up animation for headline numbers.
const displays = reactive({});
quickStats.value.forEach((s) => (displays[s.key] = 0));
displays.mix_total = 0;

const prefersReducedMotion =
    typeof window !== 'undefined' && window.matchMedia &&
    window.matchMedia('(prefers-reduced-motion: reduce)').matches;

const countRuns = {};

function countUp(key, to, duration = 1100) {
    to = Number(to) || 0;
    // A newer count replaces one that is still running.
    const run = (countRuns[key] = (countRuns[key] ?? 0) + 1);
    const from = displays[key] ?? 0;
    if (prefersReducedMotion || to === from) { displays[key] = to; return; }
    const start = performance.now();
    const tick = (now) => {
        if (countRuns[key] !== run) return;
        const p = Math.min(Math.max((now - start) / duration, 0), 1);
        const eased = 1 - Math.pow(1 - p, 3);
        displays[key] = from + (to - from) * eased;
        if (p < 1) requestAnimationFrame(tick);
        else displays[key] = to;
    };
    requestAnimationFrame(tick);
}

const fmt = (stat) => {
    const v = displays[stat.key] ?? 0;
    if (stat.suffix === '%') return v.toFixed(1);
    // Average Rating is a decimal score -- rounding it to a whole number
    // would show 4.75 as "5".
    if (stat.decimals) return v.toFixed(stat.decimals);
    return Math.round(v).toLocaleString();
};

const countAll = (duration) => {
    quickStats.value.forEach((s) => countUp(s.key, s.value, duration));
    countUp('mix_total', props.distribution?.total_ratings ?? 0, duration);
};

onMounted(() => countAll());
// Changing a filter keeps this page open, so the cards must follow the new
// figures; otherwise they go on showing the previous period.
watch(() => [props.stats, props.distribution], () => countAll(500));
</script>

<template>
    <AppLayout title="Dashboard">
        <template #header>
            <div class="page-heading">
                <h2 class="page-heading-title">Dashboard</h2>
                <p class="page-heading-subtitle mb-0">System snapshot and quick access to core modules.</p>
            </div>
        </template>

        <div class="dashboard-page py-4">
            <div class="container-fluid px-3 px-md-4" style="max-width: 1440px;">
                <!-- Hero -->
                <section class="hero-card mb-4">
                    <div class="hero-glow"></div>
                    <div class="hero-content">
                        <div class="hero-copy">
                            <p class="hero-kicker mb-2"><i class="ri-sparkling-2-line me-1"></i>DOST · CRMS CSF</p>
                            <h1 class="hero-title mb-1">Welcome back<template v-if="$page.props.auth.user.name">, {{ $page.props.auth.user.name }}</template></h1>
                            <p class="hero-text mb-0">{{ today }} — track activity, monitor satisfaction, and open modules quickly.</p>
                        </div>
                        <div class="hero-icon"><i class="ri-dashboard-3-line"></i></div>
                    </div>
                </section>

                <!-- Quick stats -->
                <section class="mb-4">
                    <div class="row g-3">
                        <div v-for="item in quickStats" :key="item.key" class="col-12 col-sm-6 col-lg-4 col-xl">
                            <article class="stat-card" :class="'tone-' + item.tone">
                                <span class="stat-accent"></span>
                                <div class="stat-icon-chip"><i :class="item.icon"></i></div>
                                <div class="stat-main">
                                    <p class="stat-label mb-1">{{ item.label }}</p>
                                    <h3 class="stat-value mb-0">{{ fmt(item) }}{{ item.suffix }}</h3>
                                </div>
                            </article>
                        </div>
                    </div>
                </section>

                <!-- Filters -->
                <section class="filter-section mb-4">
                    <div class="filter-card" :aria-busy="loading">
                        <div class="filter-header">
                            <h3 class="filter-title"><i class="ri-filter-3-line me-2"></i>Filter Data</h3>
                            <span v-if="loading" class="filter-loading" role="status"><span class="spinner-border spinner-border-sm me-2" aria-hidden="true"></span>Updating...</span>
                            <span v-else-if="activeFilters.length" class="filter-badge"><i class="ri-check-line me-1"></i>{{ activeFilters.length }} active</span>
                        </div>
                        <div class="filter-body">
                            <div class="filter-row">
                                <span id="filter-period-label" class="filter-label">Time Period</span>
                                <div class="filter-controls">
                                    <div class="filter-buttons" role="group" aria-labelledby="filter-period-label">
                                        <Link
                                            v-for="option in dateFilters"
                                            :key="option.value"
                                            :href="buildFilterUrl(currentRatingFilter, option.value)"
                                            preserve-state
                                            preserve-scroll
                                            class="filter-btn"
                                            :class="{ active: currentDateFilter === option.value }"
                                            :aria-current="currentDateFilter === option.value ? 'true' : null"
                                        ><i v-if="option.icon" :class="option.icon" class="me-1"></i>{{ option.label }}</Link>
                                    </div>

                                    <!-- Which month, quarter or year -->
                                    <div v-if="needsYear" class="period-picker">
                                        <button type="button" class="step-btn" :disabled="!previousPeriod || loading" :aria-label="`Previous ${currentDateFilter}`" :title="`Previous ${currentDateFilter}`" @click="goToPeriod(previousPeriod)">
                                            <i class="ri-arrow-left-s-line"></i>
                                        </button>
                                        <select v-if="needsMonth" v-model.number="period.month" class="form-select form-select-sm" aria-label="Month" @change="onPeriodChange">
                                            <option v-for="m in monthOptions" :key="m.value" :value="m.value">{{ m.label }}</option>
                                        </select>
                                        <select v-if="needsQuarter" v-model.number="period.quarter" class="form-select form-select-sm" aria-label="Quarter" @change="onPeriodChange">
                                            <option v-for="q in quarterOptions" :key="q.value" :value="q.value">{{ q.label }}</option>
                                        </select>
                                        <select v-model.number="period.year" class="form-select form-select-sm" aria-label="Year" @change="onPeriodChange">
                                            <option v-for="y in props.available_years" :key="y" :value="y">{{ y }}</option>
                                        </select>
                                        <button type="button" class="step-btn" :disabled="!nextPeriod || loading" :aria-label="`Next ${currentDateFilter}`" :title="`Next ${currentDateFilter}`" @click="goToPeriod(nextPeriod)">
                                            <i class="ri-arrow-right-s-line"></i>
                                        </button>
                                    </div>

                                    <!-- From / To -->
                                    <form v-if="needsRange" class="period-picker" @submit.prevent="canApplyRange && reload()">
                                        <label class="range-field">From <input v-model="period.date_from" type="date" class="form-control form-control-sm"></label>
                                        <label class="range-field">To <input v-model="period.date_to" type="date" class="form-control form-control-sm"></label>
                                        <button type="submit" class="btn btn-primary btn-sm range-apply" :disabled="!canApplyRange || loading">Apply</button>
                                        <p v-if="rangeReversed" class="range-hint range-error mb-0">The From date is after the To date.</p>
                                        <p v-else-if="!canApplyRange" class="range-hint mb-0">Pick a From date, a To date, or both.</p>
                                    </form>
                                </div>
                            </div>

                            <div class="filter-row">
                                <span id="filter-rating-label" class="filter-label">Rating Type</span>
                                <div class="filter-buttons" role="group" aria-labelledby="filter-rating-label">
                                    <Link
                                        v-for="option in ratingFilters"
                                        :key="option.value"
                                        :href="buildFilterUrl(option.value, currentDateFilter)"
                                        preserve-state
                                        preserve-scroll
                                        class="filter-btn"
                                        :class="[`btn-${option.value}`, { active: currentRatingFilter === option.value }]"
                                        :aria-current="currentRatingFilter === option.value ? 'true' : null"
                                    ><i :class="option.icon" class="me-1"></i>{{ option.label }}</Link>
                                </div>
                            </div>
                        </div>

                        <div class="filter-summary" :class="{ 'is-loading': loading }">
                            <span class="summary-text" aria-live="polite">
                                Showing <strong>{{ (props.stats?.filtered_total_respondents ?? 0).toLocaleString() }}</strong> respondents
                                and <strong>{{ (props.stats?.filtered_total_ratings ?? 0).toLocaleString() }}</strong> ratings
                            </span>
                            <span v-if="!activeFilters.length" class="summary-text">for all time</span>
                            <Link v-for="filter in activeFilters" :key="filter.key" :href="filter.href" preserve-state preserve-scroll class="filter-chip" :aria-label="`Remove filter: ${filter.label}`">
                                {{ filter.label }}<i class="ri-close-line ms-1"></i>
                            </Link>
                            <Link v-if="activeFilters.length > 1" :href="buildFilterUrl('all', 'all')" preserve-state preserve-scroll class="clear-filter">Clear all</Link>
                        </div>
                    </div>
                </section>

                <DashboardCharts :charts="props.charts" :period-label="props.filters.period_label" />

                <!-- Modules + Satisfaction mix -->
                <section class="row g-3 g-lg-4">
                    <div class="col-12 col-lg-8">
                        <div class="panel-card h-100">
                            <div class="panel-head"><h3 class="panel-title mb-0"><i class="ri-apps-2-line me-2"></i>Management Modules</h3></div>
                            <div class="panel-body">
                                <div class="row g-3">
                                    <div v-for="module in modules" :key="module.href" class="col-12 col-sm-6">
                                        <Link :href="module.href" class="module-link">
                                            <article class="module-tile" :class="'tone-' + module.tone">
                                                <div class="module-icon"><i :class="module.icon"></i></div>
                                                <div class="module-main">
                                                    <h4 class="module-title mb-1">{{ module.title }}</h4>
                                                    <p class="module-desc mb-2">{{ module.description }}</p>
                                                    <span class="module-badge">{{ props.module_counts?.[module.badgeKey] ?? 0 }} {{ module.badgeSuffix }}</span>
                                                </div>
                                                <i class="ri-arrow-right-up-line module-arrow"></i>
                                            </article>
                                        </Link>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="col-12 col-lg-4">
                        <div class="panel-card h-100">
                            <div class="panel-head"><h3 class="panel-title mb-0"><i class="ri-pie-chart-2-line me-2"></i>Satisfaction Mix</h3></div>
                            <div class="panel-body">
                                <div class="mix-wrap mb-3">
                                    <div class="mix-pie" :style="{ background: `conic-gradient(#16a34a 0% ${distributionStops.stop1}%, #2f66b3 ${distributionStops.stop1}% ${distributionStops.stop2}%, #d99a2b ${distributionStops.stop2}% ${distributionStops.stop3}%, #e05260 ${distributionStops.stop3}% ${distributionStops.stop4}%, #c3d0df ${distributionStops.stop4}% 100%)` }"></div>
                                    <div class="mix-center">
                                        <div class="mix-total">{{ Math.round(displays.mix_total).toLocaleString() }}</div>
                                        <div class="mix-caption">Total Ratings</div>
                                    </div>
                                </div>
                                <div class="mix-list">
                                    <div class="mix-item"><span class="mix-left"><span class="dot dot-vs"></span>Very Satisfied</span> <strong>{{ props.distribution?.very_satisfied?.pct ?? 0 }}%</strong></div>
                                    <div class="mix-item"><span class="mix-left"><span class="dot dot-s"></span>Satisfied</span> <strong>{{ props.distribution?.satisfied?.pct ?? 0 }}%</strong></div>
                                    <div class="mix-item"><span class="mix-left"><span class="dot dot-n"></span>Neutral</span> <strong>{{ props.distribution?.neutral?.pct ?? 0 }}%</strong></div>
                                    <div class="mix-item"><span class="mix-left"><span class="dot dot-d"></span>Dissatisfied</span> <strong>{{ props.distribution?.dissatisfied?.pct ?? 0 }}%</strong></div>
                                    <div class="mix-item"><span class="mix-left"><span class="dot dot-na"></span>N/A</span> <strong>{{ props.distribution?.not_applicable?.pct ?? 0 }}%</strong></div>
                                </div>
                            </div>
                        </div>
                    </div>
                </section>

                <!-- Filtered breakdown -->
                <section v-if="currentRatingFilter !== 'all'" class="mt-4">
                    <div class="panel-card">
                        <div class="panel-head"><h3 class="panel-title mb-0"><i class="ri-bar-chart-grouped-line me-2"></i>Filtered Rating Breakdown</h3></div>
                        <div class="panel-body">
                            <div class="row g-3">
                                <div v-for="rating in filteredRatings" :key="rating.key" class="col-6 col-md-3">
                                    <div class="rating-card" :style="{ borderLeftColor: rating.color }">
                                        <div class="rating-icon" :style="{ backgroundColor: rating.color + '20', color: rating.color }"><i :class="rating.icon"></i></div>
                                        <div class="rating-info">
                                            <p class="rating-label mb-0">{{ rating.label }}</p>
                                            <h4 class="rating-value mb-0">{{ rating.value }} <span class="rating-pct">({{ rating.pct }}%)</span></h4>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </section>
            </div>
        </div>
    </AppLayout>
</template>

<style scoped>
.dashboard-page { background: linear-gradient(180deg, #f4f8ff 0%, #eef3fb 100%); min-height: 100vh; }
.page-heading-title { margin: 0; color: #0d2f54; font-size: 1.25rem; font-weight: 800; }
.page-heading-subtitle { color: #5b7088; font-size: 0.9rem; }

/* Hero */
.hero-card {
    position: relative;
    overflow: hidden;
    border-radius: 20px;
    background: linear-gradient(120deg, #10214a 0%, #123a6b 55%, #0d2f54 100%);
    box-shadow: 0 18px 40px rgba(13, 47, 84, 0.28);
}
.hero-glow {
    position: absolute;
    top: -60%;
    right: -10%;
    width: 460px;
    height: 460px;
    background: radial-gradient(circle, rgba(56, 189, 248, 0.35) 0%, rgba(56, 189, 248, 0) 65%);
    pointer-events: none;
}
.hero-content { position: relative; padding: 26px 28px; display: flex; justify-content: space-between; align-items: center; gap: 16px; }
.hero-kicker { font-size: 0.76rem; letter-spacing: 1.5px; text-transform: uppercase; color: #7dd3fc; font-weight: 700; }
.hero-title { font-size: 1.6rem; color: #fff; font-weight: 800; letter-spacing: -0.3px; }
.hero-text { color: #b7c6e6; font-size: 0.92rem; }
.hero-icon {
    flex-shrink: 0;
    width: 68px;
    height: 68px;
    border-radius: 18px;
    display: flex;
    align-items: center;
    justify-content: center;
    background: rgba(125, 211, 252, 0.14);
    border: 1px solid rgba(125, 211, 252, 0.25);
}
.hero-icon i { font-size: 2rem; color: #7dd3fc; }

/* Stat cards */
.stat-card {
    height: 100%;
    position: relative;
    overflow: hidden;
    display: flex;
    align-items: center;
    gap: 14px;
    border: 1px solid #e2ecfa;
    background: #fff;
    border-radius: 16px;
    padding: 18px 18px;
    box-shadow: 0 6px 18px rgba(13, 47, 84, 0.07);
    transition: transform 0.25s ease, box-shadow 0.25s ease;
}
.stat-card:hover { transform: translateY(-4px); box-shadow: 0 14px 30px rgba(13, 47, 84, 0.14); }
.stat-accent { position: absolute; top: 0; left: 0; right: 0; height: 4px; }
.stat-icon-chip {
    flex-shrink: 0;
    width: 50px;
    height: 50px;
    border-radius: 14px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1.5rem;
    color: #fff;
}
.stat-label { font-size: 0.78rem; color: #64789a; font-weight: 700; text-transform: uppercase; letter-spacing: 0.4px; }
.stat-value { font-size: 1.7rem; color: #0d2f54; font-weight: 800; line-height: 1; white-space: nowrap; }
/* Five cards beside the open side menu on a laptop screen. */
@media (min-width: 1200px) and (max-width: 1599px) {
    .stat-card { gap: 10px; padding: 16px 12px; }
    .stat-icon-chip { width: 42px; height: 42px; font-size: 1.25rem; }
    .stat-label { font-size: 0.72rem; letter-spacing: 0; }
    .stat-value { font-size: 1.4rem; }
}

.tone-blue .stat-accent { background: linear-gradient(90deg, #38bdf8, #2f66b3); }
.tone-blue .stat-icon-chip { background: linear-gradient(135deg, #38bdf8, #2f66b3); }
.tone-teal .stat-accent { background: linear-gradient(90deg, #22d3ee, #0e7490); }
.tone-teal .stat-icon-chip { background: linear-gradient(135deg, #22d3ee, #0e7490); }
.tone-green .stat-accent { background: linear-gradient(90deg, #34d399, #059669); }
.tone-green .stat-icon-chip { background: linear-gradient(135deg, #34d399, #059669); }
.tone-indigo .stat-accent { background: linear-gradient(90deg, #818cf8, #4338ca); }
.tone-indigo .stat-icon-chip { background: linear-gradient(135deg, #818cf8, #4338ca); }
.tone-amber .stat-accent { background: linear-gradient(90deg, #fbbf24, #d97706); }
.tone-amber .stat-icon-chip { background: linear-gradient(135deg, #fbbf24, #d97706); }

/* Filter card */
.filter-card { background: #fff; border: 1px solid #e2ecfa; border-radius: 16px; overflow: hidden; box-shadow: 0 6px 18px rgba(13, 47, 84, 0.07); }
.filter-header { display: flex; align-items: center; justify-content: space-between; padding: 14px 18px; background: linear-gradient(90deg, #10214a, #123a6b); }
.filter-title { color: #fff; font-size: 0.95rem; font-weight: 700; margin: 0; }
.filter-badge { background: linear-gradient(135deg, #34d399, #059669); color: #fff; font-size: 0.75rem; font-weight: 600; padding: 4px 12px; border-radius: 20px; }
.filter-loading { display: inline-flex; align-items: center; color: #dbe9fb; font-size: 0.8rem; font-weight: 600; }
.filter-body { padding: 6px 18px; }
.filter-row { display: grid; grid-template-columns: 120px minmax(0, 1fr); align-items: start; gap: 12px; padding: 14px 0; }
.filter-row + .filter-row { border-top: 1px solid #e8f0f9; }
.filter-label { padding-top: 10px; font-size: 0.78rem; font-weight: 700; color: #3f6c9e; text-transform: uppercase; letter-spacing: 0.5px; }
.filter-controls { display: flex; flex-wrap: wrap; align-items: center; gap: 12px; }
.filter-buttons { display: flex; flex-wrap: wrap; gap: 8px; }
.filter-btn { display: inline-flex; align-items: center; padding: 8px 15px; font-size: 0.85rem; font-weight: 600; color: #3f6c9e; background: #f1f6fc; border: 1px solid #d8e5f5; border-radius: 999px; text-decoration: none; transition: all 0.2s ease; }
.filter-btn:hover { background: #e4eef9; border-color: #b8cce2; color: #10214a; transform: translateY(-1px); }
.filter-btn.active { background: linear-gradient(135deg, #38bdf8, #2f66b3); border-color: transparent; color: #fff; box-shadow: 0 6px 16px rgba(56, 189, 248, 0.35); }
.filter-btn.btn-positive.active { background: linear-gradient(135deg, #34d399, #059669); box-shadow: 0 6px 16px rgba(52, 211, 153, 0.35); }
.filter-btn.btn-neutral.active { background: linear-gradient(135deg, #fbbf24, #d97706); box-shadow: 0 6px 16px rgba(251, 191, 36, 0.35); }
.filter-btn.btn-negative.active { background: linear-gradient(135deg, #f87171, #dc2626); box-shadow: 0 6px 16px rgba(248, 113, 113, 0.35); }
.filter-btn:focus-visible, .step-btn:focus-visible, .filter-chip:focus-visible, .clear-filter:focus-visible { outline: 3px solid rgba(47, 102, 179, 0.45); outline-offset: 2px; }
.btn-positive:not(.active) i { color: #059669; }
.btn-neutral:not(.active) i { color: #b45309; }
.btn-negative:not(.active) i { color: #dc2626; }

.period-picker { display: flex; flex-wrap: wrap; align-items: center; gap: 6px; padding: 4px 6px; background: #f7fafd; border: 1px solid #d8e5f5; border-radius: 12px; }
.period-picker .form-select { width: auto; border-color: #c5d6ec; }
.step-btn { display: inline-flex; align-items: center; justify-content: center; width: 32px; height: 32px; border: 0; border-radius: 8px; background: transparent; color: #2f66b3; font-size: 1.2rem; }
.step-btn:hover:not(:disabled) { background: #e4eef9; }
.step-btn:disabled { opacity: 0.35; }
.range-field { display: inline-flex; align-items: center; gap: 6px; margin: 0; padding-left: 4px; font-size: 0.82rem; font-weight: 600; color: #3f6c9e; }
.range-field .form-control { width: auto; }
.range-apply { border-radius: 8px; }
.range-hint { padding: 0 4px; font-size: 0.8rem; color: #5b7088; }
.range-error { color: #b91c1c; font-weight: 600; }

.filter-summary { display: flex; align-items: center; padding: 12px 18px; background: #f0f9f4; border-top: 1px solid #dbe7f4; flex-wrap: wrap; gap: 8px; transition: opacity 0.2s ease; }
.filter-summary.is-loading { opacity: 0.55; }
.filter-chip { display: inline-flex; align-items: center; padding: 4px 10px 4px 12px; border: 1px solid #b9d9c8; border-radius: 999px; background: #fff; color: #10214a; font-size: 0.8rem; font-weight: 600; text-decoration: none; }
.filter-chip:hover { border-color: #dc2626; color: #b91c1c; }
.summary-text { font-size: 0.85rem; color: #3f6c9e; }
.summary-text strong { color: #10214a; }
.clear-filter { margin-left: auto; font-size: 0.85rem; font-weight: 600; color: #dc2626; text-decoration: none; display: inline-flex; align-items: center; }
.clear-filter:hover { color: #b91c1c; text-decoration: underline; }

/* Panels */
.panel-card { border: 1px solid #e2ecfa; border-radius: 18px; overflow: hidden; background: #fff; box-shadow: 0 10px 28px rgba(13, 47, 84, 0.08); }
.panel-head { padding: 14px 18px; background: linear-gradient(90deg, #10214a, #123a6b); }
.panel-title { color: #fff; font-size: 0.95rem; font-weight: 700; }
.panel-body { padding: 16px; }

/* Module tiles */
/* The global `a:not(nav a)` rule in app.css leaves these links without any
   focus styling, so a clicked tile keeps the browser's default dark ring and
   reads as a black border. Suppress that and use an on-brand ring instead --
   only for keyboard focus, so clicking doesn't leave a tile outlined. */
.module-link { display: block; text-decoration: none; color: inherit; border-radius: 14px; outline: none; }
.module-link:focus { outline: none; box-shadow: none; }
.module-link:focus-visible { outline: 2px solid #2f66b3; outline-offset: 3px; }

.module-tile { display: grid; grid-template-columns: 48px 1fr 20px; gap: 12px; align-items: center; border: 1px solid #e2ecfa; border-radius: 14px; padding: 14px; background: #fff; transition: all 0.25s ease; }
.module-tile:hover { border-color: #bcd6f2; box-shadow: 0 10px 22px rgba(13, 47, 84, 0.12); transform: translateY(-3px); }
.module-icon { width: 48px; height: 48px; border-radius: 13px; display: flex; align-items: center; justify-content: center; font-size: 1.3rem; color: #fff; }
.module-title { font-size: 0.98rem; color: #10214a; font-weight: 800; }
.module-desc { font-size: 0.8rem; color: #607891; }
.module-badge { display: inline-block; font-size: 0.72rem; font-weight: 700; color: #2f66b3; background: #eaf2ff; border: 1px solid #cfe0f5; border-radius: 999px; padding: 3px 10px; }
.module-arrow { color: #9db3cd; font-size: 1.1rem; transition: transform 0.25s ease, color 0.25s ease; }
.module-tile:hover .module-arrow { transform: translate(3px, -3px); color: #2f66b3; }
.tone-blue .module-icon { background: linear-gradient(135deg, #38bdf8, #2f66b3); }
.tone-green .module-icon { background: linear-gradient(135deg, #34d399, #059669); }
.tone-cyan .module-icon { background: linear-gradient(135deg, #22d3ee, #0e7490); }
.tone-coral .module-icon { background: linear-gradient(135deg, #fb923c, #ea580c); }

/* Satisfaction mix */
.mix-wrap { position: relative; width: 180px; height: 180px; margin: 6px auto 4px; animation: pop 0.6s cubic-bezier(0.22, 1, 0.36, 1) both; }
.mix-pie { width: 100%; height: 100%; border-radius: 50%; box-shadow: 0 8px 22px rgba(13, 47, 84, 0.14); }
.mix-center { position: absolute; inset: 26% 26%; border-radius: 50%; background: #fff; box-shadow: inset 0 0 0 1px #e6eef8; display: flex; align-items: center; justify-content: center; flex-direction: column; }
.mix-total { font-size: 1.35rem; font-weight: 800; color: #10214a; line-height: 1; }
.mix-caption { font-size: 0.68rem; color: #667f99; margin-top: 2px; }
.mix-list { display: grid; gap: 7px; }
.mix-item { display: flex; align-items: center; justify-content: space-between; font-size: 0.84rem; color: #365272; border: 1px solid #e4edf8; border-radius: 10px; padding: 8px 12px; transition: background 0.2s ease; }
.mix-item:hover { background: #f5f9ff; }
.mix-item strong { color: #10214a; }
.mix-left { display: inline-flex; align-items: center; }
.dot { width: 10px; height: 10px; border-radius: 50%; display: inline-block; margin-right: 8px; }
.dot-vs { background: #16a34a; }
.dot-s { background: #2f66b3; }
.dot-n { background: #d99a2b; }
.dot-d { background: #e05260; }
.dot-na { background: #c3d0df; }

/* Filtered breakdown */
.rating-card { display: flex; align-items: center; gap: 12px; padding: 14px; background: #fff; border: 1px solid #e6edf6; border-left-width: 4px; border-radius: 12px; transition: all 0.2s ease; }
.rating-card:hover { box-shadow: 0 8px 18px rgba(13, 47, 84, 0.1); transform: translateY(-2px); }
.rating-icon { width: 42px; height: 42px; border-radius: 11px; display: flex; align-items: center; justify-content: center; font-size: 1.25rem; }
.rating-label { font-size: 0.75rem; color: #657e99; font-weight: 600; }
.rating-value { font-size: 1.15rem; color: #10214a; font-weight: 800; }
.rating-pct { font-size: 0.8rem; font-weight: 600; color: #657e99; }

@keyframes pop { from { opacity: 0; transform: scale(0.86); } to { opacity: 1; transform: scale(1); } }

@media (max-width: 992px) {
    .hero-content { flex-direction: column; align-items: flex-start; }
}
@media (max-width: 768px) {
    .filter-row { grid-template-columns: minmax(0, 1fr); gap: 8px; }
    .filter-label { padding-top: 0; }
}
@media (prefers-reduced-motion: reduce) {
    .stat-card:hover, .module-tile:hover, .rating-card:hover { transform: none; }
    .mix-wrap { animation: none; }
}
</style>
