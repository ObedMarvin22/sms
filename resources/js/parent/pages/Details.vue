<script setup>
import { onMounted, ref, watch } from 'vue';
import { api } from '../api.js';
import { session } from '../session.js';
import { phone as phoneFormat, shortDate } from '../format.js';
import ErrorNote from '../components/ErrorNote.vue';
import ErrorState from '../components/ErrorState.vue';
import Icon from '../components/Icon.vue';

// Ask the school to update details. Nothing changes until the office approves.
const data = ref(null);
const error = ref(null);
const notice = ref(null);
const editing = ref(null); // 'contact' or 'emergency-{id}' or 'medical-{id}'
const form = ref({});
const formError = ref(null);
const saving = ref(false);

async function load() {
    error.value = null;
    try {
        data.value = await api('details');
    } catch (e) {
        error.value = e.message;
    }
}

function edit(kind, child = null) {
    formError.value = null;
    if (kind === 'contact') {
        form.value = { ...data.value.contact };
        editing.value = 'contact';
    } else if (kind === 'emergency') {
        const rows = child.emergency.map((c) => ({ ...c }));
        while (rows.length < 3) rows.push({ name: '', phone: '', relationship: '' });
        form.value = { contacts: rows };
        editing.value = `emergency-${child.id}`;
    } else {
        form.value = { ...child.medical };
        editing.value = `medical-${child.id}`;
    }
}

async function save(kind, child = null) {
    saving.value = true;
    formError.value = null;
    try {
        await api('details', { method: 'POST', body: { kind, student_id: child?.id ?? null, proposed: form.value } });
        editing.value = null;
        notice.value = 'Sent to the school office. You will see it change here once they approve.';
        await load();
    } catch (e) {
        formError.value = Object.values(e.errors ?? {})[0]?.[0] ?? e.message;
    } finally {
        saving.value = false;
    }
}

const kindLabel = { contact: 'Contact details', emergency: 'Emergency contacts', medical: 'Allergies and medical notes' };
const statusTone = { pending: 'bg-late-soft text-late', approved: 'bg-present-soft text-present', declined: 'bg-absent-soft text-absent' };

onMounted(load);
watch(() => session.refreshes, load);
</script>

