<script setup>
import AppLayout from '@/Layouts/AppLayout.vue';
import { reactive, ref, computed } from 'vue'
import { router } from '@inertiajs/vue3'
import MonthlyContent from '@/Pages/CSI/AllServicesUnits/Monthly/Content.vue';
import AltMonthlyContent from '@/Pages/CSI/AllServicesUnits/Monthly/AltContent.vue';
import VueMultiselect from "vue-multiselect";
import { openPdf, signatory } from '@/openPdf';

const props = defineProps({
  services_units: Object,
  cc_data: Object,
  all_units_data: Object,
  region: Object,
  csi_total: Number,
  nps_total: Number,
  lsr_total: Number,
  total_respondents: Number,
  total_vss_respondents: Number,
  percentage_vss_respondents: Number,
  total_comments: Number,
  total_complaints: Number,
  comments: Object,
  respondent_profile: Object,
  request: Object,
  users: Object,
  assignatorees: Object,
});


const months = [
    'JANUARY', 'FEBRUARY', 'MARCH', 'APRIL',
    'MAY', 'JUNE', 'JULY', 'AUGUST',
    'SEPTEMBER', 'OCTOBER', 'NOVEMBER', 'DECEMBER'
];
const quarters = ['FIRST QUARTER', 'SECOND QUARTER', 'THIRD QUARTER', 'FOURTH QUARTER'];
const reportTypes = [
    { value: 'By Month', label: 'Month' },
    { value: 'By Quarter', label: 'Quarter' },
    { value: 'By Year/Annual', label: 'Year' },
];
const clientTypes = ['Internal', 'External'];
const sexOptions = ['Male', 'Female', 'Prefer not to say'];
const ageGroupOptions = ['19 or lower', '20-34', '35-49', '50-64', '60+', 'Prefer not to say'];

const titleCase = (text) => (text || '').toLowerCase().replace(/\b\w/g, (letter) => letter.toUpperCase());

const today = new Date();
const years = Array.from({ length: 9 }, (_, index) => (today.getFullYear() - index).toString());

// What the report on the page was generated with. The form above it may have
// been changed since, so the preview, Excel and print all go by this.
const applied = computed(() => props.request || {});
const generated = computed(() => Boolean(applied.value.csi_type));

// Starts from the report on the page, otherwise from the current month.
const form = reactive({
    csi_type: applied.value.csi_type || 'By Month',
    selected_month: applied.value.selected_month || months[today.getMonth()],
    selected_quarter: applied.value.selected_quarter || quarters[Math.floor(today.getMonth() / 3)],
    selected_year: applied.value.selected_year || years[0],
    client_type: applied.value.client_type || null,
    sex: applied.value.sex || null,
    age_group: applied.value.age_group || null,
});

// Only the period that belongs to the chosen report type is sent.
const filters = computed(() => ({
    ...form,
    selected_month: form.csi_type === 'By Month' ? form.selected_month : '',
    selected_quarter: form.csi_type === 'By Quarter' ? form.selected_quarter : '',
}));

const is_outdated = computed(() => generated.value
    && Object.keys(filters.value).some((key) => String(filters.value[key] ?? '') !== String(applied.value[key] ?? '')));

const has_client_filter = computed(() => Boolean(form.client_type || form.sex || form.age_group));
const clearClientFilters = () => {
    form.client_type = null;
    form.sex = null;
    form.age_group = null;
};

const report_format = ref('standard');

const reportPeriodLabel = computed(() => {
    const { csi_type, selected_month, selected_quarter, selected_year } = applied.value;
    const part = { 'By Month': selected_month, 'By Quarter': selected_quarter }[csi_type];
    return `${titleCase(part)} ${selected_year || ''}`.trim();
});

const appliedClients = computed(() => [
    applied.value.client_type && `${applied.value.client_type} clients`,
    applied.value.sex && `Sex: ${applied.value.sex}`,
    applied.value.age_group && `Age: ${applied.value.age_group}`,
].filter(Boolean).join(' · ') || 'All clients');

