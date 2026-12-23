<script setup>
    import VueMultiselect from 'vue-multiselect'
    import Swal from 'sweetalert2'
    import AppLayout from '@/Layouts/AppLayout.vue'
    import AddServiceModal from '@/Components/AddServiceModal.vue'
    import SurveyLinkModal from '@/Components/SurveyLinkModal.vue'
    import { router, useRemember } from '@inertiajs/vue3'
    import { computed, nextTick, reactive, ref, watch } from 'vue'

    const props = defineProps({
        service_units: Object,
        // for admins only, otherwise empty
        deleted_units: { type: Array, default: () => [] },
        sub_units: Object,
        user: Object,
    })

    const form = reactive({
        service_id: null,
        unit_id: null,
    })

    // Search and service tabs. Every unit is already on the page, so both
    // work on the loaded list without another request.
    const search = ref('')
    // Remembered, so Back from a rating page returns to the same tab.
    const selected_tab = useRemember(ref(null), 'service-units-tab')

    const services = computed(() => props.service_units?.data ?? [])
    const unitsOf = (service) => (Array.isArray(service.units) ? service.units : [])
    const total_units = computed(() => services.value.reduce((count, service) => count + unitsOf(service).length, 0))

    // A unit matches on its own name or on the name of one of its sub-units.
    const matchUnit = (unit, term) => {
        if ((unit.unit_name ?? '').toLowerCase().includes(term)) return { unit, sub_unit: null }
        const sub_unit = subUnitsOf(unit)
            .find((item) => (item.sub_unit_name ?? '').toLowerCase().includes(term))
        return sub_unit ? { unit, sub_unit: sub_unit.sub_unit_name } : null
    }

    // One group per service, which is one tab.
    const groups = computed(() => {
        const term = search.value.trim().toLowerCase()
        return services.value.map((service) => {
            const units = unitsOf(service)
            // A service that matches by its own name keeps all of its units.
            const keep_all = !term || (service.services_name ?? '').toLowerCase().includes(term)
            const rows = keep_all
                ? units.map((unit) => ({ unit, sub_unit: null }))
                : units.map((unit) => matchUnit(unit, term)).filter(Boolean)
            return { service, rows, total: units.length }
        })
    })

    // Opens on the service of the user's own unit, otherwise on the first one.
    const active_group = computed(() =>
        groups.value.find((group) => group.service.id === selected_tab.value)
        ?? groups.value.find((group) => unitsOf(group.service).some((unit) => unit.id === props.user?.unit_id))
        ?? groups.value[0]
        ?? null
    )

    const shown_units = computed(() => groups.value.reduce((count, group) => count + group.rows.length, 0))
    const is_searching = computed(() => search.value.trim() !== '')

    // When the open tab has no match, move to the first tab that has one.
    watch(search, () => {
        if (!is_searching.value || active_group.value?.rows.length) return
        const match = groups.value.find((group) => group.rows.length)
        if (match) selected_tab.value = match.service.id
    })

    // Arrow keys, Home and End move between the tabs.
    const moveTab = async (event) => {
        const last = groups.value.length - 1
        const at = groups.value.indexOf(active_group.value)
        const to = {
            ArrowRight: at === last ? 0 : at + 1,
            ArrowLeft: at === 0 ? last : at - 1,
            Home: 0,
            End: last,
        }[event.key]
        if (to === undefined) return
        event.preventDefault()
        const tab_list = event.currentTarget
        selected_tab.value = groups.value[to].service.id
        await nextTick()
        tab_list.querySelectorAll('[role="tab"]')[to]?.focus()
    }

    const unitCountLabel = (group) => {
        const units = group.total === 1 ? 'unit' : 'units'
        return group.rows.length === group.total ? `${group.total} ${units}` : `${group.rows.length} of ${group.total} ${units}`
    }

    // Splits a name around the search term so the matching part can be marked.
    const highlight = (text) => {
        const name = text ?? ''
        const term = search.value.trim()
        const at = term ? name.toLowerCase().indexOf(term.toLowerCase()) : -1
        if (at < 0) return [{ text: name, hit: false }]
        return [
            { text: name.slice(0, at), hit: false },
            { text: name.slice(at, at + term.length), hit: true },
            { text: name.slice(at + term.length), hit: false },
        ]
    }

    const subUnitsOf = (unit) => (Array.isArray(unit.sub_units) ? unit.sub_units : [])

    // A plain user account can only open its own unit.
    const isLocked = (unit) => props.user.account_type == 'user' && props.user.unit_id != unit.id
    const lockedHint = (unit) => (isLocked(unit) ? 'Your account can only open its own unit' : null)

    const show_modal = ref(false)
    const action_clicked = ref('')
    const selected_service = ref({})

    const rating = async (service_id, unit_id) => {
        form.service_id = service_id
        form.unit_id = unit_id
        router.get('/csi', form, { preserveState: true })
    }

    const all_service_unit_rating = async () => {
        form.form_type = 'all units'
        router.get('/csi/all-units', form, { preserveState: true })
    }

    // The unit whose survey link and QR code are open.
    const viewed = ref(null)

    const is_admin = computed(() => props.user.account_type == 'admin')

    // The deleted units of the open tab.
    const deleted_here = computed(() =>
        props.deleted_units.filter((unit) => unit.services_id === active_group.value?.service.id)
    )

    const deleteUnit = (unit) => {
        Swal.fire({
            title: 'Delete this unit?',
            // as text, so a name is never read as HTML
            text: `${unit.unit_name} will no longer be listed or open for new feedback. Its past feedback stays in the reports, and you can restore it later.`,
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'Delete',
            confirmButtonColor: '#b42318',
        }).then((result) => {
            if (result.isConfirmed) {
                router.post('/services/unit/delete', { id: unit.id }, { preserveScroll: true, preserveState: true })
            }
        })
    }

    const restoreUnit = (unit) => {
        router.post('/services/unit/restore', { id: unit.id }, { preserveScroll: true, preserveState: true })
    }

    const showServiceModal = async (is_show, action, service) => {
        show_modal.value = is_show
        action_clicked.value = action
        if (service) {
            selected_service.value = service
        }
    }

    // The blank paper form, generated by the app (reports/csf-manual-form.blade.php).
    const openPDF = () => {
        window.open('/csf/manual-form', '_blank')
    }
