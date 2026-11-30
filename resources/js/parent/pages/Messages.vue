<script setup>
import { onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { useRouter } from 'vue-router';
import { api } from '../api.js';
import { session } from '../session.js';
import { when } from '../format.js';
import EmptyState from '../components/EmptyState.vue';
import ErrorNote from '../components/ErrorNote.vue';
import ErrorState from '../components/ErrorState.vue';
import Icon from '../components/Icon.vue';
import PushToggle from '../components/PushToggle.vue';

const router = useRouter();
const threads = ref(null);
const expectation = ref('');
const error = ref(null);

// "New message": pick a child, then one of their teachers.
const picking = ref(false);
const children = ref(null);
const child = ref(null);
const teachers = ref(null);
const pickError = ref(null);
const opening = ref(null);

async function load() {
    error.value = null;
    try {
        const response = await api('messages');
        threads.value = response.data;
        expectation.value = response.response_expectation ?? '';
        session.chatUnread = response.unread ?? 0;
    } catch (e) {
        if (threads.value === null) {
            error.value = e.message;
        }
    }
}

async function startNew() {
    picking.value = true;
    pickError.value = null;
    child.value = null;
    teachers.value = null;
    try {
        children.value = children.value ?? (await api('children')).data;
        if (children.value.length === 1) {
            await chooseChild(children.value[0]);
        }
    } catch (e) {
        pickError.value = e.message;
    }
}

async function chooseChild(item) {
    child.value = item;
    teachers.value = null;
    pickError.value = null;
    try {
        teachers.value = (await api(`children/${item.id}/teachers`)).data;
    } catch (e) {
        pickError.value = e.message;
    }
}

async function chooseTeacher(teacher) {
    if (teacher.thread_id) {
        return router.push({ name: 'conversation', params: { id: teacher.thread_id } });
    }
    opening.value = teacher.id;
    pickError.value = null;
    try {
        const thread = (await api(`children/${child.value.id}/teachers/${teacher.id}/thread`, { method: 'POST' })).data;
        router.push({ name: 'conversation', params: { id: thread.id } });
    } catch (e) {
        pickError.value = e.message;
    } finally {
        opening.value = null;
    }
}

// The list refreshes every 30 s while it is on screen.
let timer = null;
function poll() {
    if (document.visibilityState === 'visible' && !picking.value) {
        load();
    }
}

onMounted(() => {
    load();
    timer = setInterval(poll, 30_000);
    document.addEventListener('visibilitychange', poll);
});
onBeforeUnmount(() => {
    clearInterval(timer);
    document.removeEventListener('visibilitychange', poll);
});
watch(() => session.refreshes, load);
</script>

<template>
    <section class="mx-auto max-w-3xl">
        <div class="flex items-start justify-between gap-4">
            <div>
                <h1 class="text-2xl font-bold tracking-tight">Messages</h1>
                <p class="mt-1 text-muted">Private conversations with your children's teachers.</p>
            </div>
            <button v-if="!picking" class="press inline-flex shrink-0 items-center gap-2 rounded-xl bg-school px-4 py-2.5 text-sm font-bold text-school-text" data-test="new-message" @click="startNew">
                <Icon name="compose" size="size-4.5" /> New message
            </button>
        </div>

        <p v-if="expectation" class="mt-4 flex items-center gap-2 rounded-xl bg-surface px-3.5 py-2.5 text-sm text-muted ring-1 ring-line">
            <Icon name="clock" size="size-4" class="shrink-0" /> {{ expectation }}
        </p>
        <PushToggle class="mt-3" />

        <!-- Choosing who to write to -->
        <div v-if="picking" class="mt-6 overflow-hidden rounded-2xl bg-surface ring-1 ring-line" data-test="picker">
            <div class="flex items-center justify-between border-b border-line px-4 py-3">
                <p class="font-bold">{{ child ? `Write to ${child.first_name}'s teacher` : 'Which child is it about?' }}</p>
                <button class="press text-sm font-bold text-muted" @click="picking = false">Cancel</button>
            </div>
            <ErrorNote class="m-4" :message="pickError" />

            <ul v-if="!child" class="divide-y divide-line">
                <li v-for="item in children ?? []" :key="item.id">
                    <button class="press flex w-full items-center gap-3 px-4 py-3.5 text-start hover:bg-paper/60" @click="chooseChild(item)">
                        <span class="grid size-10 place-items-center rounded-full bg-paper font-bold">{{ item.first_name[0] }}</span>
                        <span class="flex-1"><span class="block font-bold">{{ item.name }}</span><span class="text-sm text-muted">{{ item.class ?? '' }}</span></span>
                        <Icon name="chevron" size="size-4" class="text-faint" />
                    </button>
                </li>
                <li v-if="children === null" class="p-4"><div class="skeleton h-10 w-full"></div></li>
            </ul>

            <template v-else>
                <button v-if="(children ?? []).length > 1" class="press flex items-center gap-1 px-4 pt-3 text-sm font-bold text-muted" @click="child = null">
                    <Icon name="back" size="size-4" /> Another child
                </button>
                <ul class="divide-y divide-line">
                    <li v-if="teachers === null" class="p-4"><div class="skeleton h-10 w-full"></div></li>
                    <li v-else-if="teachers.length === 0" class="px-4 py-6 text-sm text-muted">
                        {{ child.first_name }} has no teachers set up for this year yet. Please contact the school office.
                    </li>
                    <li v-for="teacher in teachers ?? []" :key="teacher.id">
                        <button class="press flex w-full items-center gap-3 px-4 py-3.5 text-start hover:bg-paper/60 disabled:opacity-60" :disabled="opening !== null" data-test="teacher" @click="chooseTeacher(teacher)">
                            <span class="grid size-10 place-items-center rounded-full bg-school/15 font-bold">{{ teacher.name[0] }}</span>
                            <span class="min-w-0 flex-1"><span class="block font-bold">{{ teacher.name }}</span><span class="block truncate text-sm text-muted">{{ teacher.role }}</span></span>
                            <span v-if="opening === teacher.id" class="text-sm text-muted">Opening…</span>
                            <Icon v-else name="chevron" size="size-4" class="text-faint" />
                        </button>
                    </li>
                </ul>
            </template>
        </div>

        <ErrorState v-else-if="error" class="mt-6" :message="error" @retry="load" />

        <div v-else-if="threads === null" class="mt-6 divide-y divide-line overflow-hidden rounded-2xl bg-surface ring-1 ring-line" aria-hidden="true">
            <div v-for="n in 3" :key="n" class="flex gap-3 p-4"><div class="skeleton size-11 rounded-full"></div><div class="flex-1 space-y-2"><div class="skeleton h-4 w-2/5"></div><div class="skeleton h-3 w-4/5"></div></div></div>
        </div>

        <EmptyState v-else-if="threads.length === 0" class="mt-6" icon="chat" title="No messages yet" text="Write to your child's class teacher or subject teachers. Only you and the teacher see the conversation." />

        <ul v-else class="mt-6 divide-y divide-line overflow-hidden rounded-2xl bg-surface ring-1 ring-line">
            <li v-for="thread in threads" :key="thread.id">
                <RouterLink :to="{ name: 'conversation', params: { id: thread.id } }" class="press flex gap-3 p-4 hover:bg-paper/60" data-test="thread">
                    <span class="grid size-11 shrink-0 place-items-center rounded-full bg-school/15 font-bold">{{ thread.teacher.name[0] }}</span>
                    <span class="min-w-0 flex-1">
                        <span class="flex items-baseline justify-between gap-2">
                            <span class="truncate" :class="thread.unread ? 'font-bold' : 'font-semibold'">{{ thread.teacher.name }}</span>
                            <span class="shrink-0 text-xs text-muted">{{ when(thread.last_message_at) }}</span>
                        </span>
                        <span class="block text-xs text-muted">About {{ thread.child.name }}</span>
                        <span class="mt-0.5 flex items-center gap-2">
                            <span class="line-clamp-1 flex-1 text-sm" :class="thread.unread ? 'text-ink' : 'text-muted'">
                                <template v-if="thread.last_message?.from_me">You: </template>{{ thread.last_message?.body || 'Sent an attachment' }}
                            </span>
                            <span v-if="thread.unread" class="min-w-5 rounded-full bg-absent px-1.5 text-center text-[11px] leading-5 font-bold text-white">{{ thread.unread }}<span class="sr-only"> unread</span></span>
                        </span>
                    </span>
                </RouterLink>
            </li>
        </ul>
    </section>
</template>