const percent = (value) => `${Number(value || 0).toFixed(2)}%`;
const stats = computed(() => [
    { label: 'Respondents', hint: 'Clients who answered', value: Number(props.total_respondents || 0).toLocaleString() },
    { label: 'CSAT', hint: 'Customer satisfaction', value: percent(props.percentage_vss_respondents) },
    { label: 'CSI', hint: 'Customer Satisfaction Index', value: percent(props.csi_total) },
    { label: 'NPS', hint: 'Net Promoter Score', value: percent(props.nps_total) },
]);

const is_loading = ref(false);
const generateCSIReport = () => {
    router.get('/csi/generate/all-units/monthly', filters.value, {
        preserveState: true,
        preserveScroll: true,
        onStart: () => { is_loading.value = true; },
        onFinish: () => { is_loading.value = false; },
    });
};


  // Builds a PHP-compatible query string (bracket notation for nested
  // objects/arrays) so Laravel can rebuild the form server-side.
  const toQueryString = (data, prefix = '') => {
      const parts = [];
      for (const key in data) {
          if (data[key] === null || data[key] === undefined) continue;
          const value = data[key];
          const paramKey = prefix ? `${prefix}[${key}]` : key;
          if (typeof value === 'object') {
              parts.push(toQueryString(value, paramKey));
          } else {
              parts.push(`${encodeURIComponent(paramKey)}=${encodeURIComponent(value)}`);
          }
      }
      return parts.filter(Boolean).join('&');
  };

  // Yearly reports add a "Reviewed by" signatory between the preparer and the
  // noter; every other period is just Prepared by / Noted by.
  const isYearlyReport = computed(() => applied.value.csi_type === 'By Year/Annual');

  const show_assignatoree_modal = ref(false);
  const assignatorees_form = reactive({
      prepared_by: {},
      reviewed_by: {},
      noted_by: {},
  });

  const is_printing = ref(false);
  const printCSIReport = () => {
      show_assignatoree_modal.value = true;
  };

  // The server answers with a file, so the browser downloads it and stays on
  // this page.
  const downloadExcel = () => {
      window.location.href = '/csi/export/all-units?' + toQueryString({
          ...applied.value,
          format: report_format.value,
      });
  };

  const confirmPrint = () => {
      show_assignatoree_modal.value = false;
      // Opens a real PDF in a new tab (rendered by Blade + dompdf) instead of
      // cloning the DOM into a print popup. `format` selects which of the two
      // layouts the server renders.
      openPdf('/csi/print/all-units', toQueryString({
          ...applied.value,
          format: report_format.value,
          prepared_by: signatory(assignatorees_form.prepared_by),
          noted_by: signatory(assignatorees_form.noted_by),
          reviewed_by: isYearlyReport.value ? signatory(assignatorees_form.reviewed_by) : null,
      }));
  };

</script>