</script>

<template>
    <AppLayout title="Service Units">
        <template #header>
            <div class="page-heading">
                <h2 class="page-heading-title">Service Units</h2>
                <p class="page-heading-subtitle mb-0">Manage service units and launch rating/report actions.</p>
            </div>
        </template>

        <div class="container-fluid py-4 libraries-page">
            <div class="row justify-content-center">
                <div class="col-12 col-lg-11">
                    <div class="card units-card">
                        <div class="units-header">
                            <div class="units-heading">
                                <span class="units-heading-icon"><i class="ri-building-4-line"></i></span>
                                <div>
                                    <h3 class="units-title">Service Units Management</h3>
                                    <p class="units-subtitle">Open a unit's ratings, or print a report for all of them</p>
                                </div>
                            </div>
                            <div class="units-actions">
                                <button v-if="user.account_type == 'admin'" type="button" class="head-btn" @click="showServiceModal(true, 'add_new_service', null)">
                                    <i class="ri-add-line"></i>Add New Service
                                </button>
                                <button type="button" class="head-btn" @click="openPDF()">
                                    <i class="ri-printer-line"></i>CSF Form (Manual)
                                </button>
                                <button type="button" class="head-btn head-btn-main" @click="all_service_unit_rating()">
                                    <i class="ri-file-chart-line"></i>All Unit Ratings
                                </button>
                            </div>
                        </div>

                        <!-- Search -->
                        <div class="unit-toolbar d-flex flex-wrap align-items-center gap-2">
                            <div class="unit-search">
                                <div class="input-group input-group-sm">
                                    <span class="input-group-text bg-white border-0"><i class="ri-search-line text-muted"></i></span>
                                    <input
                                        type="text"
                                        class="form-control border-0 shadow-none"
                                        placeholder="Search units or sub-units..."
                                        aria-label="Search units or sub-units"
                                        autocomplete="off"
                                        v-model="search"
                                        @keydown.esc="search = ''"
                                    >
                                    <button
                                        v-if="search"
                                        @click="search = ''"
                                        type="button"
                                        class="btn btn-clear-search border-0"
                                        aria-label="Clear search"
                                    >
                                        <i class="ri-close-line"></i>
                                    </button>
                                </div>
                            </div>
                            <div class="ms-auto d-flex align-items-center gap-2">
                                <span class="unit-result-count" aria-live="polite">
                                    <template v-if="is_searching">{{ shown_units }} of {{ total_units }} units match</template>
                                    <template v-else>{{ total_units }} units in all services</template>
                                </span>
                            </div>
                        </div>

                        <!-- One tab per service -->
                        <div v-if="groups.length" class="service-tabs" role="tablist" aria-label="Services" @keydown="moveTab">
                            <button
                                v-for="group in groups"
                                :key="group.service.id"
                                :id="`service-tab-${group.service.id}`"
                                type="button"
                                role="tab"
                                class="service-tab"
                                :class="{ active: group === active_group, 'no-match': !group.rows.length }"
                                :aria-selected="group === active_group"
                                :tabindex="group === active_group ? 0 : -1"
                                aria-controls="service-tab-panel"
                                @click="selected_tab = group.service.id"
                            >
                                <span class="service-tab-name">{{ group.service.services_name }}</span>
                                <span class="service-tab-count">{{ group.rows.length }}</span>
                            </button>
                        </div>

                        <div
                            id="service-tab-panel"
                            class="card-body p-0"
                            role="tabpanel"
                            :aria-labelledby="active_group ? `service-tab-${active_group.service.id}` : null"
                        >
                            <div v-if="active_group" class="service-bar">
                                <span class="service-bar-count">{{ unitCountLabel(active_group) }}</span>
                                <button v-if="user.account_type == 'admin'" type="button" class="row-btn" @click="showServiceModal(true, 'add_new_unit', active_group.service)">
                                    <i class="ri-add-line"></i>Add Unit
                                </button>
                            </div>
                            <div class="table-responsive">
                                <table class="table units-table mb-0">
                                    <thead>
                                        <tr>
                                            <th class="text-center col-number">#</th>
                                            <th>Unit Name</th>
                                            <th class="text-end col-actions">Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <tr v-for="({ unit, sub_unit }, unitIndex) in active_group?.rows ?? []" :key="unit.id" :class="{ 'own-unit': unit.id === user.unit_id }">
                                            <td class="text-center unit-number">{{ unitIndex + 1 }}</td>
                                            <td>
                                                <div class="unit-cell">
                                                    <span class="unit-icon"><i class="ri-building-line"></i></span>
                                                    <div>
                                                        <span class="unit-name">
                                                            <template v-for="(part, partIndex) in highlight(unit.unit_name)" :key="partIndex">
                                                                <mark v-if="part.hit" class="unit-hit">{{ part.text }}</mark>
                                                                <template v-else>{{ part.text }}</template>
                                                            </template>
                                                        </span>
                                                        <span v-if="unit.id === user.unit_id" class="own-badge">Your unit</span>
                                                        <!-- While a sub-unit is what matched the search, only that one is shown -->
                                                        <div v-if="sub_unit" class="unit-subs">
                                                            Sub-unit:
                                                            <template v-for="(part, partIndex) in highlight(sub_unit)" :key="partIndex">
                                                                <mark v-if="part.hit" class="unit-hit">{{ part.text }}</mark>
                                                                <template v-else>{{ part.text }}</template>
                                                            </template>
                                                        </div>
                                                        <div v-else-if="subUnitsOf(unit).length" class="unit-subs">
                                                            {{ subUnitsOf(unit).length === 1 ? 'Sub-unit' : `${subUnitsOf(unit).length} sub-units` }}:
                                                            {{ subUnitsOf(unit).map((item) => item.sub_unit_name).join(', ') }}
                                                        </div>
                                                    </div>
                                                </div>
                                            </td>
                                            <td>
                                                <!-- The hint sits on the wrapper: disabled buttons show no tooltip -->
                                                <div class="unit-actions" :title="lockedHint(unit)">
                                                    <button type="button" class="row-btn" :disabled="isLocked(unit)" :aria-label="`View ${unit.unit_name}`" @click="viewed = { service: active_group.service, unit }">
                                                        <i class="ri-eye-line"></i>View
                                                    </button>
                                                    <button type="button" class="row-btn row-btn-main" :disabled="isLocked(unit)" :aria-label="`Rating of ${unit.unit_name}`" @click="rating(active_group.service.id, unit.id)">
                                                        <i class="ri-star-line"></i>Rating
                                                    </button>
                                                    <button v-if="is_admin" type="button" class="row-btn row-btn-danger" :aria-label="`Delete ${unit.unit_name}`" @click="deleteUnit(unit)">
                                                        <i class="ri-delete-bin-line"></i>Delete
                                                    </button>
                                                </div>
                                            </td>
                                        </tr>

                                        <!-- Nothing matched the search -->
                                        <tr v-if="!active_group?.rows.length">
                                            <td colspan="3" class="text-center unit-empty">
                                                <i class="ri-search-eye-line d-block mb-2"></i>
                                                <p class="fw-semibold mb-1">No units found</p>
                                                <p class="text-muted mb-3">
                                                    <template v-if="is_searching">Nothing {{ shown_units ? 'in this service ' : '' }}matches "{{ search.trim() }}".</template>
                                                    <template v-else-if="active_group">This service has no units yet.</template>
                                                    <template v-else>There are no services to show.</template>
                                                </p>
                                                <button v-if="is_searching" @click="search = ''" type="button" class="row-btn row-btn-main">
                                                    Clear search
                                                </button>
                                            </td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>

                            <details v-if="is_admin && deleted_here.length" class="deleted-units">
                                <summary>Deleted units ({{ deleted_here.length }})</summary>
                                <div v-for="unit in deleted_here" :key="unit.id" class="deleted-unit">
                                    <span>{{ unit.unit_name }}</span>
                                    <button type="button" class="row-btn" :aria-label="`Restore ${unit.unit_name}`" @click="restoreUnit(unit)">
                                        <i class="ri-arrow-go-back-line"></i>Restore
                                    </button>
                                </div>
                            </details>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <AddServiceModal
            :value="show_modal"
            :action-clicked="action_clicked"
            :selected-service="selected_service"
            @input="showServiceModal"
        />

        <SurveyLinkModal
            v-if="viewed"
            :service="viewed.service"
            :unit="viewed.unit"
            :user="user"
            @close="viewed = null"
        />
    </AppLayout>
