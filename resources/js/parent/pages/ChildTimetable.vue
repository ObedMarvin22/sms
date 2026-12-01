<script setup>
import { computed, onMounted, ref, watch } from 'vue';
import { api } from '../api.js';
import { session } from '../session.js';
import EmptyState from '../components/EmptyState.vue';
import ErrorState from '../components/ErrorState.vue';
import Icon from '../components/Icon.vue';

// A child's school week (Sprint 10): one day at a time on a phone, today first.
const props = defineProps({ id: { type: Number, required: true } });

const DAYS = { 1: 'Mon', 2: 'Tue', 3: 'Wed', 4: 'Thu', 5: 'Fri' };
const LONG = { 1: 'Monday', 2: 'Tuesday', 3: 'Wednesday', 4: 'Thursday', 5: 'Friday' };
const todayNumber = (() => {
    const d = new Date().getDay();
    return d >= 1 && d <= 5 ? d : null;
})();

const data = ref(undefined); // undefined: loading; null: not published
const message = ref('');
const error = ref(null);
const day = ref(todayNumber ?? 1);

async function load() {
    error.value = null;
    try {
        const response = await api(`children/${props.id}/timetable`);
        data.value = response.data;
        message.value = response.message ?? '';
    } catch (e) {
        error.value = e.status === 404 ? 'This child is not on your account.' : e.message;
    }
}

/** The chosen day's rows: lessons with their subjects, and the breaks between them. */
const rows = computed(() => (data.value?.rows ?? []).map((row) => ({
    ...row,
    lessons: row.kind === 'lesson' ? (row.days[day.value] ?? []) : [],
})));

const now = new Date();
const nowTime = `${String(now.getHours()).padStart(2, '0')}:${String(now.getMinutes()).padStart(2, '0')}`;
const isNow = (row) => day.value === todayNumber && row.starts_at <= nowTime && nowTime < row.ends_at;

onMounted(load);
watch(() => props.id, load);
watch(() => session.refreshes, load);
</script>

<template>
    <section class="mx-auto max-w-2xl">
        <RouterLink :to="{ name: 'child', params: { id } }" class="press inline-flex items-center gap-1 text-sm font-bold text-muted hover:text-ink">
            <Icon name="back" size="size-4" /> Back
        </RouterLink>
        <h1 class="mt-3 text-2xl font-bold tracking-tight">Timetable</h1>
        <p v-if="data" class="mt-1 text-muted">{{ data.class }}<template v-if="data.programme"> · {{ data.programme }}</template> · {{ data.term }}</p>

        <ErrorState v-if="error" class="mt-6" :message="error" @retry="load" />
        <div v-else-if="data === undefined" class="mt-6 space-y-2" aria-hidden="true"><div v-for="n in 5" :key="n" class="skeleton h-14 rounded-xl"></div></div>
        <EmptyState v-else-if="data === null" class="mt-6" icon="calendar" title="No timetable yet" :text="message" />

        <template v-else>
            <div class="mt-5 grid grid-cols-5 rounded-xl bg-line/60 p-1 text-sm font-bold" role="tablist" aria-label="Day">
                <button
                    v-for="(label, n) in DAYS"
                    :key="n"
                    role="tab"
                    :aria-selected="day === Number(n)"
                    class="press rounded-lg py-2.5 transition"
                    :class="day === Number(n) ? 'bg-surface text-ink shadow-[0_1px_2px_rgba(0,0,0,0.08)]' : 'text-muted'"
                    @click="day = Number(n)"
                >
                    {{ label }}<span v-if="Number(n) === todayNumber" class="ml-0.5 text-school">•</span>
                </button>
            </div>

            <h2 class="mt-5 mb-2 text-sm font-bold text-muted">{{ LONG[day] }}<template v-if="day === todayNumber"> · today</template></h2>
            <ol class="overflow-hidden rounded-2xl bg-surface ring-1 ring-line" data-test="timetable-day">
                <li
                    v-for="row in rows"
                    :key="`${row.label}-${row.starts_at}`"
                    class="flex gap-3 border-b border-line px-4 last:border-0"
                    :class="[row.kind === 'lesson' ? 'py-3' : 'bg-paper py-1.5 text-sm text-muted', isNow(row) ? 'bg-school/10' : '']"
                >
                    <span class="w-24 shrink-0 tabular-nums" :class="row.kind === 'lesson' ? 'text-sm text-muted' : 'text-xs'">{{ row.starts_at }}–{{ row.ends_at }}</span>
                    <span v-if="row.kind !== 'lesson'" class="text-xs">{{ row.label }}</span>
                    <span v-else-if="row.lessons.length === 0" class="text-faint">Free period</span>
                    <span v-else class="min-w-0 flex-1">
                        <span v-for="lesson in row.lessons" :key="lesson.subject" class="block">
                            <span class="font-bold">{{ lesson.subject }}</span>
                            <span class="block text-sm text-muted">{{ lesson.teacher ?? '' }}<template v-if="lesson.venue"> · {{ lesson.venue }}</template></span>
                        </span>
                    </span>
                    <span v-if="isNow(row)" class="shrink-0 self-center rounded-full bg-school px-2 py-0.5 text-xs font-bold text-school-text">Now</span>
                </li>
            </ol>
        </template>
    </section>
</template>