<template>
    <AppLayout title="Customer Satisfaction Index">
        <template #header>
            <div class="page-heading">
                <h2 class="page-heading-title">Customer Satisfaction Index - All Services Units</h2>
                <p class="page-heading-subtitle mb-0">Generate monthly, quarterly, or yearly consolidated reports with profile filters.</p>
            </div>
        </template>

        <div class="container-fluid py-4 csi-all-units-page">
            <div class="row justify-content-center">
                <div class="col-12 col-xl-11">
                    <form class="card filter-card" @submit.prevent="generateCSIReport">
                        <div class="filter-header">
                            <span class="filter-header-icon"><i class="ri-file-chart-line" aria-hidden="true"></i></span>
                            <div>
                                <h3 class="filter-title">Generate Report</h3>
                                <p class="filter-subtitle">Choose a period, then print the report or download it in Excel</p>
                            </div>
                        </div>

                        <div class="filter-body">
                            <fieldset class="filter-group">
                                <legend>Period</legend>
                                <div class="filter-fields">
                                    <div class="filter-field">
                                        <span id="report-by" class="form-label">Report by</span>
                                        <div class="type-switch" role="radiogroup" aria-labelledby="report-by">
                                            <label v-for="type in reportTypes" :key="type.value" class="type-option" :class="{ active: form.csi_type === type.value }">
                                                <input v-model="form.csi_type" type="radio" name="csi_type" :value="type.value" class="visually-hidden">
                                                {{ type.label }}
                                            </label>
                                        </div>
                                    </div>
                                <div v-if="form.csi_type === 'By Month'" class="filter-field">
                                    <label for="f-month" class="form-label">Month</label>
                                    <select id="f-month" v-model="form.selected_month" class="form-select">
                                        <option v-for="month in months" :key="month" :value="month">{{ titleCase(month) }}</option>
                                    </select>
                                </div>
                                <div v-if="form.csi_type === 'By Quarter'" class="filter-field">
                                    <label for="f-quarter" class="form-label">Quarter</label>
                                    <select id="f-quarter" v-model="form.selected_quarter" class="form-select">
                                        <option v-for="quarter in quarters" :key="quarter" :value="quarter">{{ titleCase(quarter) }}</option>
                                    </select>
                                </div>
                                <div class="filter-field">
                                    <label for="f-year" class="form-label">Year</label>
                                    <select id="f-year" v-model="form.selected_year" class="form-select">
                                        <option v-for="year in years" :key="year" :value="year">{{ year }}</option>
                                    </select>
                                </div>
                                </div>
                            </fieldset>

                            <fieldset class="filter-group">
                                <legend>Clients <span class="filter-optional">(optional)</span></legend>
                                <div class="filter-fields">
                                <div class="filter-field">
                                    <label for="f-client" class="form-label">Client type</label>
                                    <select id="f-client" v-model="form.client_type" class="form-select">
                                        <option :value="null">All</option>
                                        <option v-for="item in clientTypes" :key="item" :value="item">{{ item }}</option>
                                    </select>
                                </div>
                                <div class="filter-field">
                                    <label for="f-sex" class="form-label">Sex</label>
                                    <select id="f-sex" v-model="form.sex" class="form-select">
                                        <option :value="null">All</option>
                                        <option v-for="item in sexOptions" :key="item" :value="item">{{ item }}</option>
                                    </select>
                                </div>
                                <div class="filter-field">
                                    <label for="f-age" class="form-label">Age group</label>
                                    <select id="f-age" v-model="form.age_group" class="form-select">
                                        <option :value="null">All</option>
                                        <option v-for="item in ageGroupOptions" :key="item" :value="item">{{ item }}</option>
                                    </select>
                                </div>
                                </div>
                            </fieldset>
                        </div>

                        <div class="filter-footer">
                            <p class="filter-note" aria-live="polite">
                                <template v-if="is_outdated && !is_loading">
                                    <i class="ri-information-line" aria-hidden="true"></i>
                                    Filters changed. Generate again to update the report below.
                                </template>
                            </p>
                            <button v-if="has_client_filter" type="button" class="clear-btn" @click="clearClientFilters">Clear client filters</button>
                            <button type="submit" class="generate-btn" :disabled="is_loading">
                                <span v-if="is_loading" class="spinner-border spinner-border-sm" aria-hidden="true"></span>
                                <i v-else class="ri-file-chart-line" aria-hidden="true"></i>
                                {{ is_loading ? 'Generating...' : 'Generate Report' }}
                            </button>
                        </div>
                    </form>

                    <!-- Content Preview Card -->
                    <div v-if="generated" class="card mt-4 report-preview-card" :class="{ 'is-loading': is_loading }" :aria-busy="is_loading">
                        <div class="card-header preview-header">
                            <div>
                                <h5 class="card-title mb-1 text-white">
                                    {{ reportPeriodLabel }}
                                </h5>
                                <p class="mb-0 preview-period text-white-50">{{ appliedClients }}</p>
                            </div>
                            <div class="preview-toolbar">
                                <select
                                    v-model="report_format"
                                    class="form-select preview-control preview-format-select"
                                    aria-label="Report format"
                                >
                                    <option value="standard">Current Format</option>
                                    <option value="alternative">Alternative Format</option>
                                </select>
                                <button type="button" @click="downloadExcel" class="preview-control preview-btn preview-btn-excel">
                                    <i class="ri-file-excel-2-line" aria-hidden="true"></i>
                                    Download Excel
                                </button>
                                <button type="button" @click="printCSIReport" class="preview-control preview-btn preview-btn-print">
                                    <i class="ri-printer-line" aria-hidden="true"></i>
                                    Print Report
                                </button>
                            </div>
                        </div>
                        <dl class="report-stats">
                            <div v-for="stat in stats" :key="stat.label" class="report-stat">
                                <dt>{{ stat.label }} <span v-if="stat.hint">{{ stat.hint }}</span></dt>
                                <dd>{{ stat.value }}</dd>
                            </div>
                        </dl>
                        <div class="card-body print-id">
                            <MonthlyContent
                                v-if="report_format === 'standard'"
                                :form="applied"
                                :data="{
                                    services_units: props.services_units,
                                    all_units_data: props.all_units_data,
                                    cc_data: props.cc_data,
                                    total_respondents: props.total_respondents,
                                    total_vss_respondents: props.total_vss_respondents,
                                    percentage_vss_respondents: props.percentage_vss_respondents,
                                    respondent_profile: props.respondent_profile,
                                    total_comments: props.total_comments,
                                    total_complaints: props.total_complaints,
                                    comments: props.comments,
                                    isPrinting: is_printing,
                                    csi_total: props.csi_total,
                                    nps_total: props.nps_total,
                                lsr_total: props.lsr_total,
                                region: props.region
                            }"
                            />
                            <AltMonthlyContent
                                v-else
                                :form="applied"
                                :data="{
                                    services_units: props.services_units,
                                    all_units_data: props.all_units_data,
                                    cc_data: props.cc_data,
                                    total_respondents: props.total_respondents,
                                    total_vss_respondents: props.total_vss_respondents,
                                    percentage_vss_respondents: props.percentage_vss_respondents,
                                    respondent_profile: props.respondent_profile,
                                    total_comments: props.total_comments,
                                    total_complaints: props.total_complaints,
                                    comments: props.comments,
                                    isPrinting: is_printing,
                                    csi_total: props.csi_total,
                                    nps_total: props.nps_total,
                                lsr_total: props.lsr_total,
                                region: props.region
                            }"
                            />
                        </div>
                    </div>

                    <div v-else class="empty-state-card text-center mt-4">
                        <div class="empty-state-icon mb-2">
                            <i class="ri-file-chart-line"></i>
                        </div>
                        <h5 class="mb-1">No report yet</h5>
                        <p class="mb-0">Choose a period above, then select <strong>Generate Report</strong>. It will appear here.</p>
                    </div>
                </div>
            </div>
        </div>

        <!-- Select Assignatoree modal, shown before the PDF opens -->
        <div class="modal fade" :class="{ 'show': show_assignatoree_modal, 'd-block': show_assignatoree_modal }" tabindex="-1" role="dialog">
            <div class="modal-dialog modal-lg" role="document">
                <div class="modal-content">
                    <div class="modal-header bg-primary text-white">
                        <h5 class="modal-title">
                            <i class="ri-user-line me-2"></i>
                            Select Assignatoree
                        </h5>
                        <button type="button" class="btn-close btn-close-white" @click="show_assignatoree_modal = false" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <div class="row mb-3">
                            <div class="col-12">
                                <label class="form-label">Prepared By:</label>
                                <vue-multiselect
                                    v-model="assignatorees_form.prepared_by"
                                    :options="users || []"
                                    :multiple="false"
                                    placeholder="Select Prepared By"
                                    label="name"
                                    track-by="id"
                                    :allow-empty="false"
                                >
                                </vue-multiselect>
                            </div>
                        </div>
                        <div class="row mb-3" v-if="isYearlyReport">
                            <div class="col-12">
                                <label class="form-label">Reviewed By:</label>
                                <vue-multiselect
                                    v-model="assignatorees_form.reviewed_by"
                                    :options="assignatorees || []"
                                    :multiple="false"
                                    placeholder="Select Reviewed By"
                                    label="name"
                                    track-by="name"
                                    :allow-empty="false"
                                >
                                </vue-multiselect>
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-12">
                                <label class="form-label">Noted By:</label>
                                <vue-multiselect
                                    v-model="assignatorees_form.noted_by"
                                    :options="assignatorees || []"
                                    :multiple="false"
                                    placeholder="Select Noted By"
                                    label="name"
                                    track-by="name"
                                    :allow-empty="false"
                                >
                                </vue-multiselect>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" @click="show_assignatoree_modal = false">
                            <i class="ri-close-line me-1"></i>Cancel
                        </button>
                        <button type="button" class="btn btn-success" @click="confirmPrint()">
                            <i class="ri-printer-line me-1"></i>Print Report
                        </button>
                    </div>
                </div>
            </div>
        </div>
        <div v-if="show_assignatoree_modal" class="modal-backdrop fade show"></div>
    </AppLayout>
