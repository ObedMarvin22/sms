<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { api, fetchBlob } from '../api.js';
import { session } from '../session.js';
import { phone as phoneFormat, shortDate } from '../format.js';
import EmptyState from '../components/EmptyState.vue';
import ErrorNote from '../components/ErrorNote.vue';
import ErrorState from '../components/ErrorState.vue';
import Icon from '../components/Icon.vue';

// Who may collect the children (SPEC section 11). Adding a person needs the code the school
// texts to this parent; the person then gets their own PIN by SMS.
const people = ref(null);
const children = ref([]);
const manageable = ref([]);
const error = ref(null);
const photos = ref({});

const adding = ref(false);
const saving = ref(false);
const formError = ref(null);
const fieldErrors = ref({});
const form = ref(blankForm());
const photoFile = ref(null);
const photoPreview = ref(null);

const confirming = ref(null); // person id waiting for the code
const code = ref('');
const codeError = ref(null);
const notice = ref(null);

// One-time substitutes: someone else, for one day only, named before the school's cut-off.
const substitutes = ref([]);
const cutoff = ref('13:00');
const subbing = ref(false);
const subSaving = ref(false);
const subErrors = ref({});
const subError = ref(null);
const sub = ref(blankSub());

function todayIso() {
    const now = new Date();

    return `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}-${String(now.getDate()).padStart(2, '0')}`;
}

function blankSub() {
    return { name: '', phone: '', relationship: '', student_ids: [], pickup_on: todayIso() };
}

function startSub() {
    sub.value = blankSub();
    if (manageableChildren.value.length === 1) {
        sub.value.student_ids = [manageableChildren.value[0].id];
    }
    subErrors.value = {};
    subError.value = null;
    subbing.value = true;
}

async function saveSub() {
    subSaving.value = true;
    subErrors.value = {};
    subError.value = null;
    try {
        const body = new FormData();
        for (const key of ['name', 'phone', 'relationship', 'pickup_on']) body.append(key, sub.value[key]);
        sub.value.student_ids.forEach((id) => body.append('student_ids[]', id));
        const saved = (await api('substitutes', { method: 'POST', body })).data;
        subbing.value = false;
        notice.value = `${saved.name} has been texted a one-time code. The school has been told.`;
        await load();
    } catch (e) {
        subErrors.value = e.errors ?? {};
        subError.value = Object.keys(subErrors.value).length ? 'Please check the details below.' : e.message;
    } finally {
        subSaving.value = false;
    }
}

async function cancelSub(item) {
    if (!window.confirm(`Cancel ${item.name}? Their code will stop working.`)) {
        return;
    }
    try {
        await api(`substitutes/${item.id}`, { method: 'DELETE' });
        notice.value = `${item.name} can no longer collect with that code.`;
        await load();
    } catch (e) {
        notice.value = e.message;
    }
}

const subError2 = (name) => subErrors.value[name]?.[0] ?? null;

function blankForm() {
    return { name: '', phone: '', relationship: '', kind: 'relative', vehicle_type: '', vehicle_plate: '', student_ids: [], permanent: true, valid_from: '', valid_until: '' };
}

const kinds = [
    { value: 'relative', label: 'Relative or family friend' },
    { value: 'driver', label: 'Driver' },
    { value: 'rider', label: 'Motorbike rider' },
    { value: 'other', label: 'Other' },
];
const needsVehicle = computed(() => ['driver', 'rider'].includes(form.value.kind));
const manageableChildren = computed(() => children.value.filter((c) => manageable.value.includes(c.id)));

async function load() {
    error.value = null;
    try {
        const [list, kids, subs] = await Promise.all([api('pickup-persons'), api('children'), api('substitutes')]);
        people.value = list.data;
        substitutes.value = subs.data;
        cutoff.value = subs.cutoff ?? cutoff.value;
        manageable.value = list.can_manage ?? [];
        children.value = kids.data;
        for (const person of people.value.filter((p) => p.has_photo && !photos.value[p.id])) {
            fetchBlob(`pickup-persons/${person.id}/photo`)
                .then((blob) => (photos.value = { ...photos.value, [person.id]: URL.createObjectURL(blob) }))
                .catch(() => {});
        }
    } catch (e) {
        error.value = e.message;
    }
}

