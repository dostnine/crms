<script setup>
import { computed } from 'vue';
import BarList from './BarList.vue';
import ChartPanel from './ChartPanel.vue';
import ChartTip from './ChartTip.vue';
import StackedBars from './StackedBars.vue';
import TimeChart from './TimeChart.vue';
import { percent } from './chartTip';

// Everything here comes from App\Support\DashboardCharts.
const props = defineProps({
    charts: { type: Object, required: true },
    periodLabel: { type: String, default: 'All Time' },
});

// Same colours as the Satisfaction Mix pie.
const scores = [
    { label: 'Very Satisfied', color: '#16a34a' },
    { label: 'Satisfied', color: '#2f66b3' },
    { label: 'Neutral', color: '#d99a2b' },
    { label: 'Dissatisfied', color: '#e05260' },
];

const steps = computed(() => props.charts.trend.points);
const noun = computed(() => props.charts.trend.step);
const series = (key) => steps.value.map((p) => ({ label: p.label, value: p[key], note: p.partial ? 'so far' : '' }));
const surveys = computed(() => series('surveys'));
const averages = computed(() => series('average'));
const noRatings = computed(() => averages.value.every((p) => p.value === null));

const sum = (rows) => rows.reduce((total, r) => total + r.value, 0);
const shareRows = (rows) => rows.map((r) => [r.label, r.value.toLocaleString(), percent(r.value, sum(rows))]);
const groupRows = (groups) => groups.flatMap((g) => shareRows(g.rows).map((row) => [g.title, ...row]));
const isEmpty = (groups) => groups.every((g) => sum(g.rows) === 0);
</script>

<template>
    <section class="mb-4" aria-label="Statistics">
        <div class="charts-heading">
            <h2>Statistics</h2>
            <p>{{ periodLabel }}. These charts follow the time period, not the rating type.</p>
        </div>

        <div class="row g-3 g-lg-4">
            <div class="col-12 col-xl-6">
                <ChartPanel title="Survey Responses" icon="ri-line-chart-line" :subtitle="`Surveys received per ${noun}`"
                    :columns="[noun[0].toUpperCase() + noun.slice(1), 'Surveys']" :rows="steps.map((p) => [p.label, p.surveys.toLocaleString()])" :empty="!steps.length">
                    <TimeChart :points="surveys" unit="surveys" :description="`Line chart of surveys received per ${noun}`" />
                </ChartPanel>
            </div>
            <div class="col-12 col-xl-6">
                <ChartPanel title="Average Rating Trend" icon="ri-pulse-line" :subtitle="`Average score out of 5 per ${noun}. The axis is zoomed in to show small changes.`"
                    :columns="[noun[0].toUpperCase() + noun.slice(1), 'Average rating']" :rows="steps.map((p) => [p.label, p.average?.toFixed(2) ?? 'No data'])" :empty="noRatings">
                    <TimeChart :points="averages" unit="average out of 5" :decimals="2" :ceiling="5" zoom :description="`Line chart of the average rating per ${noun}`" />
                </ChartPanel>
            </div>

            <div class="col-12 col-xl-6">
                <ChartPanel title="Ratings by Service Quality Dimension" icon="ri-bar-chart-horizontal-line" subtitle="Share of each score, highest average first. N/A answers are left out."
                    :columns="['Dimension', 'Average', ...scores.map((s) => s.label)]" :rows="charts.dimensions.map((d) => [d.label, d.average.toFixed(2), ...d.counts.map((n) => n.toLocaleString())])" :empty="!charts.dimensions.length">
                    <StackedBars :rows="charts.dimensions" :series="scores" />
                </ChartPanel>
            </div>
            <div class="col-12 col-xl-6">
                <ChartPanel title="Surveys by Unit" icon="ri-building-line" subtitle="Units with the most surveys"
                    :columns="['Unit', 'Surveys', 'Share']" :rows="shareRows(charts.units)" :empty="!charts.units.length">
                    <BarList :rows="charts.units" />
                </ChartPanel>
            </div>

            <div class="col-12 col-xl-5">
                <ChartPanel title="Likelihood to Recommend" icon="ri-thumb-up-line" subtitle="Respondents by score, from 1 to 10"
                    :columns="['Score', 'Respondents', 'Share']" :rows="shareRows(charts.recommendation.scores)" :empty="!charts.recommendation.total">
                    <dl class="figures">
                        <div><dt>Net Promoter Score</dt><dd>{{ charts.recommendation.nps }}</dd></div>
                        <div><dt>Promoters (7-10)</dt><dd>{{ charts.recommendation.promoters }}%</dd></div>
                        <div><dt>Detractors (1-6)</dt><dd>{{ charts.recommendation.detractors }}%</dd></div>
                    </dl>
                    <TimeChart type="column" :height="380" :points="charts.recommendation.scores" unit="respondents" description="Column chart of recommendation scores from 1 to 10" />
                </ChartPanel>
            </div>
            <div class="col-12 col-xl-7">
                <ChartPanel title="Citizen's Charter" icon="ri-book-open-line" subtitle="Share of answers to each question"
                    :columns="['Question', 'Answer', 'Respondents', 'Share']" :rows="groupRows(charts.charter)" :empty="isEmpty(charts.charter)">
                    <div v-for="q in charts.charter" :key="q.title" class="group">
                        <h4>{{ q.title }}</h4>
                        <BarList :rows="q.rows" unit="respondents" share />
                    </div>
                </ChartPanel>
            </div>

            <div class="col-12">
                <ChartPanel title="Respondent Profile" icon="ri-group-line" subtitle="Share of respondents"
                    :columns="['Group', 'Answer', 'Respondents', 'Share']" :rows="groupRows(charts.profile)" :empty="isEmpty(charts.profile)">
                    <div class="row g-4">
                        <div v-for="g in charts.profile" :key="g.title" class="col-12 col-lg-4 group">
                            <h4>{{ g.title }}</h4>
                            <BarList :rows="g.rows" unit="respondents" share />
                        </div>
                    </div>
                </ChartPanel>
            </div>
        </div>
        <ChartTip />
    </section>
</template>

<style scoped>
.charts-heading { margin-bottom: 14px; }
.charts-heading h2 { margin: 0; font-size: 1.15rem; font-weight: 800; color: #0d2f54; }
.charts-heading p { margin: 2px 0 0; font-size: 0.85rem; color: #526a85; }
.group h4 { margin: 0 0 4px; font-size: 0.84rem; font-weight: 700; color: #10214a; }
.group + .group h4 { margin-top: 0; }
.chart-panel .group:not([class*='col-']) + .group { margin-top: 14px; }
.figures { display: flex; flex-wrap: wrap; gap: 10px 28px; margin: 0 0 8px; }
.figures dt { font-size: 0.76rem; font-weight: 600; color: #526a85; }
.figures dd { margin: 0; font-size: 1.35rem; font-weight: 800; line-height: 1.2; color: #10214a; }
</style>