</template>

<style src="vue-multiselect/dist/vue-multiselect.css"></style>

<style scoped>
.libraries-page {
    background: linear-gradient(135deg, #f5f9ff 0%, #edf3fb 100%);
    min-height: 100vh;
}

.page-heading-title {
    margin: 0;
    color: #12243a;
    font-size: 1.25rem;
    font-weight: 700;
}

.page-heading-subtitle {
    color: #5b7088;
    font-size: 0.9rem;
}

.units-card {
    overflow: hidden;
    border: 1px solid #d8e5f5;
    border-radius: 18px;
    box-shadow: 0 10px 28px rgba(13, 47, 84, 0.08);
}

/* Header */
.units-header {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 16px;
    padding: 20px 25px;
    background: linear-gradient(90deg, #10214a, #123a6b);
}

.units-heading {
    display: flex;
    align-items: center;
    gap: 14px;
}

.units-heading-icon {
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

.units-title {
    margin: 0;
    color: #fff;
    font-size: 1.3rem;
    font-weight: 700;
}

.units-subtitle {
    margin: 2px 0 0;
    color: #b7c6e6;
    font-size: 0.88rem;
}

.units-actions {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
}

.head-btn,
.row-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
    border-radius: 10px;
    font-size: 0.85rem;
    font-weight: 600;
    white-space: nowrap;
    transition: background 0.15s ease, border-color 0.15s ease;
}

.head-btn {
    padding: 9px 12px;
    border: 1px solid rgba(255, 255, 255, 0.3);
    background: rgba(255, 255, 255, 0.08);
    color: #fff;
}

.head-btn:hover {
    background: rgba(255, 255, 255, 0.18);
}

.head-btn-main {
    border-color: #fff;
    background: #fff;
    color: #10214a;
}

.head-btn-main:hover {
    border-color: #dcebfd;
    background: #dcebfd;
}

.head-btn:focus-visible {
    outline: 2px solid #7dd3fc;
    outline-offset: 2px;
}

.row-btn {
    padding: 6px 13px;
    border: 1px solid #c5d6ec;
    background: #fff;
    color: #1f4f86;
}

.row-btn:hover:not(:disabled) {
    border-color: #2a568f;
    background: #eaf2ff;
}

.row-btn-main {
    border-color: #2a568f;
    background: #2a568f;
    color: #fff;
}

.row-btn-main:hover:not(:disabled) {
    border-color: #1b365d;
    background: #1b365d;
}

.row-btn-danger {
    border-color: #f0c4bf;
    color: #b42318;
}

.row-btn-danger:hover:not(:disabled) {
    border-color: #b42318;
    background: #fdecea;
}

.deleted-units {
    padding: 14px 25px;
    color: #5b7088;
    font-size: 0.9rem;
}

.deleted-units summary {
    cursor: pointer;
    font-weight: 600;
}

.deleted-unit {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    padding: 8px 0;
}

.row-btn:disabled {
    opacity: 0.45;
    cursor: not-allowed;
}

.row-btn:focus-visible {
    outline: 3px solid rgba(42, 86, 143, 0.45);
    outline-offset: 1px;
}

/* Search */
.unit-toolbar {
    padding: 14px 25px;
    background: #f4f8ff;
    border-bottom: 1px solid #d8e5f5;
}

.unit-search {
    flex: 1 1 260px;
    max-width: 420px;
}

.unit-search .input-group {
    overflow: hidden;
    border: 1px solid #c5d6ec;
    border-radius: 25px;
    background: #fff;
}

.unit-search .input-group:focus-within {
    border-color: #2a568f;
    box-shadow: 0 0 0 3px rgba(42, 86, 143, 0.15);
}

.btn-clear-search {
    color: #5b7088;
    background: #fff;
}

.btn-clear-search:hover {
    color: #12243a;
}

.unit-result-count {
    color: #5b7088;
    font-size: 0.85rem;
    white-space: nowrap;
}

/* Service tabs */
.service-tabs {
    display: flex;
    gap: 6px;
    padding: 14px 25px 0;
    background: #f4f8ff;
    border-bottom: 2px solid #2a568f;
}

.service-tab {
    display: flex;
    flex: 1 1 0;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    padding: 12px 16px;
    border: 1px solid #c5d6ec;
    border-bottom: 0;
    border-radius: 10px 10px 0 0;
    background: #fff;
    color: #35506f;
    font-size: 0.82rem;
    font-weight: 600;
    line-height: 1.3;
    text-align: left;
}

.service-tab:hover {
    background: #e3edfb;
    color: #12243a;
}

.service-tab:focus-visible {
    outline: 3px solid rgba(42, 86, 143, 0.45);
    outline-offset: 1px;
}

.service-tab.no-match:not(.active) {
    color: #6b7f96;
    background: #eef2f7;
}

.service-tab.active {
    border-color: #2a568f;
    background: #2a568f;
    color: #fff;
}

.service-tab-count {
    padding: 1px 8px;
    border-radius: 10px;
    background: rgba(31, 59, 110, 0.12);
    font-size: 0.75rem;
}

.service-tab.active .service-tab-count {
    background: rgba(255, 255, 255, 0.22);
}

/* Units of the open tab */
.service-bar {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    min-height: 54px;
    padding: 10px 25px;
}

.service-bar-count {
    color: #12243a;
    font-size: 0.9rem;
    font-weight: 700;
}

.units-table th {
    padding: 10px 14px;
    border-color: #d8e5f5;
    border-top: 1px solid #d8e5f5;
    background: #f1f6fc;
    color: #3f5f85;
    font-size: 0.78rem;
    font-weight: 700;
}

.units-table td {
    padding: 12px 14px;
    border-color: #e6eef8;
    vertical-align: middle;
}

.units-table th:last-child,
.units-table td:last-child {
    padding-right: 25px;
}

.units-table tbody tr:last-child td {
    border-bottom: 0;
}

.units-table tbody tr:hover td {
    background: #f5f9ff;
}

.units-table tbody tr.own-unit td {
    background: #eef6ff;
}

.col-number { width: 70px; }
.col-actions { width: 1%; }

.unit-number {
    color: #5b7088;
    font-size: 0.85rem;
    font-variant-numeric: tabular-nums;
}

.unit-cell {
    display: flex;
    align-items: center;
    gap: 12px;
}

.unit-icon {
    display: flex;
    flex-shrink: 0;
    align-items: center;
    justify-content: center;
    width: 38px;
    height: 38px;
    border-radius: 10px;
    background: #e6f0fd;
    color: #2a568f;
    font-size: 1.1rem;
}

.unit-name {
    color: #12243a;
    font-weight: 600;
}

.own-badge {
    margin-left: 8px;
    padding: 2px 9px;
    border-radius: 999px;
    background: #2a568f;
    color: #fff;
    font-size: 0.72rem;
    font-weight: 600;
}

.unit-actions {
    display: flex;
    justify-content: flex-end;
    gap: 8px;
}

.unit-hit {
    /* no padding: it would open a gap in the middle of the word */
    padding: 0;
    border-radius: 2px;
    background: #ffe69c;
    color: inherit;
}

.unit-subs {
    margin-top: 1px;
    color: #5b7088;
    font-size: 0.8rem;
}

.unit-empty {
    padding: 48px 16px;
}

.unit-empty i {
    color: #9db3cf;
    font-size: 2.5rem;
}

@media (max-width: 767.98px) {
    .units-header,
    .unit-toolbar,
    .service-bar {
        padding-left: 16px;
        padding-right: 16px;
    }

    .units-actions,
    .head-btn {
        flex: 1 1 auto;
    }

    .service-tabs {
        flex-direction: column;
        padding: 12px 16px;
        border-bottom: 0;
    }

    .service-tab {
        border-bottom: 1px solid #c5d6ec;
        border-radius: 10px;
    }

    .unit-actions {
        flex-direction: column;
    }

    /* Room for the buttons without scrolling sideways */
    .col-number,
    .unit-number,
    .unit-icon {
        display: none;
    }

    .units-table th,
    .units-table td {
        padding-left: 16px;
    }

    .units-table th:last-child,
    .units-table td:last-child {
        padding-right: 16px;
    }
}
</style>