<template>
    <section class="mx-auto max-w-3xl space-y-5">
        <RouterLink :to="{ name: 'account' }" class="press inline-flex items-center gap-1 text-sm font-bold text-muted hover:text-ink">
            <Icon name="back" size="size-4" /> Account
        </RouterLink>
        <div>
            <h1 class="text-2xl font-bold tracking-tight">Update my details</h1>
            <p class="mt-1 text-muted">Ask the school to change what it has on file. The office checks each change first.</p>
        </div>
        <p v-if="notice" class="rounded-xl bg-present-soft px-3.5 py-3 text-sm" role="status">{{ notice }}</p>

        <ErrorState v-if="error" :message="error" @retry="load" />
        <div v-else-if="!data" class="space-y-3" aria-hidden="true"><div v-for="n in 2" :key="n" class="skeleton h-28 rounded-2xl"></div></div>

        <template v-else>
            <!-- My contact details -->
            <article class="rounded-2xl bg-surface p-5 ring-1 ring-line" data-test="contact">
                <div class="flex items-start justify-between gap-3">
                    <h2 class="font-bold">My contact details</h2>
                    <button v-if="editing !== 'contact'" class="press text-sm font-bold text-muted" @click="edit('contact')">Change</button>
                </div>
                <form v-if="editing === 'contact'" class="mt-3 space-y-3" @submit.prevent="save('contact')">
                    <ErrorNote :message="formError" />
                    <label class="block"><span class="text-sm font-bold">Email</span><input v-model="form.email" type="email" class="mt-1 w-full rounded-xl bg-paper px-3 py-2.5 ring-1 ring-line" /></label>
                    <label class="block"><span class="text-sm font-bold">Other phone</span><input v-model="form.alt_phone" type="tel" class="mt-1 w-full rounded-xl bg-paper px-3 py-2.5 ring-1 ring-line" /></label>
                    <label class="block"><span class="text-sm font-bold">Occupation</span><input v-model="form.occupation" class="mt-1 w-full rounded-xl bg-paper px-3 py-2.5 ring-1 ring-line" /></label>
                    <label class="block"><span class="text-sm font-bold">Address</span><input v-model="form.address" class="mt-1 w-full rounded-xl bg-paper px-3 py-2.5 ring-1 ring-line" /></label>
                    <p class="text-xs text-muted">To change your main phone ({{ phoneFormat(data.phone) }}), which you sign in with, please contact the school office.</p>
                    <div class="flex justify-end gap-2"><button type="button" class="press rounded-xl px-4 py-2 text-sm font-bold text-muted" @click="editing = null">Cancel</button><button type="submit" class="press rounded-xl bg-school px-4 py-2 text-sm font-bold text-school-text" :disabled="saving">Send to the school</button></div>
                </form>
                <dl v-else class="mt-2 grid gap-1 text-sm sm:grid-cols-2">
                    <div><dt class="text-muted">Email</dt><dd>{{ data.contact.email ?? '—' }}</dd></div>
                    <div><dt class="text-muted">Other phone</dt><dd>{{ data.contact.alt_phone ? phoneFormat(data.contact.alt_phone) : '—' }}</dd></div>
                    <div><dt class="text-muted">Occupation</dt><dd>{{ data.contact.occupation ?? '—' }}</dd></div>
                    <div><dt class="text-muted">Address</dt><dd>{{ data.contact.address ?? '—' }}</dd></div>
                </dl>
            </article>

            <!-- Each child -->
            <article v-for="child in data.children" :key="child.id" class="rounded-2xl bg-surface p-5 ring-1 ring-line" data-test="child-details">
                <h2 class="font-bold">{{ child.name }}</h2>

                <div class="mt-3 flex items-start justify-between gap-3">
                    <h3 class="text-sm font-bold text-muted">Emergency contacts</h3>
                    <button v-if="editing !== `emergency-${child.id}`" class="press text-sm font-bold text-muted" @click="edit('emergency', child)">Change</button>
                </div>
                <form v-if="editing === `emergency-${child.id}`" class="mt-2 space-y-2" @submit.prevent="save('emergency', child)">
                    <ErrorNote :message="formError" />
                    <div v-for="(row, i) in form.contacts" :key="i" class="grid gap-2 sm:grid-cols-3">
                        <input v-model="row.name" placeholder="Name" class="rounded-xl bg-paper px-3 py-2 ring-1 ring-line" />
                        <input v-model="row.phone" type="tel" placeholder="Phone" class="rounded-xl bg-paper px-3 py-2 ring-1 ring-line" />
                        <input v-model="row.relationship" placeholder="e.g. Grandmother" class="rounded-xl bg-paper px-3 py-2 ring-1 ring-line" />
                    </div>
                    <div class="flex justify-end gap-2"><button type="button" class="press rounded-xl px-4 py-2 text-sm font-bold text-muted" @click="editing = null">Cancel</button><button type="submit" class="press rounded-xl bg-school px-4 py-2 text-sm font-bold text-school-text" :disabled="saving">Send to the school</button></div>
                </form>
                <ul v-else class="mt-1 text-sm">
                    <li v-for="(c, i) in child.emergency" :key="i">{{ c.name }} <span class="text-muted">({{ c.relationship }})</span> {{ phoneFormat(c.phone) }}</li>
                    <li v-if="!child.emergency.length" class="text-muted">None on file.</li>
                </ul>

                <div class="mt-4 flex items-start justify-between gap-3">
                    <h3 class="text-sm font-bold text-muted">Allergies and medical notes</h3>
                    <button v-if="editing !== `medical-${child.id}`" class="press text-sm font-bold text-muted" @click="edit('medical', child)">Change</button>
                </div>
                <form v-if="editing === `medical-${child.id}`" class="mt-2 space-y-2" @submit.prevent="save('medical', child)">
                    <ErrorNote :message="formError" />
                    <input v-model="form.allergies" placeholder="Allergies, e.g. peanuts" class="w-full rounded-xl bg-paper px-3 py-2 ring-1 ring-line" />
                    <textarea v-model="form.medical_notes" rows="3" placeholder="Conditions or medicines the school should know about" class="w-full rounded-xl bg-paper px-3 py-2 ring-1 ring-line"></textarea>
                    <div class="flex justify-end gap-2"><button type="button" class="press rounded-xl px-4 py-2 text-sm font-bold text-muted" @click="editing = null">Cancel</button><button type="submit" class="press rounded-xl bg-school px-4 py-2 text-sm font-bold text-school-text" :disabled="saving">Send to the school</button></div>
                </form>
                <div v-else class="mt-1 text-sm">
                    <p v-if="child.medical.allergies"><b>Allergies:</b> {{ child.medical.allergies }}</p>
                    <p v-if="child.medical.medical_notes" class="whitespace-pre-line">{{ child.medical.medical_notes }}</p>
                    <p v-if="!child.medical.allergies && !child.medical.medical_notes" class="text-muted">None on file.</p>
                </div>
            </article>

            <article v-if="data.requests.length" class="rounded-2xl bg-surface p-5 ring-1 ring-line">
                <h2 class="font-bold">Your requests</h2>
                <ul class="mt-2 space-y-2 text-sm">
                    <li v-for="r in data.requests" :key="r.id" class="flex items-start justify-between gap-3">
                        <span>{{ kindLabel[r.kind] }}<template v-if="r.child"> for {{ r.child }}</template> <span class="text-muted">· {{ shortDate(r.asked_at) }}</span><span v-if="r.note" class="block text-muted">{{ r.note }}</span></span>
                        <span class="shrink-0 rounded-full px-2.5 py-0.5 text-xs font-bold capitalize" :class="statusTone[r.status]">{{ r.status === 'pending' ? 'Waiting' : r.status }}</span>
                    </li>
                </ul>
            </article>
        </template>
    </section>
</template>