</template>
<style src="vue-multiselect/dist/vue-multiselect.css"></style>
<style scoped>
.page-heading-title {
    margin: 0;
    color: #12243a;
    font-size: 1.25rem;
    font-weight: 700;
    letter-spacing: 0.2px;
}

.page-heading-subtitle {
    margin-top: 2px;
    color: #5b7088;
    font-size: 0.9rem;
}

.filter-card,
.report-preview-card {
    overflow: hidden;
    border: 1px solid #d8e5f5;
    border-radius: 18px;
    box-shadow: 0 10px 28px rgba(13, 47, 84, 0.08);
}

.filter-header {
    display: flex;
    align-items: center;
    gap: 14px;
    padding: 20px 25px;
    background: linear-gradient(90deg, #10214a, #123a6b);
}

.filter-header-icon {
    display: flex;
    flex-shrink: 0;
    align-items: center;
    justify-content: center;
    width: 48px;
    height: 48px;
    border: 1px solid rgba(125, 211, 252, 0.25);
    border-radius: 14px;
    background: rgba(125, 211, 252, 0.14);
    color: #7dd3fc;
    font-size: 1.5rem;
}

.filter-title {
    margin: 0;
    color: #fff;
    font-size: 1.3rem;
    font-weight: 700;
}

.filter-subtitle {
    margin: 2px 0 0;
    color: #b7c6e6;
    font-size: 0.88rem;
}

.filter-body {
    display: grid;
    gap: 22px;
    padding: 22px 25px;
}

.filter-group {
    min-width: 0;
}

.filter-group legend {
    margin-bottom: 10px;
    color: #12243a;
    font-size: 1rem;
    font-weight: 700;
}

.filter-optional {
    color: #5b7088;
    font-size: 0.85rem;
    font-weight: 400;
}

.filter-fields {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 16px;
}

.filter-field .form-label {
    display: block;
    margin-bottom: 6px;
    color: #1f3956;
    font-size: 0.88rem;
    font-weight: 600;
}

.filter-field .form-select {
    height: 44px;
    border-color: #b8cfe8;
    border-radius: 10px;
}

.filter-field .form-select:focus {
    border-color: #2a568f;
    box-shadow: 0 0 0 3px rgba(42, 86, 143, 0.2);
}

.type-switch {
    display: flex;
    gap: 4px;
    height: 44px;
    padding: 4px;
    border: 1px solid #b8cfe8;
    border-radius: 10px;
    background: #f4f8ff;
}

.type-option {
    display: flex;
    flex: 1;
    align-items: center;
    justify-content: center;
    border-radius: 7px;
    color: #1f4f86;
    font-size: 0.9rem;
    font-weight: 600;
    cursor: pointer;
}

.type-option:hover:not(.active) {
    background: #e2edfb;
}

.type-option.active {
    background: #2a568f;
    color: #fff;
}

.type-option:focus-within {
    outline: 3px solid rgba(42, 86, 143, 0.45);
    outline-offset: 1px;
}

.filter-footer {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: flex-end;
    gap: 10px;
    padding: 14px 25px;
    border-top: 1px solid #d8e5f5;
    background: #f4f8ff;
}

.filter-note {
    flex: 1 1 240px;
    margin: 0;
    color: #8a4b08;
    font-size: 0.88rem;
}

.generate-btn,
.clear-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    height: 44px;
    padding: 0 20px;
    border: 1px solid transparent;
    border-radius: 10px;
    font-weight: 600;
}

