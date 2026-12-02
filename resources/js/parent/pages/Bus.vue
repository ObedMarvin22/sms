<script setup>
import { onMounted, onUnmounted, ref, watch } from 'vue';
import { api } from '../api.js';
import { session } from '../session.js';
import EmptyState from '../components/EmptyState.vue';
import ErrorNote from '../components/ErrorNote.vue';
import ErrorState from '../components/ErrorState.vue';
import Icon from '../components/Icon.vue';

// The school bus (Sprint 16): each child's route, stop and times, today's trips as the
// attendant marks them, and the days a child will not take the bus.
const riders = ref(null);
const tripOptions = ref([]);
const lastDay = ref('');
const error = ref(null);
const notice = ref(null);

const formFor = ref(null); // the child id whose "not taking the bus" form is open
const form = ref({ date: '', trips: 'both', note: '' });
const errors = ref({});
const formError = ref(null);
const saving = ref(false);

const tones = { on: 'bg-excused-soft text-excused', dropped: 'bg-present-soft text-present', returned: 'bg-late-soft text-late', not_here: 'bg-paper text-muted' };
const today = () => new Date().toLocaleDateString('en-CA');

async function load() {
    error.value = null;
    try {
        const response = await api('bus');
        riders.value = response.data;
        tripOptions.value = response.trips;
        lastDay.value = response.last_day;
    } catch (e) {
        error.value = e.message;
    }
}

function startAway(rider) {
    const afternoonGone = rider.today.afternoon !== null;
    form.value = { date: today(), trips: rider.trips === 'both' && rider.today.morning !== null ? 'afternoon' : rider.trips, note: '' };
    if (afternoonGone) {
        const tomorrow = new Date();
        tomorrow.setDate(tomorrow.getDate() + 1);
        form.value.date = tomorrow.toLocaleDateString('en-CA');
        form.value.trips = rider.trips;
    }
    errors.value = {};
    formError.value = null;
    notice.value = null;
    formFor.value = rider.child.id;
}

async function saveAway(rider) {
    saving.value = true;
    errors.value = {};
    formError.value = null;
    try {
        await api('bus-absences', { method: 'POST', body: { student_id: rider.child.id, ...form.value } });
        formFor.value = null;
        notice.value = `Done. The bus will not wait for ${rider.child.name}.`;
        await load();
    } catch (e) {
        errors.value = e.errors ?? {};
        formError.value = Object.keys(errors.value).length ? 'Please check the details below.' : e.message;
    } finally {
        saving.value = false;
    }
}

async function cancelAway(rider, day) {
    if (!window.confirm(`${rider.child.name} will take the bus on ${when(day.date)} after all?`)) {
        return;
    }
    try {
        await api(`bus-absences/${day.id}`, { method: 'DELETE' });
        await load();
    } catch (e) {
        notice.value = e.message;
    }
}

const fieldError = (name) => errors.value[name]?.[0] ?? null;
const when = (date) => (date === today() ? 'today' : new Date(`${date}T12:00:00`).toLocaleDateString('en-GB', { weekday: 'long', day: 'numeric', month: 'short' }));

// The attendant marks trips as they go: check again every 30 seconds while this page is open.
let timer = null;
onMounted(() => {
    load();
    timer = window.setInterval(() => document.visibilityState === 'visible' && load(), 30_000);
});
onUnmounted(() => window.clearInterval(timer));
watch(() => session.refreshes, load);
</script>

