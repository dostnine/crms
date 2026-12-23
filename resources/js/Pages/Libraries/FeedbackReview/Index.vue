<script setup>
    import AppLayout from '@/Layouts/AppLayout.vue';
    import { router } from '@inertiajs/vue3';
    import { computed, onBeforeUnmount, ref, watch } from 'vue';
    import Swal from 'sweetalert2';

    const props = defineProps({
        comments: Object,
        show: String,
        search: String,
        year: Number,
        years: Array,
    });

    const types = [
        { value: 'commendation', label: 'Commendation' },
        { value: 'suggestion', label: 'Suggestion' },
        { value: 'complaint', label: 'Complaint' },
        { value: 'comment', label: 'General comment' },
    ];
    const labelOf = (value) => types.find((type) => type.value === value)?.label || value;

    const tabs = [
        { value: 'check', label: 'Possible mistakes', note: 'Old comments whose words do not match how they are counted now.' },
        { value: 'unsorted', label: 'Not yet sorted', note: 'Every old comment nobody has given a type.' },
        { value: 'complaints', label: 'Complaints', note: 'Everything the reports count as a complaint.' },
        { value: 'all', label: 'All', note: 'Every comment, sorted or not.' },
    ];

    const search_text = ref(props.search || '');
    const year_shown = ref(props.year || '');
    const saving = ref(false);

    // The type picked for each comment on this page, and the ones ticked.
    const picked = ref({});
    const ticked = ref([]);
    watch(() => props.comments, (comments) => {
        picked.value = Object.fromEntries(comments.data.map((c) => [c.id, c.type || c.suggested]));
        ticked.value = [];
    }, { immediate: true });

    const allTicked = computed({
        get: () => props.comments.data.length > 0 && ticked.value.length === props.comments.data.length,
        set: (on) => { ticked.value = on ? props.comments.data.map((c) => c.id) : []; },
    });

    const load = (changed = {}) => {
        router.get('/feedback-review', {
            show: props.show,
            search: search_text.value || undefined,
            year: year_shown.value || undefined,
            ...changed,
        }, { preserveState: true, preserveScroll: true });
    };

    let typing = null;
    watch(search_text, () => {
        clearTimeout(typing);
        typing = setTimeout(() => load(), 350);
    });
    watch(year_shown, () => load());
    onBeforeUnmount(() => clearTimeout(typing));

    const save = (ids) => {
        router.post('/feedback-review/update', {
            items: ids.map((id) => ({ id, type: picked.value[id] })),
        }, {
            preserveScroll: true,
            onStart: () => { saving.value = true; },
            onFinish: () => { saving.value = false; },
            onSuccess: () => Swal.fire({
                toast: true, position: 'top-end', icon: 'success', timer: 2000, showConfirmButton: false,
                title: ids.length === 1 ? 'Comment saved' : `${ids.length} comments saved`,
            }),
            onError: () => Swal.fire({ icon: 'error', title: 'Not saved', text: 'Please reload the page and try again.' }),
        });
    };
</script>

