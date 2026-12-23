<script setup>
    import VueMultiselect from '@/Components/VueMultiselect.vue'
    import { Link } from '@inertiajs/vue3'
    import { computed, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue'
    import QrcodeVue from 'qrcode.vue'
    import { Printd } from 'printd'

    // Shown while it is on the page (use v-if), so each unit starts fresh.
    // The unit comes from the Service Units list, with its sub-units, PSTOs
    // and types.
    const props = defineProps({
        service: { type: Object, required: true },
        unit: { type: Object, required: true },
        user: { type: Object, required: true },
    })
    const emit = defineEmits(['close'])

    const baseURL = window.location.origin

    // The browser's own dialog keeps the focus inside, closes on Esc and
    // gives the focus back to the View button.
    const dialog = ref(null)
    onMounted(() => {
        dialog.value.showModal()
        document.body.style.overflow = 'hidden'
    })
    onBeforeUnmount(() => {
        document.body.style.overflow = ''
    })
    const close = () => {
        dialog.value.close()
        emit('close')
    }

    // The dropdown shows the "name" of each option.
    const toOptions = (list, key) => (list ?? []).map((item) => ({ ...item, name: item[key] }))
    // Only the PSTOs of the user's region, each one once.
    const toPstoOptions = (list) => toOptions(list, 'psto_name').filter((psto, at, all) =>
        Number(psto.region_id) === Number(props.user.region_id) && all.findIndex((item) => item.id === psto.id) === at
    )

    const form = reactive({
        sub_unit: null,
        unit_psto: null,
        sub_unit_psto: null,
        sub_unit_type: null,
    })

    const sub_unit_options = computed(() => toOptions(props.unit.sub_units, 'sub_unit_name'))
    const unit_psto_options = computed(() => toPstoOptions(props.unit.unit_pstos))
    const sub_unit_psto_options = computed(() => toPstoOptions(form.sub_unit?.sub_unit_pstos))
    const sub_unit_type_options = computed(() => toOptions(form.sub_unit?.sub_unit_types, 'type_name'))

    // Each sub-unit has its own PSTOs and types.
    watch(() => form.sub_unit?.id, () => {
        form.sub_unit_psto = null
        form.sub_unit_type = null
    })

    // The choices this unit asks for, in the order they are made.
    const fields = computed(() => {
        const list = []
        if (sub_unit_options.value.length) {
            list.push({ key: 'sub_unit', label: 'Sub-unit', options: sub_unit_options.value })
        }
        if (unit_psto_options.value.length) {
            list.push({ key: 'unit_psto', label: 'PSTO', options: unit_psto_options.value })
        }
        if (form.sub_unit) {
            if (sub_unit_psto_options.value.length) {
                list.push({ key: 'sub_unit_psto', label: 'PSTO', options: sub_unit_psto_options.value })
            }
            if (sub_unit_type_options.value.length) {
                list.push({ key: 'sub_unit_type', label: 'Sub-unit type', options: sub_unit_type_options.value })
            }
        }
        return list
    })

    const next_field = computed(() => fields.value.find((field) => !form[field.key]) ?? null)

    // Always follows the choices, so the link, the QR code and what is
    // selected can not disagree. Empty until everything needed is chosen.
    const survey_url = computed(() => {
        if (next_field.value) return null
        const query = new URLSearchParams({
            region_id: props.user.region_id,
            service_id: props.service.id,
            unit_id: props.unit.id,
        })
        const psto = form.unit_psto ?? form.sub_unit_psto
        if (form.sub_unit) query.set('sub_unit_id', form.sub_unit.id)
        if (psto) query.set('psto_id', psto.id)
        if (form.sub_unit_type) query.set('sub_unit_type', form.sub_unit_type.type_name)
        return `${baseURL}/services/csf?${query}`
    })

    const chosen = computed(() => fields.value.map((field) => form[field.key]?.name).filter(Boolean))

    // Copy
    const copy_state = ref('')
    let copy_timer = null
    onBeforeUnmount(() => clearTimeout(copy_timer))
    watch(survey_url, () => { copy_state.value = '' })

    const url_input = ref(null)
    const copyLink = async () => {
        let copied = false
        try {
            await navigator.clipboard.writeText(survey_url.value)
            copied = true
        } catch {
            // The clipboard is closed to pages without https.
            url_input.value.select()
            copied = document.execCommand('copy')
        }
        copy_state.value = copied ? 'copied' : 'failed'
        clearTimeout(copy_timer)
        copy_timer = setTimeout(() => { copy_state.value = '' }, 2500)
    }

    // Download and print
    const qr_image = ref(null)
    const poster = ref(null)

    const downloadQR = () => {
        const name = [props.unit.unit_name, ...chosen.value].join(' ')
        const link = document.createElement('a')
        link.href = qr_image.value.querySelector('canvas').toDataURL('image/png')
        link.download = `CSF QR - ${name.replace(/[^\w()&-]+/g, ' ').trim()}.png`
        link.click()
    }

    const printQR = () => {
        new Printd().print(poster.value, [`
            @page { margin: 15mm; }
            body { margin: 0; color: #12243a; font-family: Arial, sans-serif; text-align: center; }
            img { height: 90px; }
            svg { width: 110mm; height: 110mm; }
            h1 { margin: 24px 0 6px; font-size: 30px; }
            h2 { margin: 0 0 4px; font-size: 22px; }
            p { margin: 4px 0; font-size: 16px; }
            .agency { margin-top: 8px; font-weight: bold; }
            .code { margin: 24px 0 16px; }
            .address { margin-top: 20px; font-size: 11px; word-break: break-all; }
        `])
    }
</script>

<template>
    <dialog
        ref="dialog"
        class="link-dialog"
        aria-labelledby="survey-link-title"
        @close="emit('close')"
        @mousedown.self="close"
    >
        <div class="link-card">
            <div class="link-header">
                <div class="link-heading">
                    <span class="link-heading-icon"><i class="ri-qr-code-line"></i></span>
                    <div>
                        <p class="link-service">{{ service?.services_name }}</p>
                        <h3 id="survey-link-title" class="link-title">{{ unit.unit_name }}</h3>
                    </div>
                </div>
                <div class="link-header-actions">
                    <Link :href="`/csi?service_id=${service.id}&unit_id=${unit.id}`" class="head-btn head-btn-main">
                        <i class="ri-star-line"></i>Rating
                    </Link>
                    <button type="button" class="head-btn" aria-label="Close" @click="close">
                        <i class="ri-close-line"></i>
                    </button>
                </div>
            </div>

            <div class="link-body">
                <div class="link-details">
                    <!-- What the survey is for -->
                    <section v-if="fields.length" class="link-section">
                        <h4 class="section-title">Which office is the survey about?</h4>
                        <div class="link-fields">
                            <div v-for="field in fields" :key="field.key" class="link-field">
                                <label :for="`link-${field.key}`" class="field-label">{{ field.label }}</label>
                                <VueMultiselect
                                    :id="`link-${field.key}`"
                                    v-model="form[field.key]"
                                    :options="field.options"
                                    :placeholder="`Select ${field.label === 'PSTO' ? 'PSTO' : field.label.toLowerCase()}`"
                                />
                            </div>
                        </div>
                    </section>

                    <!-- The link -->
                    <section class="link-section">
                        <h4 class="section-title">Survey link</h4>
                        <template v-if="survey_url">
                            <div class="url-row">
                                <input
                                    ref="url_input"
                                    type="text"
                                    class="url-input"
                                    :value="survey_url"
                                    readonly
                                    aria-label="Survey link"
                                    @focus="$event.target.select()"
                                >
                                <button type="button" class="row-btn row-btn-main copy-btn" @click="copyLink">
                                    <i :class="copy_state === 'copied' ? 'ri-check-line' : 'ri-file-copy-line'"></i>{{ copy_state === 'copied' ? 'Copied' : 'Copy link' }}
                                </button>
                            </div>
                            <p class="link-note" aria-live="polite">
                                <template v-if="copy_state === 'failed'">The link could not be copied. Select it and press Ctrl+C.</template>
                                <template v-else>Anyone with this link can answer the survey. No login is needed.</template>
                            </p>
                            <a :href="survey_url" target="_blank" rel="noopener" class="row-btn">
                                <i class="ri-external-link-line"></i>Open survey form
                            </a>
                        </template>
                        <p v-else class="link-note mb-0">The link appears here once the choices above are complete.</p>
                    </section>
                </div>

                <!-- QR code -->
                <div class="qr-panel">
                    <template v-if="survey_url">
                        <div class="qr-frame">
                            <QrcodeVue :value="survey_url" render-as="svg" :size="220" level="M" role="img" aria-label="QR code of the survey link" />
                        </div>
                        <p class="qr-name">{{ chosen.length ? chosen.join(' · ') : unit.unit_name }}</p>
                        <p class="link-note">Scan with a phone camera to open the survey</p>
                        <div class="qr-actions">
                            <button type="button" class="row-btn" @click="downloadQR">
                                <i class="ri-download-2-line"></i>Download PNG
                            </button>
                            <button type="button" class="row-btn" @click="printQR">
                                <i class="ri-printer-line"></i>Print QR code
                            </button>
                        </div>
                    </template>
                    <div v-else class="qr-waiting" aria-live="polite">
                        <i class="ri-qr-code-line"></i>
                        <p class="qr-name">Select a {{ next_field?.label === 'PSTO' ? 'PSTO' : next_field?.label.toLowerCase() }}</p>
                        <p class="link-note">The QR code will show here</p>
                    </div>
                </div>
            </div>
        </div>

        <!-- Not shown: the picture to download and the page to print -->
        <div v-if="survey_url" class="d-none">
            <div ref="qr_image">
                <QrcodeVue :value="survey_url" render-as="canvas" :size="1000" :margin="4" level="M" />
            </div>
            <div ref="poster">
                <img :src="`${baseURL}/images/dost-logo.jpg`" alt="DOST">
                <p class="agency">Department of Science and Technology</p>
                <h1>How was our service?</h1>
                <p>Scan the code with your phone to answer our Customer Satisfaction Feedback form.</p>
                <div class="code"><QrcodeVue :value="survey_url" render-as="svg" :size="400" level="M" /></div>
                <h2>{{ unit.unit_name }}</h2>
                <p v-if="chosen.length">{{ chosen.join(' · ') }}</p>
                <p class="address">{{ survey_url }}</p>
            </div>
        </div>
    </dialog>
</template>

<style scoped>
.link-dialog {
    width: min(1040px, calc(100vw - 24px));
    max-width: none;
    max-height: calc(100vh - 24px);
    margin: auto;
    padding: 0;
    overflow-y: auto;
    border: 0;
    border-radius: 18px;
    background: #fff;
    box-shadow: 0 24px 60px rgba(13, 47, 84, 0.35);
}

.link-dialog::backdrop {
    background: rgba(16, 33, 74, 0.6);
}

/* Header */
.link-header {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 16px;
    padding: 20px 25px;
    border-radius: 17px 17px 0 0;
    background: linear-gradient(90deg, #10214a, #123a6b);
}

.link-heading {
    display: flex;
    align-items: center;
    gap: 14px;
}

.link-heading-icon {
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

.link-service {
    margin: 0 0 2px;
    color: #b7c6e6;
    font-size: 0.85rem;
}

.link-title {
    margin: 0;
    color: #fff;
    font-size: 1.3rem;
    font-weight: 700;
}

.link-header-actions,
.qr-actions {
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
    text-decoration: none;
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
    padding: 8px 14px;
    border: 1px solid #c5d6ec;
    background: #fff;
    color: #1f4f86;
}

.row-btn:hover {
    border-color: #2a568f;
    background: #eaf2ff;
}

.row-btn-main {
    border-color: #2a568f;
    background: #2a568f;
    color: #fff;
}

.row-btn-main:hover {
    border-color: #1b365d;
    background: #1b365d;
}

.row-btn:focus-visible {
    outline: 3px solid rgba(42, 86, 143, 0.45);
    outline-offset: 1px;
}

/* Choices and link on the left, QR code on the right */
.link-body {
    display: grid;
    grid-template-columns: minmax(0, 1fr) 360px;
}

.link-details {
    display: flex;
    flex-direction: column;
    gap: 28px;
    padding: 25px;
}

.section-title {
    margin: 0 0 12px;
    color: #12243a;
    font-size: 1rem;
    font-weight: 700;
}

.link-fields {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(min(240px, 100%), 1fr));
    gap: 16px;
}

.field-label {
    margin-bottom: 6px;
    color: #35506f;
    font-size: 0.85rem;
    font-weight: 600;
}

.url-row {
    display: flex;
    gap: 8px;
}

.url-input {
    flex: 1 1 auto;
    min-width: 0;
    padding: 9px 13px;
    border: 1px solid #c5d6ec;
    border-radius: 10px;
    background: #f4f8ff;
    color: #12243a;
    font-size: 0.9rem;
    text-overflow: ellipsis;
}

.url-input:focus {
    border-color: #2a568f;
    outline: none;
    box-shadow: 0 0 0 3px rgba(42, 86, 143, 0.15);
}

/* Same width for "Copy link" and "Copied" */
.copy-btn {
    min-width: 118px;
}

.link-note {
    margin: 8px 0 14px;
    color: #5b7088;
    font-size: 0.85rem;
}

.qr-panel {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    min-height: 400px;
    padding: 25px;
    border-left: 1px solid #d8e5f5;
    border-radius: 0 0 17px 0;
    background: #f4f8ff;
    text-align: center;
}

.qr-frame {
    padding: 16px;
    border: 1px solid #d8e5f5;
    border-radius: 14px;
    background: #fff;
    line-height: 0;
}

.qr-name {
    margin: 14px 0 0;
    color: #12243a;
    font-weight: 600;
}

.qr-panel .link-note {
    margin-top: 2px;
}

.qr-actions {
    justify-content: center;
}

.qr-waiting i {
    color: #9db3cf;
    font-size: 4rem;
    line-height: 1;
}

@media (max-width: 991.98px) {
    .link-body {
        grid-template-columns: minmax(0, 1fr);
    }

    .qr-panel {
        min-height: 0;
        border-top: 1px solid #d8e5f5;
        border-left: 0;
        border-radius: 0 0 17px 17px;
    }
}

@media (max-width: 575.98px) {
    .link-header,
    .link-details,
    .qr-panel {
        padding-left: 16px;
        padding-right: 16px;
    }

    .link-header-actions,
    .head-btn {
        flex: 1 1 auto;
    }

    .url-row {
        flex-direction: column;
    }
}
</style>