<template>
    <section class="mx-auto max-w-3xl">
        <RouterLink :to="{ name: 'children' }" class="press inline-flex items-center gap-1 text-sm font-bold text-muted hover:text-ink">
            <Icon name="back" size="size-4" /> Children
        </RouterLink>
        <h1 class="mt-3 text-2xl font-bold tracking-tight">School bus</h1>
        <p class="mt-1 text-muted">You get a notice when your child gets on and off the bus.</p>

        <p v-if="notice" class="mt-4 rounded-xl bg-present-soft px-3.5 py-3 text-sm" role="status">{{ notice }}</p>

        <ErrorState v-if="error" class="mt-6" :message="error" @retry="load" />
        <div v-else-if="riders === null" class="mt-6 space-y-3" aria-hidden="true"><div v-for="n in 2" :key="n" class="skeleton h-48 rounded-2xl"></div></div>
        <EmptyState v-else-if="riders.length === 0" class="mt-6" icon="bus" title="No school bus" text="None of your children takes the school bus. Ask the school office to add them to a route." />

        <article v-for="rider in riders ?? []" :key="rider.child.id" class="mt-6 overflow-hidden rounded-2xl bg-surface ring-1 ring-line" data-test="bus-child">
            <header class="flex items-start justify-between gap-3 p-4 pb-3">
                <div>
                    <h2 class="text-lg font-bold">{{ rider.child.name }}</h2>
                    <p class="text-sm text-muted">{{ rider.route }}<template v-if="rider.bus"> · {{ rider.bus.name }}, {{ rider.bus.registration }}</template></p>
                </div>
                <span class="grid size-10 shrink-0 place-items-center rounded-xl bg-paper text-ink"><Icon name="bus" /></span>
            </header>

            <div class="mx-4 rounded-xl bg-paper p-3.5">
                <p class="text-xs font-bold text-muted">Stop</p>
                <p class="font-bold">{{ rider.stop.name }}</p>
                <dl class="mt-2 grid grid-cols-2 gap-3 text-sm">
                    <div v-if="rider.trips !== 'afternoon'"><dt class="text-muted">Pick-up</dt><dd class="font-bold tabular-nums">{{ rider.stop.morning_at ?? '—' }}</dd></div>
                    <div v-if="rider.trips !== 'morning'"><dt class="text-muted">Drop-off</dt><dd class="font-bold tabular-nums">{{ rider.stop.afternoon_at ?? '—' }}</dd></div>
                </dl>
                <p v-if="rider.must_be_met" class="mt-3 flex gap-2 text-sm">
                    <Icon name="lock" size="size-4 shrink-0 mt-0.5" />
                    <span>{{ rider.child.name }} is handed only to someone on your list under Who can collect. If nobody on it is at the stop, {{ rider.child.name }} comes back to school.</span>
                </p>
            </div>

            <div class="p-4">
                <h3 class="text-sm font-bold">Today</h3>
                <ul class="mt-2 divide-y divide-line rounded-xl ring-1 ring-line">
                    <template v-for="trip in ['morning', 'afternoon']" :key="trip">
                        <li v-if="rider.trips === 'both' || rider.trips === trip" class="flex items-center justify-between gap-3 px-3.5 py-3" :data-test="`today-${trip}`">
                            <span>
                                <span class="block font-bold capitalize">{{ trip }}</span>
                                <span v-if="rider.today[trip]?.collector" class="block text-sm text-muted">Handed to {{ rider.today[trip].collector }}</span>
                            </span>
                            <span v-if="rider.today[trip]" class="shrink-0 rounded-full px-2.5 py-0.5 text-xs font-bold" :class="tones[rider.today[trip].status]">{{ rider.today[trip].label }} · {{ rider.today[trip].at }}</span>
                            <span v-else-if="rider.away.some((a) => a.date === today() && (a.trips === 'both' || a.trips === trip))" class="shrink-0 text-sm text-muted">Not taking the bus</span>
                            <span v-else class="shrink-0 text-sm text-muted">Not yet</span>
                        </li>
                    </template>
                </ul>

                <h3 v-if="rider.away.length" class="mt-5 text-sm font-bold">Not taking the bus</h3>
                <ul v-if="rider.away.length" class="mt-2 space-y-2">
                    <li v-for="day in rider.away" :key="day.id" class="flex items-center justify-between gap-3 rounded-xl bg-paper px-3.5 py-2.5 text-sm" data-test="away-day">
                        <span><span class="font-bold capitalize">{{ when(day.date) }}</span> · {{ day.trips_label }}<span v-if="day.note" class="text-muted"> · {{ day.note }}</span></span>
                        <button v-if="rider.can_change" class="press shrink-0 font-bold text-absent" @click="cancelAway(rider, day)">Undo</button>
                    </li>
                </ul>

                <form v-if="formFor === rider.child.id" class="mt-4 space-y-4 rounded-xl p-4 ring-1 ring-line" @submit.prevent="saveAway(rider)">
                    <ErrorNote :message="formError" />
                    <label class="block">
                        <span class="text-sm font-bold">Day</span>
                        <input v-model="form.date" type="date" :min="today()" :max="lastDay" class="mt-1 w-full rounded-xl bg-paper px-3 py-2.5 ring-1 ring-line" />
                        <span v-if="fieldError('date')" class="mt-1 block text-sm text-absent">{{ fieldError('date') }}</span>
                    </label>
                    <fieldset v-if="rider.trips === 'both'">
                        <legend class="text-sm font-bold">Which trips</legend>
                        <div class="mt-1 grid gap-2 sm:grid-cols-3">
                            <label v-for="t in tripOptions" :key="t.value" class="flex cursor-pointer items-center gap-2 rounded-xl bg-paper px-3 py-2.5 text-sm ring-1 ring-line has-[:checked]:ring-2 has-[:checked]:ring-school">
                                <input v-model="form.trips" type="radio" name="trips" :value="t.value" class="accent-current" /> {{ t.label }}
                            </label>
                        </div>
                        <span v-if="fieldError('trips')" class="mt-1 block text-sm text-absent">{{ fieldError('trips') }}</span>
                    </fieldset>
                    <label class="block">
                        <span class="text-sm font-bold">Note for the bus <span class="font-normal text-muted">(optional)</span></span>
                        <input v-model="form.note" maxlength="200" placeholder="e.g. I will drop her myself" class="mt-1 w-full rounded-xl bg-paper px-3 py-2.5 ring-1 ring-line" />
                    </label>
                    <div class="flex justify-end gap-2">
                        <button type="button" class="press rounded-xl px-4 py-2.5 text-sm font-bold text-muted" @click="formFor = null">Cancel</button>
                        <button type="submit" class="press rounded-xl bg-school px-4 py-2.5 text-sm font-bold text-school-text disabled:opacity-60" :disabled="saving">{{ saving ? 'Saving…' : 'Tell the bus' }}</button>
                    </div>
                </form>
                <button v-else-if="rider.can_change" class="press mt-4 w-full rounded-xl px-4 py-2.5 text-sm font-bold ring-1 ring-line hover:bg-paper" data-test="not-today" @click="startAway(rider)">Not taking the bus…</button>
            </div>
        </article>
    </section>
</template>