<template>
    <AppLayout title="Feedback Review">
        <template #header>
            <div>
                <h2 class="page-heading-title">Feedback Review</h2>
                <p class="page-heading-subtitle mb-0">Sort clients' comments, and correct the ones counted wrongly. Reports follow what you save here.</p>
            </div>
        </template>

        <div class="container-fluid py-4">
            <div class="card border-0 review-card">
                <div class="card-header text-white d-flex flex-wrap gap-3 justify-content-between align-items-center">
                    <div class="d-flex flex-wrap gap-2" role="group" aria-label="Comments to show">
                        <button
                            v-for="tab in tabs" :key="tab.value" type="button" class="btn btn-sm fw-semibold"
                            :class="show === tab.value ? 'btn-light' : 'btn-outline-light'"
                            :aria-pressed="show === tab.value"
                            @click="load({ show: tab.value })"
                        >{{ tab.label }}</button>
                    </div>
                    <div class="d-flex flex-wrap gap-2">
                        <select v-model="year_shown" class="form-select form-select-sm w-auto" aria-label="Year">
                            <option value="">All years</option>
                            <option v-for="y in years" :key="y" :value="y">{{ y }}</option>
                        </select>
                        <input v-model="search_text" type="search" class="form-control form-control-sm w-auto" placeholder="Search comments..." aria-label="Search comments">
                    </div>
                </div>

                <div class="d-flex flex-wrap gap-2 justify-content-between align-items-center p-3 border-bottom">
                    <span class="text-muted">
                        <strong>{{ comments.total }}</strong> found. {{ tabs.find((tab) => tab.value === show)?.note }}
                    </span>
                    <button type="button" class="btn btn-primary btn-sm" :disabled="!ticked.length || saving" @click="save(ticked)">
                        <i class="ri-check-double-line me-1"></i>Save ticked ({{ ticked.length }})
                    </button>
                </div>

                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0" style="min-width: 900px;">
                        <thead>
                            <tr>
                                <th style="width: 40px;"><input v-model="allTicked" type="checkbox" class="form-check-input" aria-label="Tick all on this page"></th>
                                <th>Comment</th>
                                <th style="width: 110px;">Lowest rating</th>
                                <th style="width: 150px;">Counted as</th>
                                <th style="width: 270px;">Correct type</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="item in comments.data" :key="item.id">
                                <td><input v-model="ticked" type="checkbox" class="form-check-input" :value="item.id" :aria-label="'Tick comment ' + item.id"></td>
                                <td>
                                    <div class="comment-text">{{ item.text }}</div>
                                    <small class="text-muted">{{ [item.unit, item.date].filter(Boolean).join(' · ') }}</small>
                                    <small v-for="(review, i) in item.reviews" :key="i" class="d-block text-muted">
                                        <i class="ri-history-line me-1"></i>{{ review.by }}, {{ review.at }}:
                                        <template v-if="review.from === review.to">confirmed as {{ labelOf(review.to) }}</template>
                                        <template v-else>{{ labelOf(review.from) }} → {{ labelOf(review.to) }}</template>
                                    </small>
                                </td>
                                <td>{{ item.lowest_rating ?? 'N/A' }}</td>
                                <td>
                                    <span class="badge" :class="item.is_complaint ? 'bg-danger' : 'bg-primary'">
                                        {{ item.type ? labelOf(item.type) : item.is_complaint ? 'Complaint' : 'Comment' }}
                                    </span>
                                </td>
                                <td>
                                    <div class="d-flex gap-2">
                                        <select v-model="picked[item.id]" class="form-select form-select-sm" :aria-label="'Correct type of comment ' + item.id">
                                            <option v-for="type in types" :key="type.value" :value="type.value">{{ type.label }}</option>
                                        </select>
                                        <button type="button" class="btn btn-outline-primary btn-sm" :disabled="saving" @click="save([item.id])">Save</button>
                                    </div>
                                    <small v-if="!item.type" class="text-muted">Suggested: {{ labelOf(item.suggested) }}</small>
                                </td>
                            </tr>
                            <tr v-if="!comments.data.length">
                                <td colspan="5" class="text-center text-muted py-5">Nothing to show here.</td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div v-if="comments.last_page > 1" class="d-flex justify-content-between align-items-center p-3">
                    <button type="button" class="btn btn-outline-primary btn-sm" :disabled="comments.current_page <= 1" @click="load({ page: comments.current_page - 1 })">Previous</button>
                    <span class="text-muted">Page {{ comments.current_page }} of {{ comments.last_page }}</span>
                    <button type="button" class="btn btn-outline-primary btn-sm" :disabled="comments.current_page >= comments.last_page" @click="load({ page: comments.current_page + 1 })">Next</button>
                </div>
            </div>
        </div>
    </AppLayout>
</template>

<style scoped>
.page-heading-title { margin: 0; color: #12243a; font-size: 1.25rem; font-weight: 700; }
.page-heading-subtitle { color: #5b7088; font-size: 0.9rem; }
.review-card { border-radius: 20px; overflow: hidden; box-shadow: 0 10px 26px rgba(21, 59, 112, 0.08); }
.card-header { background: linear-gradient(90deg, #1b365d, #2a568f); padding: 18px 22px; }
.comment-text { color: #12243a; white-space: pre-line; overflow-wrap: anywhere; }
</style>
