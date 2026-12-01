<script setup>
import { computed, onMounted, ref, watch } from 'vue';
import { api } from '../api.js';
import { session } from '../session.js';
import ErrorNote from './ErrorNote.vue';
import Icon from './Icon.vue';

// Telling the school a child will be away (Parent app 2). The register then shows them as
// excused, and no absence SMS is sent.
const props = defineProps({
    childId: { type: Number, required: true },
    childName: { type: String, required: true },
});

const data = ref(null);
const open = ref(false);
const saving = ref(false);
const formError = ref(null);
const errors = ref({});
const notice = ref(null);
const form = ref({ starts_on: '', ends_on: '', reason: 'sick', note: '' });

const reports = computed(() => (data.value?.data ?? []).filter((r) => r.child.id === props.childId));

async function load() {
    try {
        data.value = await api('absence-reports');
    } catch {
        data.value = { data: [], reasons: [], earliest: null };
    }
}

function start() {
    form.value = { starts_on: data.value?.earliest ?? '', ends_on: '', reason: 'sick', note: '' };
    errors.value = {};
    formError.value = null;
    notice.value = null;
    open.value = true;
}

async function save() {
    saving.value = true;
    errors.value = {};
    formError.value = null;
    try {
        const saved = (await api('absence-reports', { method: 'POST', body: { student_id: props.childId, ...form.value } })).data;
        open.value = false;
        notice.value = `Thank you. The school knows ${props.childName} is away ${saved.when}.`;
        await load();
    } catch (e) {
        errors.value = e.errors ?? {};
        formError.value = Object.keys(errors.value).length ? null : e.message;
    } finally {
        saving.value = false;
    }
}

async function cancel(report) {
    if (!window.confirm(`Cancel the absence for ${report.when}?`)) {
        return;
    }
    try {
        await api(`absence-reports/${report.id}`, { method: 'DELETE' });
        notice.value = 'Cancelled.';
        await load();
    } catch (e) {
        notice.value = e.message;
    }
}

const fieldError = (name) => errors.value[name]?.[0] ?? null;

onMounted(load);
watch(() => session.refreshes, load);
</script>

<template>
    <section class="rounded-2xl bg-surface p-4 ring-1 ring-line" data-test="absence-reports">
        <div class="flex items-center justify-between gap-3">
            <div>
                <h2 class="font-bold">Away from school?</h2>
                <p class="text-sm text-muted">Tell the school before the register closes at {{ data?.lock_time ?? '10:00' }}.</p>
            </div>
            <button v-if="!open" class="press shrink-0 rounded-xl bg-school px-3.5 py-2 text-sm font-bold text-school-text" data-test="report-absence" @click="start">
                Report an absence
            </button>
        </div>

        <p v-if="notice" class="mt-3 rounded-xl bg-present-soft px-3.5 py-2.5 text-sm" role="status">{{ notice }}</p>

        <form v-if="open" class="mt-4 space-y-3.5" novalidate @submit.prevent="save">
            <ErrorNote :message="formError" />
            <div class="grid gap-3.5 sm:grid-cols-2">
                <label class="block">
                    <span class="text-sm font-bold">First day away</span>
                    <input v-model="form.starts_on" type="date" :min="data?.earliest" class="mt-1 w-full rounded-xl bg-paper px-3 py-2.5 ring-1 ring-line" />
                    <span v-if="fieldError('starts_on')" class="mt-1 block text-sm text-absent">{{ fieldError('starts_on') }}</span>
                </label>
                <label class="block">
                    <span class="text-sm font-bold">Last day away <span class="font-normal text-muted">(if more than one)</span></span>
                    <input v-model="form.ends_on" type="date" :min="form.starts_on || data?.earliest" class="mt-1 w-full rounded-xl bg-paper px-3 py-2.5 ring-1 ring-line" />
                    <span v-if="fieldError('ends_on')" class="mt-1 block text-sm text-absent">{{ fieldError('ends_on') }}</span>
                </label>
            </div>
            <fieldset>
                <legend class="text-sm font-bold">Why</legend>
                <div class="mt-1.5 flex flex-wrap gap-2">
                    <label v-for="r in data?.reasons ?? []" :key="r.value" class="press cursor-pointer rounded-full px-3 py-1.5 text-sm ring-1 ring-line transition has-checked:bg-school has-checked:text-school-text has-checked:ring-school has-focus-visible:ring-2 has-focus-visible:ring-school">
                        <input v-model="form.reason" type="radio" name="reason" :value="r.value" class="sr-only" />{{ r.label }}
                    </label>
                </div>
                <span v-if="fieldError('reason')" class="mt-1 block text-sm text-absent">{{ fieldError('reason') }}</span>
            </fieldset>
            <label class="block">
                <span class="text-sm font-bold">Note for the teacher <span class="font-normal text-muted">(optional)</span></span>
                <input v-model="form.note" maxlength="200" placeholder="e.g. Fever since last night" class="mt-1 w-full rounded-xl bg-paper px-3 py-2.5 ring-1 ring-line" />
                <span v-if="fieldError('note')" class="mt-1 block text-sm text-absent">{{ fieldError('note') }}</span>
            </label>
            <div class="flex justify-end gap-2">
                <button type="button" class="press rounded-xl px-4 py-2.5 text-sm font-bold text-muted" @click="open = false">Cancel</button>
                <button type="submit" class="press rounded-xl bg-school px-4 py-2.5 text-sm font-bold text-school-text disabled:opacity-60" :disabled="saving">{{ saving ? 'Sending…' : 'Tell the school' }}</button>
            </div>
        </form>

        <ul v-if="reports.length" class="mt-4 divide-y divide-line border-t border-line">
            <li v-for="r in reports" :key="r.id" class="flex items-start justify-between gap-3 py-2.5 text-sm" data-test="absence-report">
                <div :class="r.cancelled ? 'text-faint line-through' : ''">
                    <p class="font-bold capitalize">{{ r.when }}</p>
                    <p class="text-muted">{{ r.reason_label }}<template v-if="r.note">: {{ r.note }}</template>. Told by {{ r.reported_by }}.</p>
                </div>
                <button v-if="r.can_cancel" class="press shrink-0 font-bold text-absent" @click="cancel(r)">Cancel</button>
                <span v-else-if="r.cancelled" class="shrink-0 text-faint">Cancelled</span>
                <Icon v-else name="check" size="size-4" class="mt-0.5 shrink-0 text-present" />
            </li>
        </ul>
    </section>
</template>
