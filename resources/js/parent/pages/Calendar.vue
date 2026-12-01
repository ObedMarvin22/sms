<script setup>
import { computed, onMounted, ref, watch } from 'vue';
import { api, download } from '../api.js';
import { session } from '../session.js';
import EmptyState from '../components/EmptyState.vue';
import ErrorState from '../components/ErrorState.vue';
import Icon from '../components/Icon.vue';

// The school calendar (Parent app 2): terms, holidays, closures and events for the year, with
// "Add to my calendar" for one date or the whole year (.ics).
const events = ref(null);
const terms = ref([]);
const error = ref(null);
const notice = ref(null);
const showPast = ref(false);

const tones = { holiday: 'bg-absent-soft text-absent', closure: 'bg-late-soft text-late', event: 'bg-excused-soft text-excused' };

async function load() {
    error.value = null;
    try {
        const response = await api('calendar');
        events.value = response.data;
        terms.value = response.terms;
    } catch (e) {
        error.value = e.message;
    }
}

const visible = computed(() => (events.value ?? []).filter((e) => showPast.value || !e.past));
const pastCount = computed(() => (events.value ?? []).filter((e) => e.past).length);

/** Upcoming dates grouped by month: [['December 2026', [...]], ...]. */
const months = computed(() => {
    const groups = new Map();
    for (const e of visible.value) {
        const label = new Date(`${e.starts_on}T00:00:00`).toLocaleDateString('en-GB', { month: 'long', year: 'numeric' });
        groups.set(label, [...(groups.get(label) ?? []), e]);
    }
    return [...groups.entries()];
});

const day = (iso) => new Date(`${iso}T00:00:00`);
// A holiday on a Saturday or Sunday changes nothing for school, so it does not say "no school".
const weekendOnly = (e) => e.starts_on === e.ends_on && [0, 6].includes(day(e.starts_on).getDay());
const termDates = (t) => `${day(t.starts_on).toLocaleDateString('en-GB', { day: 'numeric', month: 'short' })} – ${day(t.ends_on).toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric' })}`;

async function addToCalendar(event = null) {
    notice.value = null;
    try {
        await download(event ? `calendar/${event.id}.ics` : 'calendar.ics', event ? 'school-date.ics' : 'school-calendar.ics');
        notice.value = 'Open the downloaded file to add it to your calendar.';
    } catch (e) {
        notice.value = e.message;
    }
}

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
                <h1 class="text-2xl font-bold tracking-tight">School calendar</h1>
                <p class="mt-1 text-muted">Term dates, holidays and school events.</p>
            </div>
            <button v-if="events?.length || terms.length" class="press shrink-0 rounded-xl bg-school px-3.5 py-2.5 text-sm font-bold text-school-text" data-test="add-all" @click="addToCalendar()">
                Add all to my calendar
            </button>
        </div>

        <p v-if="notice" class="mt-4 rounded-xl bg-present-soft px-3.5 py-2.5 text-sm" role="status">{{ notice }}</p>

        <ErrorState v-if="error" class="mt-6" :message="error" @retry="load" />
        <div v-else-if="events === null" class="mt-6 space-y-3" aria-hidden="true"><div v-for="n in 3" :key="n" class="skeleton h-16 rounded-2xl"></div></div>
        <template v-else>
            <ul v-if="terms.length" class="mt-6 grid gap-2 sm:grid-cols-3">
                <li v-for="t in terms" :key="t.name" class="rounded-2xl bg-surface p-3.5 ring-1" :class="t.current ? 'ring-school' : 'ring-line'">
                    <p class="text-sm text-muted">{{ t.name }}<span v-if="t.current" class="font-bold text-school"> · now</span></p>
                    <p class="font-bold">{{ termDates(t) }}</p>
                </li>
            </ul>

            <EmptyState v-if="visible.length === 0" class="mt-6" icon="calendar" title="Nothing coming up" text="Holidays and school events appear here when the school adds them." />

            <div v-for="[month, list] in months" :key="month" class="mt-6">
                <h2 class="mb-2 text-sm font-bold text-muted">{{ month }}</h2>
                <ul class="divide-y divide-line overflow-hidden rounded-2xl bg-surface ring-1 ring-line">
                    <li v-for="e in list" :key="e.id" class="flex items-start gap-3 p-4" :class="e.past ? 'opacity-60' : ''" data-test="calendar-date">
                        <div class="w-11 shrink-0 text-center">
                            <p class="text-xl leading-none font-bold">{{ day(e.starts_on).getDate() }}</p>
                            <p class="mt-0.5 text-xs text-muted uppercase">{{ day(e.starts_on).toLocaleDateString('en-GB', { weekday: 'short' }) }}</p>
                        </div>
                        <div class="min-w-0 flex-1">
                            <p class="font-bold">{{ e.title }}</p>
                            <p class="text-sm text-muted">{{ e.when }}<template v-if="e.closed && !weekendOnly(e)"> · no school</template></p>
                            <p v-if="e.note" class="mt-0.5 text-sm">{{ e.note }}</p>
                            <span class="mt-1.5 inline-block rounded-full px-2 py-0.5 text-xs font-bold" :class="tones[e.kind]">{{ e.kind_label }}</span>
                        </div>
                        <button v-if="!e.past" class="press shrink-0 rounded-lg p-2 text-muted hover:text-ink" :aria-label="`Add ${e.title} to my calendar`" @click="addToCalendar(e)">
                            <Icon name="download" size="size-5" />
                        </button>
                    </li>
                </ul>
            </div>

            <button v-if="pastCount && !showPast" class="press mt-5 text-sm font-bold text-muted hover:text-ink" @click="showPast = true">Show {{ pastCount }} earlier {{ pastCount === 1 ? 'date' : 'dates' }}</button>
        </template>
    </section>
</template>