.generate-btn {
    min-width: 190px;
    background: #2a568f;
    color: #fff;
}

.generate-btn:hover:not(:disabled) {
    background: #1b365d;
}

.generate-btn:disabled {
    opacity: 0.7;
    cursor: progress;
}

.clear-btn {
    border-color: #c5d6ec;
    background: #fff;
    color: #1f4f86;
}

.clear-btn:hover {
    border-color: #2a568f;
    background: #eaf2ff;
}

.generate-btn:focus-visible,
.clear-btn:focus-visible {
    outline: 3px solid rgba(42, 86, 143, 0.45);
    outline-offset: 1px;
}

/* The old figures, while the new ones are on their way */
.report-preview-card.is-loading {
    opacity: 0.5;
    pointer-events: none;
}

.report-stats {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    margin: 0;
    border-bottom: 1px solid #d8e5f5;
    background: #f4f8ff;
}

.report-stat {
    padding: 14px 20px;
}

.report-stat + .report-stat {
    border-left: 1px solid #d8e5f5;
}

.report-stat dt {
    color: #1f3956;
    font-size: 0.85rem;
    font-weight: 700;
}

.report-stat dt span {
    display: block;
    color: #5b7088;
    font-size: 0.78rem;
    font-weight: 400;
}

.report-stat dd {
    margin: 4px 0 0;
    color: #0d2f54;
    font-size: 1.35rem;
    font-weight: 700;
    font-variant-numeric: tabular-nums;
}

