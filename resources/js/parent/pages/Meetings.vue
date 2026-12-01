<script setup>
import { onMounted, ref, watch } from 'vue';
import { api } from '../api.js';
import { session } from '../session.js';
import EmptyState from '../components/EmptyState.vue';
import ErrorNote from '../components/ErrorNote.vue';
import ErrorState from '../components/ErrorState.vue';
import Icon from '../components/Icon.vue';

// PTA meetings (Sprint 12): for each child, the teachers to meet and their free times. One time
// per teacher per child; the app greys out times the parent is already with another teacher.
const meetings = ref(null);
const error = ref(null);
const notice = ref(null);

// The open picker: { meetingId, childId, teacherId, bookingId (when changing), time, topic }.
const picker = ref(null);
const saving = ref(false);
const pickError = ref(null);

async function load() {
    error.value = null;
    try {
        meetings.value = (await api('meetings')).data;
    } catch (e) {
        error.value = e.message;
    }
}

function open(meeting, child, teacher, booking = null) {
    notice.value = null;
    pickError.value = null;
    picker.value = { meetingId: meeting.id, childId: child.id, teacherId: teacher.id, bookingId: booking?.id ?? null, time: null, topic: '' };
}

const isOpen = (meeting, child, teacher) => picker.value?.meetingId === meeting.id && picker.value.childId === child.id && picker.value.teacherId === teacher.id;

// Every slot, marked free, taken, or clashing with the parent's own time with someone else.
function times(meeting, teacher) {
    return meeting.slots.map((t) => {
        const withTeacher = meeting.busy[t];
        const own = teacher.booking?.mine && teacher.booking.starts_at === t;
        if (own) {
            return { t, state: 'own' };
        }
        if (withTeacher) {
            return { t, state: 'busy', note: `You are with ${withTeacher}` };
        }
        return { t, state: teacher.free.includes(t) ? 'free' : 'taken' };
    });
}

async function confirm(meeting, child, teacher) {
    const p = picker.value;
    saving.value = true;
    pickError.value = null;
    try {
        if (p.bookingId) {
            await api(`meeting-bookings/${p.bookingId}`, { method: 'PATCH', body: { starts_at: p.time } });
            notice.value = `Moved: ${child.name} with ${teacher.name} at ${p.time}.`;
        } else {
            await api(`meetings/${meeting.id}/bookings`, { method: 'POST', body: { student_id: child.id, staff_id: teacher.id, starts_at: p.time, topic: p.topic } });
            notice.value = `Booked: ${child.name} with ${teacher.name} at ${p.time}.`;
        }
        picker.value = null;
        await load();
    } catch (e) {
        pickError.value = Object.values(e.errors ?? {})[0]?.[0] ?? e.message;
        await load(); // someone may have just taken the time
    } finally {
        saving.value = false;
    }
}

async function cancel(child, teacher) {
    if (!window.confirm(`Cancel ${child.name}'s time with ${teacher.name} at ${teacher.booking.starts_at}?`)) {
        return;
    }
    try {
        await api(`meeting-bookings/${teacher.booking.id}`, { method: 'DELETE' });
        notice.value = `Cancelled your time with ${teacher.name}.`;
        await load();
    } catch (e) {
        notice.value = e.message;
    }
}

const bookedCount = (meeting) => meeting.children.reduce((n, c) => n + c.teachers.filter((t) => t.booking).length, 0);
const teacherCount = (meeting) => meeting.children.reduce((n, c) => n + c.teachers.length, 0);

onMounted(load);
watch(() => session.refreshes, load);
</script>