function startAdd() {
    form.value = blankForm();
    if (manageableChildren.value.length === 1) {
        form.value.student_ids = [manageableChildren.value[0].id];
    }
    photoFile.value = null;
    photoPreview.value = null;
    formError.value = null;
    fieldErrors.value = {};
    adding.value = true;
}

function choosePhoto(event) {
    const file = event.target.files?.[0] ?? null;
    photoFile.value = file;
    photoPreview.value = file ? URL.createObjectURL(file) : null;
}

async function save() {
    saving.value = true;
    formError.value = null;
    fieldErrors.value = {};
    try {
        const body = new FormData();
        for (const key of ['name', 'phone', 'relationship', 'kind']) body.append(key, form.value[key]);
        if (needsVehicle.value) {
            body.append('vehicle_type', form.value.vehicle_type);
            body.append('vehicle_plate', form.value.vehicle_plate);
        }
        form.value.student_ids.forEach((id) => body.append('student_ids[]', id));
        if (!form.value.permanent) {
            body.append('valid_from', form.value.valid_from);
            body.append('valid_until', form.value.valid_until);
        }
        if (photoFile.value) body.append('photo', photoFile.value);

        const person = (await api('pickup-persons', { method: 'POST', body })).data;
        adding.value = false;
        confirming.value = person.id;
        code.value = '';
        await load();
    } catch (e) {
        fieldErrors.value = e.errors ?? {};
        formError.value = Object.keys(fieldErrors.value).length ? 'Please check the details below.' : e.message;
    } finally {
        saving.value = false;
    }
}

const fieldError = (name) => fieldErrors.value[name]?.[0] ?? null;

async function confirm(person) {
    codeError.value = null;
    try {
        await api(`pickup-persons/${person.id}/confirm`, { method: 'POST', body: { code: code.value } });
        confirming.value = null;
        notice.value = `${person.name} can now collect. We have texted them their pickup PIN.`;
        await load();
    } catch (e) {
        codeError.value = e.field('code') ?? e.message;
    }
}

async function resendCode(person) {
    codeError.value = null;
    try {
        await api(`pickup-persons/${person.id}/resend-code`, { method: 'POST' });
        notice.value = 'We have sent you a new code.';
    } catch (e) {
        codeError.value = e.message;
    }
}

async function resendPin(person) {
    try {
        await api(`pickup-persons/${person.id}/resend-pin`, { method: 'POST' });
        notice.value = `A new PIN has been texted to ${person.name}. The old one no longer works.`;
    } catch (e) {
        notice.value = e.message;
    }
}

async function remove(person) {
    if (!window.confirm(`Remove ${person.name}? They will not be able to collect from now on.`)) {
        return;
    }
    try {
        await api(`pickup-persons/${person.id}`, { method: 'DELETE' });
        notice.value = `${person.name} has been removed.`;
        await load();
    } catch (e) {
        notice.value = e.message;
    }
}

function dates(child) {
    if (!child.from && !child.until) return 'always';
    return `${shortDate(child.from ?? child.until)} to ${shortDate(child.until)}`;
}

onMounted(load);
onBeforeUnmount(() => Object.values(photos.value).forEach((url) => URL.revokeObjectURL(url)));
watch(() => session.refreshes, load);
</script>

