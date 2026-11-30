<script setup>
import { onMounted, ref, watch } from 'vue';
import { api } from '../api.js';
import { session } from '../session.js';
import { longDate } from '../format.js';
import EmptyState from '../components/EmptyState.vue';
import ErrorNote from '../components/ErrorNote.vue';
import ErrorState from '../components/ErrorState.vue';
import Icon from '../components/Icon.vue';

// Permission slips: agree or decline for each child. A cost is added to the child's fees.
const slips = ref(null);
const error = ref(null);
const answerError = ref(null);
const busy = ref(null);

async function load() {
    error.value = null;
    try {
        slips.value = (await api('slips')).data;
    } catch (e) {
        error.value = e.message;
    }
}

async function answer(slip, child, agreed) {
    const question = agreed
        ? `Agree for ${child.name} to take part in "${slip.title}"?${slip.cost ? ` ${slip.cost} will be added to ${child.name}'s fees.` : ''}`
        : `Decline "${slip.title}" for ${child.name}?`;
    if (!window.confirm(question)) {
        return;
    }
    busy.value = `${slip.id}-${child.id}`;
    answerError.value = null;
    try {
        await api(`slips/${slip.id}/answer`, { method: 'POST', body: { student_id: child.id, agreed } });
        await load();
    } catch (e) {
        answerError.value = e.message;
    } finally {
        busy.value = null;
    }
}

onMounted(load);
watch(() => session.refreshes, load);
</script>

<template>
    <section class="mx-auto max-w-3xl">
        <RouterLink :to="{ name: 'news' }" class="press inline-flex items-center gap-1 text-sm font-bold text-muted hover:text-ink">
            <Icon name="back" size="size-4" /> News
        </RouterLink>
        <h1 class="mt-3 text-2xl font-bold tracking-tight">Permission slips</h1>
        <p class="mt-1 text-muted">Trips and activities the school needs your answer for.</p>

        <ErrorNote class="mt-4" :message="answerError" />
        <ErrorState v-if="error" class="mt-6" :message="error" @retry="load" />
        <div v-else-if="slips === null" class="mt-6 space-y-3" aria-hidden="true"><div v-for="n in 2" :key="n" class="skeleton h-28 rounded-2xl"></div></div>
        <EmptyState v-else-if="slips.length === 0" class="mt-6" icon="calendar" title="No permission slips" text="When the school asks for permission for a trip or activity, it appears here." />

        <ul v-else class="mt-6 space-y-3">
            <li v-for="slip in slips" :key="slip.id" class="rounded-2xl bg-surface p-4 ring-1 ring-line" data-test="slip">
                <p class="font-bold">{{ slip.title }}</p>
                <p class="mt-1 text-sm whitespace-pre-line">{{ slip.details }}</p>
                <p class="mt-2 text-xs text-muted">
                    Answer by {{ longDate(slip.answer_by) }}<template v-if="slip.cost"> · Cost {{ slip.cost }}, added to fees if you agree</template>
                </p>
                <div v-for="child in slip.children" :key="child.id" class="mt-3 flex flex-wrap items-center justify-between gap-2 rounded-xl bg-paper px-3 py-2">
                    <span class="font-bold">{{ child.name }}</span>
                    <span v-if="child.answer" class="rounded-full px-2.5 py-0.5 text-xs font-bold" :class="child.answer === 'agreed' ? 'bg-present-soft text-present' : 'bg-absent-soft text-absent'">{{ child.answer === 'agreed' ? 'You agreed' : 'You declined' }}</span>
                    <span v-else-if="!slip.open" class="text-sm text-muted">Closed</span>
                    <span v-else-if="!child.can_answer" class="text-sm text-muted">Waiting for the main parent</span>
                    <span v-else class="flex gap-2">
                        <button class="press rounded-lg bg-school px-3 py-1.5 text-sm font-bold text-school-text disabled:opacity-60" :disabled="busy !== null" data-test="agree" @click="answer(slip, child, true)">Agree</button>
                        <button class="press rounded-lg px-3 py-1.5 text-sm font-bold ring-1 ring-line disabled:opacity-60" :disabled="busy !== null" @click="answer(slip, child, false)">Decline</button>
                    </span>
                </div>
            </li>
        </ul>
    </section>
</template>