<template>
    <section class="mx-auto max-w-3xl">
        <RouterLink :to="{ name: 'children' }" class="press inline-flex items-center gap-1 text-sm font-bold text-muted hover:text-ink">
            <Icon name="back" size="size-4" /> Children
        </RouterLink>
        <h1 class="mt-3 text-2xl font-bold tracking-tight">PTA meetings</h1>
        <p class="mt-1 text-muted">Book a time with each of your children's teachers.</p>

        <p v-if="notice" class="mt-4 rounded-xl bg-present-soft px-3.5 py-2.5 text-sm" role="status" data-test="meeting-notice">{{ notice }}</p>

        <ErrorState v-if="error" class="mt-6" :message="error" @retry="load" />
        <div v-else-if="meetings === null" class="mt-6 space-y-3" aria-hidden="true"><div v-for="n in 3" :key="n" class="skeleton h-20 rounded-2xl"></div></div>
        <EmptyState v-else-if="meetings.length === 0" class="mt-6" icon="calendar" title="No meeting coming up" text="When the school sets a PTA meeting day, you can book your times here." />

        <article v-for="m in meetings ?? []" :key="m.id" class="mt-6" data-test="meeting">
            <header class="rounded-2xl bg-surface p-4 ring-1 ring-line">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <h2 class="text-lg font-bold">{{ m.title }}</h2>
                        <p class="text-muted">{{ m.when }} · {{ m.slot_minutes }} minutes each</p>
                    </div>
                    <span class="shrink-0 rounded-full bg-paper px-2.5 py-1 text-xs font-bold tabular-nums">{{ bookedCount(m) }} of {{ teacherCount(m) }} booked</span>
                </div>
                <p v-if="m.note" class="mt-2 text-sm">{{ m.note }}</p>
                <p class="mt-3 flex items-center gap-1.5 text-sm" :class="m.booking === 'open' ? 'text-present' : 'text-muted'">
                    <Icon name="clock" size="size-4" />
                    <template v-if="m.booking === 'open'">Booking open until {{ m.closes }}</template>
                    <template v-else-if="m.booking === 'soon'">Booking opens {{ m.opens }}</template>
                    <template v-else>Booking has closed. Contact the school to change a time.</template>
                </p>
            </header>

            <div v-for="c in m.children" :key="c.id" class="mt-4">
                <h3 class="mb-2 text-sm font-bold text-muted">{{ c.name }}<template v-if="c.stream"> · {{ c.stream }}</template></h3>
                <ul class="divide-y divide-line overflow-hidden rounded-2xl bg-surface ring-1 ring-line">
                    <li v-for="t in c.teachers" :key="t.id" class="p-4" data-test="meeting-teacher">
                        <div class="flex items-start gap-3">
                            <div class="min-w-0 flex-1">
                                <p class="font-bold">{{ t.name }}</p>
                                <p class="text-sm text-muted">{{ t.role }}<template v-if="t.location"> · {{ t.location }}</template></p>
                            </div>
                            <template v-if="t.booking">
                                <span class="shrink-0 rounded-lg bg-present-soft px-2.5 py-1 font-bold tabular-nums text-present" data-test="booked-time">{{ t.booking.starts_at }}</span>
                            </template>
                            <button v-else-if="m.booking === 'open' && !isOpen(m, c, t)" class="press shrink-0 rounded-xl bg-school px-3.5 py-2 text-sm font-bold text-school-text" data-test="choose-time" @click="open(m, c, t)">
                                Choose a time
                            </button>
                        </div>

                        <div v-if="t.booking" class="mt-1.5 flex flex-wrap items-center gap-x-4 gap-y-1 text-sm">
                            <span v-if="t.booking.topic" class="text-muted">About: {{ t.booking.topic }}</span>
                            <span v-if="!t.booking.mine" class="text-muted">Booked by {{ t.booking.by }}</span>
                            <template v-if="t.booking.mine && m.booking === 'open' && !isOpen(m, c, t)">
                                <button class="press font-bold text-school" @click="open(m, c, t, t.booking)">Change time</button>
                                <button class="press font-bold text-absent" @click="cancel(c, t)">Cancel</button>
                            </template>
                        </div>

                        <form v-if="isOpen(m, c, t)" class="mt-3 space-y-3" @submit.prevent="confirm(m, c, t)">
                            <ErrorNote :message="pickError" />
                            <fieldset>
                                <legend class="sr-only">Times with {{ t.name }}</legend>
                                <div class="grid grid-cols-4 gap-2 sm:grid-cols-6">
                                    <label v-for="s in times(m, t)" :key="s.t" :title="s.note"
                                        class="relative rounded-lg px-1 py-2 text-center text-sm tabular-nums ring-1 transition"
                                        :class="{
                                            'press cursor-pointer ring-line has-checked:bg-school has-checked:font-bold has-checked:text-school-text has-checked:ring-school has-focus-visible:ring-2 has-focus-visible:ring-school': s.state === 'free',
                                            'bg-present-soft font-bold text-present ring-present/40': s.state === 'own',
                                            'text-faint line-through ring-line/60': s.state === 'taken',
                                            'bg-late-soft text-late ring-late/30': s.state === 'busy',
                                        }">
                                        <input v-model="picker.time" type="radio" :name="`time-${t.id}`" :value="s.t" class="sr-only" :disabled="s.state !== 'free'" />
                                        {{ s.t }}
                                        <span v-if="s.state === 'busy'" class="block text-[10px] leading-tight">with another teacher</span>
                                        <span v-else-if="s.state === 'own'" class="block text-[10px] leading-tight">yours now</span>
                                    </label>
                                </div>
                                <p v-if="!t.free.length" class="mt-2 text-sm text-muted">{{ t.name }} has no free times left. Please contact the school.</p>
                            </fieldset>
                            <label v-if="!picker.bookingId" class="block">
                                <span class="text-sm font-bold">What would you like to talk about? <span class="font-normal text-muted">(optional)</span></span>
                                <input v-model="picker.topic" maxlength="200" placeholder="e.g. Reading at home" class="mt-1 w-full rounded-xl bg-paper px-3 py-2.5 ring-1 ring-line" />
                            </label>
                            <div class="flex justify-end gap-2">
                                <button type="button" class="press rounded-xl px-4 py-2.5 text-sm font-bold text-muted" @click="picker = null">Close</button>
                                <button type="submit" class="press rounded-xl bg-school px-4 py-2.5 text-sm font-bold text-school-text disabled:opacity-50" :disabled="!picker.time || saving" data-test="confirm-time">
                                    {{ saving ? 'Saving…' : picker.time ? (picker.bookingId ? `Move to ${picker.time}` : `Book ${picker.time}`) : 'Pick a time' }}
                                </button>
                            </div>
                        </form>
                    </li>
                </ul>
            </div>
        </article>
    </section>
</template>