<template>
    <section class="mx-auto max-w-3xl">
        <RouterLink :to="{ name: 'children' }" class="press inline-flex items-center gap-1 text-sm font-bold text-muted hover:text-ink">
            <Icon name="back" size="size-4" /> Children
        </RouterLink>
        <div class="mt-3 flex items-start justify-between gap-4">
            <div>
                <h1 class="text-2xl font-bold tracking-tight">Who can collect</h1>
                <p class="mt-1 text-muted">People you trust to pick your children up. Staff check their face and PIN at the gate.</p>
            </div>
            <button v-if="!adding && manageableChildren.length" class="press inline-flex shrink-0 items-center gap-2 rounded-xl bg-school px-4 py-2.5 text-sm font-bold text-school-text" data-test="add-person" @click="startAdd">
                <Icon name="user" size="size-4.5" /> Add a person
            </button>
        </div>

        <p v-if="notice" class="mt-4 flex items-start gap-2 rounded-xl bg-present-soft px-3.5 py-3 text-sm" role="status">
            <Icon name="check" size="size-4" class="mt-0.5 shrink-0 text-present" /> <span class="flex-1">{{ notice }}</span>
            <button class="press font-bold text-muted" aria-label="Dismiss" @click="notice = null">×</button>
        </p>

        <!-- Adding a person -->
        <form v-if="adding" class="mt-6 space-y-4 rounded-2xl bg-surface p-5 ring-1 ring-line" data-test="person-form" @submit.prevent="save">
            <h2 class="text-lg font-bold">Add a person</h2>
            <ErrorNote :message="formError" />

            <fieldset>
                <legend class="text-sm font-bold">Who may they collect?</legend>
                <label v-for="child in manageableChildren" :key="child.id" class="mt-2 flex items-center gap-2">
                    <input v-model="form.student_ids" type="checkbox" :value="child.id" class="size-5 accent-[var(--school)]" /> {{ child.name }}
                </label>
                <p v-if="fieldError('student_ids')" class="mt-1 text-sm text-absent">{{ fieldError('student_ids') }}</p>
            </fieldset>

            <label class="block">
                <span class="text-sm font-bold">Full name</span>
                <input v-model="form.name" class="mt-1 w-full rounded-xl bg-paper px-3 py-2.5 ring-1 ring-line outline-none focus:ring-2 focus:ring-school" autocomplete="off" />
                <span v-if="fieldError('name')" class="mt-1 block text-sm text-absent">{{ fieldError('name') }}</span>
            </label>
            <div class="grid gap-4 sm:grid-cols-2">
                <label class="block">
                    <span class="text-sm font-bold">Phone</span>
                    <input v-model="form.phone" type="tel" inputmode="tel" placeholder="024 412 3456" class="mt-1 w-full rounded-xl bg-paper px-3 py-2.5 ring-1 ring-line outline-none focus:ring-2 focus:ring-school" />
                    <span class="mt-1 block text-xs text-muted">Their pickup PIN is texted to this number.</span>
                    <span v-if="fieldError('phone')" class="mt-1 block text-sm text-absent">{{ fieldError('phone') }}</span>
                </label>
                <label class="block">
                    <span class="text-sm font-bold">How they are related</span>
                    <input v-model="form.relationship" placeholder="e.g. Aunt, family driver" class="mt-1 w-full rounded-xl bg-paper px-3 py-2.5 ring-1 ring-line outline-none focus:ring-2 focus:ring-school" />
                    <span v-if="fieldError('relationship')" class="mt-1 block text-sm text-absent">{{ fieldError('relationship') }}</span>
                </label>
            </div>
            <label class="block">
                <span class="text-sm font-bold">They are a</span>
                <select v-model="form.kind" class="mt-1 w-full rounded-xl bg-paper px-3 py-2.5 ring-1 ring-line outline-none focus:ring-2 focus:ring-school">
                    <option v-for="kind in kinds" :key="kind.value" :value="kind.value">{{ kind.label }}</option>
                </select>
            </label>
            <div v-if="needsVehicle" class="grid gap-4 sm:grid-cols-2">
                <label class="block">
                    <span class="text-sm font-bold">Vehicle</span>
                    <input v-model="form.vehicle_type" placeholder="e.g. Silver Toyota Corolla" class="mt-1 w-full rounded-xl bg-paper px-3 py-2.5 ring-1 ring-line outline-none focus:ring-2 focus:ring-school" />
                </label>
                <label class="block">
                    <span class="text-sm font-bold">Number plate</span>
                    <input v-model="form.vehicle_plate" placeholder="e.g. GR 1234-24" class="mt-1 w-full rounded-xl bg-paper px-3 py-2.5 uppercase ring-1 ring-line outline-none focus:ring-2 focus:ring-school" />
                    <span v-if="fieldError('vehicle_plate')" class="mt-1 block text-sm text-absent">{{ fieldError('vehicle_plate') }}</span>
                </label>
            </div>

            <fieldset>
                <legend class="text-sm font-bold">For how long?</legend>
                <label class="mt-2 flex items-center gap-2"><input v-model="form.permanent" type="radio" :value="true" class="size-5 accent-[var(--school)]" /> Until I remove them</label>
                <label class="mt-2 flex items-center gap-2"><input v-model="form.permanent" type="radio" :value="false" class="size-5 accent-[var(--school)]" /> Only on some dates</label>
                <div v-if="!form.permanent" class="mt-3 grid grid-cols-2 gap-3">
                    <label class="block"><span class="text-sm">From</span><input v-model="form.valid_from" type="date" class="mt-1 w-full rounded-xl bg-paper px-3 py-2 ring-1 ring-line" /></label>
                    <label class="block"><span class="text-sm">Until</span><input v-model="form.valid_until" type="date" class="mt-1 w-full rounded-xl bg-paper px-3 py-2 ring-1 ring-line" /></label>
                </div>
                <p v-if="fieldError('valid_until')" class="mt-1 text-sm text-absent">{{ fieldError('valid_until') }}</p>
            </fieldset>

            <div>
                <span class="text-sm font-bold">Photo of their face{{ form.permanent ? '' : ' (optional)' }}</span>
                <p class="text-xs text-muted">A clear, recent photo. Staff compare it with the person at the gate.</p>
                <div class="mt-2 flex items-center gap-3">
                    <img v-if="photoPreview" :src="photoPreview" alt="" class="size-16 rounded-xl object-cover ring-1 ring-line" />
                    <label class="press inline-flex cursor-pointer items-center gap-2 rounded-xl px-3 py-2 text-sm font-bold ring-1 ring-line">
                        <Icon name="install" size="size-4" /> {{ photoFile ? 'Change photo' : 'Take or choose a photo' }}
                        <input type="file" accept="image/jpeg,image/png,image/webp" capture="user" class="sr-only" @change="choosePhoto" />
                    </label>
                </div>
                <p v-if="fieldError('photo')" class="mt-1 text-sm text-absent">{{ fieldError('photo') }}</p>
            </div>

            <div class="flex justify-end gap-2 pt-2">
                <button type="button" class="press rounded-xl px-4 py-2.5 text-sm font-bold text-muted" @click="adding = false">Cancel</button>
                <button type="submit" class="press rounded-xl bg-school px-4 py-2.5 text-sm font-bold text-school-text disabled:opacity-60" :disabled="saving">{{ saving ? 'Saving…' : 'Continue' }}</button>
            </div>
            <p class="text-xs text-muted">Next, we text you a code to confirm it is really you.</p>
        </form>

        <ErrorState v-else-if="error" class="mt-6" :message="error" @retry="load" />

        <div v-else-if="people === null" class="mt-6 space-y-3" aria-hidden="true">
            <div v-for="n in 2" :key="n" class="flex gap-3 rounded-2xl bg-surface p-4 ring-1 ring-line"><div class="skeleton size-14 rounded-xl"></div><div class="flex-1 space-y-2"><div class="skeleton h-4 w-1/3"></div><div class="skeleton h-3 w-2/3"></div></div></div>
        </div>

        <EmptyState v-else-if="people.length === 0" class="mt-6" icon="children" title="Only you can collect for now" text="Add a relative, driver or rider you trust. The school checks them at the gate." />

        <ul v-else class="mt-6 space-y-3">
            <li v-for="person in people" :key="person.id" class="rounded-2xl bg-surface p-4 ring-1 ring-line" data-test="person">
                <div class="flex gap-3">
                    <img v-if="photos[person.id]" :src="photos[person.id]" alt="" class="size-14 shrink-0 rounded-xl object-cover" />
                    <span v-else class="grid size-14 shrink-0 place-items-center rounded-xl bg-paper text-lg font-bold">{{ person.name[0] }}</span>
                    <div class="min-w-0 flex-1">
                        <p class="font-bold">{{ person.name }}</p>
                        <p class="text-sm text-muted">{{ person.relationship }} · {{ phoneFormat(person.phone) }}<template v-if="person.vehicle"> · {{ person.vehicle }}</template></p>
                        <p class="mt-1 text-sm">
                            Collects <template v-for="(child, i) in person.children" :key="child.id"><template v-if="i">, </template><b>{{ child.name }}</b> ({{ dates(child) }})</template>
                        </p>
                        <p class="mt-1 text-xs text-muted">Added by {{ person.added_by_me ? 'you' : person.added_by }}<template v-if="person.verified"> · checked by the school</template></p>
                    </div>
                </div>

                <!-- Waiting for the SMS code -->
                <form v-if="person.status === 'pending' && person.added_by_me" class="mt-3 rounded-xl bg-late-soft p-3" @submit.prevent="confirm(person)">
                    <label class="text-sm font-bold" :for="`code-${person.id}`">Enter the code we texted you</label>
                    <div class="mt-2 flex gap-2">
                        <input :id="`code-${person.id}`" v-model="code" inputmode="numeric" maxlength="6" autocomplete="one-time-code" class="w-32 rounded-xl bg-surface px-3 py-2 text-center text-lg tracking-widest ring-1 ring-line" @focus="confirming = person.id" />
                        <button type="submit" class="press rounded-xl bg-school px-4 py-2 text-sm font-bold text-school-text">Confirm</button>
                    </div>
                    <p v-if="codeError && confirming === person.id" class="mt-1 text-sm text-absent" role="alert">{{ codeError }}</p>
                    <button type="button" class="press mt-2 text-sm font-bold text-muted" @click="resendCode(person)">Send me a new code</button>
                </form>
                <p v-else-if="person.status === 'pending'" class="mt-3 text-sm text-muted">Waiting for {{ person.added_by }} to confirm.</p>

                <div v-else-if="manageable.some((id) => person.children.some((c) => c.id === id))" class="mt-3 flex flex-wrap gap-2">
                    <button class="press rounded-lg px-3 py-1.5 text-sm font-bold ring-1 ring-line" @click="resendPin(person)">Send a new PIN</button>
                    <button class="press rounded-lg px-3 py-1.5 text-sm font-bold text-absent ring-1 ring-line" data-test="remove" @click="remove(person)">Remove</button>
                </div>
            </li>
        </ul>

        <!-- Someone else, for one day only -->
        <section v-if="people !== null && manageableChildren.length" class="mt-8" data-test="substitutes">
            <div class="flex items-start justify-between gap-4">
                <div>
                    <h2 class="text-lg font-bold">Someone else, just for one day</h2>
                    <p class="text-sm text-muted">They get a one-time code by SMS. For today, name them before {{ cutoff }}.</p>
                </div>
                <button v-if="!subbing" class="press shrink-0 rounded-xl px-3.5 py-2 text-sm font-bold ring-1 ring-line" data-test="add-substitute" @click="startSub">Name someone</button>
            </div>

            <form v-if="subbing" class="mt-4 space-y-4 rounded-2xl bg-surface p-5 ring-1 ring-line" @submit.prevent="saveSub">
                <ErrorNote :message="subError" />
                <fieldset>
                    <legend class="text-sm font-bold">Who will they collect?</legend>
                    <label v-for="child in manageableChildren" :key="child.id" class="mt-2 flex items-center gap-2">
                        <input v-model="sub.student_ids" type="checkbox" :value="child.id" class="size-5 accent-[var(--school)]" /> {{ child.name }}
                    </label>
                    <p v-if="subError2('student_ids')" class="mt-1 text-sm text-absent">{{ subError2('student_ids') }}</p>
                </fieldset>
                <label class="block">
                    <span class="text-sm font-bold">Day</span>
                    <input v-model="sub.pickup_on" type="date" :min="todayIso()" class="mt-1 w-full rounded-xl bg-paper px-3 py-2.5 ring-1 ring-line sm:w-56" />
                    <span v-if="subError2('pickup_on')" class="mt-1 block text-sm text-absent">{{ subError2('pickup_on') }}</span>
                </label>
                <label class="block">
                    <span class="text-sm font-bold">Full name</span>
                    <input v-model="sub.name" class="mt-1 w-full rounded-xl bg-paper px-3 py-2.5 ring-1 ring-line outline-none focus:ring-2 focus:ring-school" />
                    <span v-if="subError2('name')" class="mt-1 block text-sm text-absent">{{ subError2('name') }}</span>
                </label>
                <div class="grid gap-4 sm:grid-cols-2">
                    <label class="block">
                        <span class="text-sm font-bold">Phone</span>
                        <input v-model="sub.phone" type="tel" inputmode="tel" placeholder="024 412 3456" class="mt-1 w-full rounded-xl bg-paper px-3 py-2.5 ring-1 ring-line outline-none focus:ring-2 focus:ring-school" />
                        <span v-if="subError2('phone')" class="mt-1 block text-sm text-absent">{{ subError2('phone') }}</span>
                    </label>
                    <label class="block">
                        <span class="text-sm font-bold">Who they are</span>
                        <input v-model="sub.relationship" placeholder="e.g. Neighbour" class="mt-1 w-full rounded-xl bg-paper px-3 py-2.5 ring-1 ring-line outline-none focus:ring-2 focus:ring-school" />
                        <span v-if="subError2('relationship')" class="mt-1 block text-sm text-absent">{{ subError2('relationship') }}</span>
                    </label>
                </div>
                <div class="flex justify-end gap-2">
                    <button type="button" class="press rounded-xl px-4 py-2.5 text-sm font-bold text-muted" @click="subbing = false">Cancel</button>
                    <button type="submit" class="press rounded-xl bg-school px-4 py-2.5 text-sm font-bold text-school-text disabled:opacity-60" :disabled="subSaving">{{ subSaving ? 'Sending…' : 'Send them a code' }}</button>
                </div>
            </form>

            <ul v-if="substitutes.length" class="mt-4 space-y-2">
                <li v-for="item in substitutes" :key="item.id" class="flex items-start gap-3 rounded-2xl bg-surface p-4 ring-1 ring-line" data-test="substitute">
                    <span class="grid size-10 shrink-0 place-items-center rounded-xl bg-late-soft text-late"><Icon name="calendar" size="size-5" /></span>
                    <div class="min-w-0 flex-1">
                        <p class="font-bold">{{ item.name }} <span class="font-normal text-muted">({{ item.relationship }})</span></p>
                        <p class="text-sm">{{ item.pickup_on === todayIso() ? 'Today' : shortDate(item.pickup_on) }}: {{ item.children.map((c) => c.name).join(', ') }}</p>
                        <p class="text-xs text-muted">{{ item.used ? 'Collected' : `Named by ${item.added_by_me ? 'you' : item.added_by}` }}</p>
                    </div>
                    <button v-if="!item.used" class="press text-sm font-bold text-absent" @click="cancelSub(item)">Cancel</button>
                </li>
            </ul>
        </section>
    </section>
</template>
