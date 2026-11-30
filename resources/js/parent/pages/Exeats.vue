<script setup>
import { computed, onMounted, ref, watch } from 'vue';
import { api } from '../api.js';
import { session } from '../session.js';
import EmptyState from '../components/EmptyState.vue';
import ErrorNote from '../components/ErrorNote.vue';
import ErrorState from '../components/ErrorState.vue';
import Icon from '../components/Icon.vue';

// Exeats for boarders (SPEC section 12): ask for one, see the house master's decision, cancel.
const exeats = ref(null);
const boarders = ref([]);
const error = ref(null);
const notice = ref(null);

const asking = ref(false);
const saving = ref(false);
const formError = ref(null);
const errors = ref({});
const form = ref({ student_id: null, leaves_at: '', returns_at: '', reason: '', collector: '' });

const boarder = computed(() => boarders.value.find((b) => b.id === form.value.student_id) ?? null);
const tones = { pending: 'bg-late-soft text-late', approved: 'bg-present-soft text-present', out: 'bg-excused-soft text-excused', returned: 'bg-paper text-muted', declined: 'bg-absent-soft text-absent', cancelled: 'bg-paper text-muted' };

async function load() {
    error.value = null;
    try {
        const response = await api('exeats');
        exeats.value = response.data;
        boarders.value = response.boarders;
    } catch (e) {
        error.value = e.message;
    }
}

function startAsk() {
    form.value = { student_id: boarders.value[0]?.id ?? null, leaves_at: '', returns_at: '', reason: '', collector: '' };
    errors.value = {};
    formError.value = null;
    asking.value = true;
}

async function save() {
    saving.value = true;
    errors.value = {};
    formError.value = null;
    try {
        await api('exeats', { method: 'POST', body: form.value });
        asking.value = false;
        notice.value = 'Sent. The house master will approve or decline it, and you will get a notice.';
        await load();
    } catch (e) {
        errors.value = e.errors ?? {};
        formError.value = Object.keys(errors.value).length ? 'Please check the details below.' : e.message;
    } finally {
        saving.value = false;
    }
}

async function cancel(item) {
    if (!window.confirm(`Cancel ${item.child.name}'s exeat?`)) {
        return;
    }
    try {
        await api(`exeats/${item.id}`, { method: 'DELETE' });
        await load();
    } catch (e) {
        notice.value = e.message;
    }
}