.preview-header {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 12px 20px;
    padding: 14px 20px;
    background: linear-gradient(90deg, #1b365d, #2d4f81);
    border-bottom: none;
}

.preview-period {
    font-size: 0.82rem;
}

/* The format, Excel and Print controls: one height, one line each */
.preview-toolbar {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 10px;
}

.preview-control {
    height: 40px;
    border: 1px solid transparent;
    border-radius: 10px;
    font-size: 0.9rem;
    font-weight: 600;
    white-space: nowrap;
}

.preview-format-select {
    width: auto;
    min-width: 180px;
    padding-top: 0;
    padding-bottom: 0;
    color: #12243a;
}

.preview-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    padding: 0 16px;
    transition: background-color 0.15s ease, box-shadow 0.15s ease;
}

.preview-btn i {
    font-size: 1.1rem;
    line-height: 1;
}

.preview-btn:hover {
    box-shadow: 0 4px 12px rgba(6, 20, 43, 0.3);
}

.preview-control:focus-visible {
    outline: 2px solid #fff;
    outline-offset: 2px;
}

.preview-btn-excel {
    background: #157347;
    border-color: rgba(255, 255, 255, 0.25);
    color: #fff;
}

.preview-btn-excel:hover {
    background: #11603b;
}

.preview-btn-print {
    background: #fff;
    color: #153b70;
}

.preview-btn-print:hover {
    background: #e9f3ff;
}

.empty-state-card {
    border: 1px dashed #bad1e8;
    border-radius: 14px;
    padding: 26px 16px;
    background: #f7fbff;
    color: #2d4e6e;
}

.empty-state-icon {
    font-size: 2rem;
    color: #35689a;
}

@media (max-width: 767.98px) {
    .filter-fields {
        grid-template-columns: minmax(0, 1fr);
    }

    .filter-header,
    .filter-body,
    .filter-footer {
        padding-left: 16px;
        padding-right: 16px;
    }

    .generate-btn,
    .clear-btn {
        flex: 1 1 auto;
    }

    .report-stats {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .report-stat:nth-child(3) {
        border-left: 0;
    }
}

@media (max-width: 576px) {
    .preview-toolbar {
        width: 100%;
    }

    .preview-format-select {
        width: 100%;
    }

    .preview-btn {
        flex: 1;
    }
}
</style>