const fieldError = (name) => errors.value[name]?.[0] ?? null;
const when = (iso) => new Date(iso).toLocaleString('en-GB', { weekday: 'short', day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' });

onMounted(load);
watch(() => session.refreshes, load);
</script>

<template>
    <section class="mx-auto max-w-3xl">
        <RouterLink :to="{ name: 'children' }" class="press inline-flex items-center gap-1 text-sm font-bold text-muted hover:text-ink">
            <Icon name="back" size="size-4" /> Children
        </RouterLink>
        <div class="mt-3 flex items-start justify-between gap-4">
            <div>
                <h1 class="text-2xl font-bold tracking-tight">Exeats</h1>
                <p class="mt-1 text-muted">Ask for your boarder to leave school. The house master approves it, and the gate checks who collects.</p>
            </div>
            <button v-if="!asking && boarders.length" class="press shrink-0 rounded-xl bg-school px-4 py-2.5 text-sm font-bold text-school-text" data-test="ask-exeat" @click="startAsk">Ask for an exeat</button>
        </div>

        <p v-if="notice" class="mt-4 rounded-xl bg-present-soft px-3.5 py-3 text-sm" role="status">{{ notice }}</p>

        <form v-if="asking" class="mt-6 space-y-4 rounded-2xl bg-surface p-5 ring-1 ring-line" @submit.prevent="save">
            <ErrorNote :message="formError" />
            <label v-if="boarders.length > 1" class="block">
                <span class="text-sm font-bold">Child</span>
                <select v-model="form.student_id" class="mt-1 w-full rounded-xl bg-paper px-3 py-2.5 ring-1 ring-line" @change="form.collector = ''">
                    <option v-for="b in boarders" :key="b.id" :value="b.id">{{ b.name }}</option>
                </select>
            </label>
            <div class="grid gap-4 sm:grid-cols-2">
                <label class="block">
                    <span class="text-sm font-bold">Leaves</span>
                    <input v-model="form.leaves_at" type="datetime-local" class="mt-1 w-full rounded-xl bg-paper px-3 py-2.5 ring-1 ring-line" />
                    <span v-if="fieldError('leaves_at')" class="mt-1 block text-sm text-absent">{{ fieldError('leaves_at') }}</span>
                </label>
                <label class="block">
                    <span class="text-sm font-bold">Back at school</span>
                    <input v-model="form.returns_at" type="datetime-local" class="mt-1 w-full rounded-xl bg-paper px-3 py-2.5 ring-1 ring-line" />
                    <span v-if="fieldError('returns_at')" class="mt-1 block text-sm text-absent">{{ fieldError('returns_at') }}</span>
                </label>
            </div>
            <label class="block">
                <span class="text-sm font-bold">Who collects</span>
                <select v-model="form.collector" class="mt-1 w-full rounded-xl bg-paper px-3 py-2.5 ring-1 ring-line">
                    <option value="" disabled>Choose</option>
                    <option v-for="c in boarder?.collectors ?? []" :key="c.value" :value="c.value">{{ c.label }}</option>
                </select>
                <span class="mt-1 block text-xs text-muted">Someone else? Add them first under Who can collect.</span>
                <span v-if="fieldError('collector')" class="mt-1 block text-sm text-absent">{{ fieldError('collector') }}</span>
            </label>
            <label class="block">
                <span class="text-sm font-bold">Reason</span>
                <input v-model="form.reason" maxlength="500" placeholder="e.g. Family wedding in Kumasi" class="mt-1 w-full rounded-xl bg-paper px-3 py-2.5 ring-1 ring-line" />
                <span v-if="fieldError('reason')" class="mt-1 block text-sm text-absent">{{ fieldError('reason') }}</span>
            </label>
            <div class="flex justify-end gap-2">
                <button type="button" class="press rounded-xl px-4 py-2.5 text-sm font-bold text-muted" @click="asking = false">Cancel</button>
                <button type="submit" class="press rounded-xl bg-school px-4 py-2.5 text-sm font-bold text-school-text disabled:opacity-60" :disabled="saving">{{ saving ? 'Sending…' : 'Send request' }}</button>
            </div>
        </form>

        <ErrorState v-else-if="error" class="mt-6" :message="error" @retry="load" />
        <div v-else-if="exeats === null" class="mt-6 space-y-3" aria-hidden="true"><div v-for="n in 2" :key="n" class="skeleton h-20 rounded-2xl"></div></div>
        <EmptyState v-else-if="exeats.length === 0" class="mt-6" icon="calendar" title="No exeats yet" text="When your boarder needs to leave school, ask here." />

        <ul v-else class="mt-6 space-y-3">
            <li v-for="item in exeats" :key="item.id" class="rounded-2xl bg-surface p-4 ring-1 ring-line" data-test="exeat">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <p class="font-bold">{{ item.child.name }}: {{ item.reason }}</p>
                        <p class="text-sm text-muted">{{ when(item.leaves_at) }} to {{ when(item.returns_at) }}, with {{ item.collector }}</p>
                        <p v-if="item.note" class="mt-1 text-sm">“{{ item.note }}”</p>
                    </div>
                    <span class="shrink-0 rounded-full px-2.5 py-0.5 text-xs font-bold" :class="item.overdue ? 'bg-absent-soft text-absent' : tones[item.status]">{{ item.overdue ? 'Overdue back' : item.status_label }}</span>
                </div>
                <button v-if="item.can_cancel" class="press mt-2 text-sm font-bold text-absent" @click="cancel(item)">Cancel</button>
            </li>
        </ul>
    </section>
</template>
