<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref } from 'vue';
import { useRoute } from 'vue-router';
import { api } from '../api.js';
import { session } from '../session.js';
import ChatAttachment from '../components/ChatAttachment.vue';
import ErrorNote from '../components/ErrorNote.vue';
import ErrorState from '../components/ErrorState.vue';
import Icon from '../components/Icon.vue';

const props = defineProps({ id: { type: Number, required: true } });

const thread = ref(null);
const messages = ref([]);
const seenUpTo = ref(0);
const expectation = ref('');
const error = ref(null);
// A reply to a class notice arrives with a starting line (?draft=).
const body = ref(typeof useRoute().query.draft === 'string' ? useRoute().query.draft : '');
const file = ref(null);
const picker = ref(null);
const MAX_BYTES = 5 * 1024 * 1024;
const sending = ref(false);
const sendError = ref(null);


// Report the conversation to the school (safeguarding): a reason, then sent.
const reporting = ref(false);
const reportReason = ref('');
const reportError = ref(null);
const reported = ref(false);

async function sendReport() {
    reportError.value = null;
    try {
        await api(`messages/${props.id}/report`, { method: 'POST', body: { reason: reportReason.value } });
        reported.value = true;
        reporting.value = false;
        reportReason.value = '';
    } catch (e) {
        reportError.value = e.field('reason') ?? e.message;
    }
}

const lastId = computed(() => messages.value.at(-1)?.id ?? 0);
const lastMine = computed(() => [...messages.value].reverse().find((m) => m.from_me)?.id ?? null);

function scrollDown() {
    nextTick(() => window.scrollTo({ top: document.body.scrollHeight }));
}

function nearBottom() {
    return window.innerHeight + window.scrollY >= document.body.scrollHeight - 120;
}

async function load() {
    error.value = null;
    try {
        const response = await api(`messages/${props.id}`);
        thread.value = response.thread;
        messages.value = response.data;
        seenUpTo.value = response.seen_up_to ?? 0;
        expectation.value = response.response_expectation ?? '';
        session.chatUnread = response.unread ?? session.chatUnread;
        scrollDown();
    } catch (e) {
        error.value = e.message;
    }
}

// While on screen, new messages and "Seen" arrive every 12 s.
async function poll() {
    if (document.visibilityState !== 'visible' || thread.value === null) {
        return;
    }
    try {
        const stick = nearBottom();
        const response = await api(`messages/${props.id}?after=${lastId.value}`);
        const known = new Set(messages.value.map((m) => m.id));
        const fresh = response.data.filter((m) => !known.has(m.id));
        messages.value = [...messages.value, ...fresh];
        seenUpTo.value = response.seen_up_to ?? seenUpTo.value;
        session.chatUnread = response.unread ?? session.chatUnread;
        thread.value = response.thread;
        if (fresh.length && stick) {
            scrollDown();
        }
    } catch {
        // offline: try again on the next tick
    }
}

function choose(event) {
    const chosen = event.target.files?.[0] ?? null;
    event.target.value = '';
    sendError.value = null;
    if (!chosen) {
        return;
    }
    if (!['image/jpeg', 'image/png', 'image/webp', 'application/pdf'].includes(chosen.type)) {
        sendError.value = 'Send a photo (JPEG, PNG or WebP) or a PDF. Videos and other files cannot be sent.';
        return;
    }
    if (chosen.size > MAX_BYTES) {
        sendError.value = 'The file is larger than 5 MB. Send a smaller photo or PDF.';
        return;
    }
    file.value = chosen;
}

const canSend = computed(() => !sending.value && (body.value.trim() !== '' || file.value !== null));

async function send() {
    if (!canSend.value) {
        return;
    }
    sending.value = true;
    sendError.value = null;
    try {
        let payload = { body: body.value };
        if (file.value) {
            payload = new FormData();
            payload.append('body', body.value);
            payload.append('file', file.value);
        }
        const message = (await api(`messages/${props.id}`, { method: 'POST', body: payload })).data;
        messages.value = [...messages.value.filter((m) => m.id !== message.id), message];
        body.value = '';
        file.value = null;
        scrollDown();
    } catch (e) {
        sendError.value = e.field('file') ?? e.field('body') ?? e.message;
    } finally {
        sending.value = false;
    }
}

function onKey(event) {
    // On a computer, Enter sends and Shift + Enter starts a new line; on a phone, the button sends.
    if (event.key === 'Enter' && !event.shiftKey && window.matchMedia('(pointer: fine)').matches) {
        event.preventDefault();
        send();
    }
}

const dayOf = (iso) => new Date(iso).toDateString();
function dayLabel(iso) {
    const at = new Date(iso);
    const days = Math.round((new Date().setHours(0, 0, 0, 0) - new Date(iso).setHours(0, 0, 0, 0)) / 86_400_000);
    if (days === 0) return 'Today';
    if (days === 1) return 'Yesterday';
    return at.toLocaleDateString('en-GB', { weekday: 'long', day: 'numeric', month: 'long' });
}
const time = (iso) => new Date(iso).toLocaleTimeString('en-GB', { hour: '2-digit', minute: '2-digit' });

let timer = null;
onMounted(() => {
    load();
    timer = setInterval(poll, 12_000);
    document.addEventListener('visibilitychange', poll);
});
onBeforeUnmount(() => {
    clearInterval(timer);
    document.removeEventListener('visibilitychange', poll);
});
</script>

<template>
    <section class="mx-auto flex max-w-3xl flex-col">
        <RouterLink :to="{ name: 'messages' }" class="press inline-flex items-center gap-1 self-start text-sm font-bold text-muted">
            <Icon name="back" size="size-4" /> Messages
        </RouterLink>

        <ErrorState v-if="error" class="mt-6" :message="error" @retry="load" />

        <template v-else-if="thread">
            <header class="mt-3 flex items-center gap-3">
                <span class="grid size-11 shrink-0 place-items-center rounded-full bg-school/15 text-lg font-bold">{{ thread.teacher.name[0] }}</span>
                <div class="min-w-0">
                    <h1 class="truncate text-xl font-bold tracking-tight" data-test="teacher-name">{{ thread.teacher.name }}</h1>
                    <p class="text-sm text-muted">About {{ thread.child.name }}</p>
                </div>
            </header>
            <div class="mt-3 flex flex-wrap items-center justify-between gap-2 text-sm text-muted">
                <p v-if="expectation" class="flex items-center gap-2"><Icon name="clock" size="size-4" class="shrink-0" /> {{ expectation }}</p>
                <button v-if="!reporting && !reported" type="button" class="press inline-flex items-center gap-1 font-bold" data-test="report" @click="reporting = true">
                    <Icon name="flag" size="size-4" /> Report
                </button>
            </div>
            <p v-if="reported" class="mt-3 rounded-xl bg-surface p-3 text-sm ring-1 ring-line" role="status">Thank you. The head or an administrator will look into it. The teacher is not told that you reported it.</p>
            <form v-if="reporting" class="mt-3 rounded-2xl bg-surface p-4 ring-1 ring-line" @submit.prevent="sendReport">
                <label for="report-reason" class="font-bold">What is wrong?</label>
                <p class="text-sm text-muted">The head or an administrator will read the conversation and decide what to do.</p>
                <textarea id="report-reason" v-model="reportReason" rows="3" maxlength="1000" class="mt-2 w-full rounded-xl bg-paper px-3 py-2 ring-1 ring-line outline-none focus:ring-2 focus:ring-school"></textarea>
                <p v-if="reportError" class="mt-1 text-sm text-absent" role="alert">{{ reportError }}</p>
                <div class="mt-2 flex justify-end gap-2">
                    <button type="button" class="press rounded-lg px-3 py-2 text-sm font-bold text-muted" @click="reporting = false">Cancel</button>
                    <button type="submit" class="press rounded-lg bg-absent px-3 py-2 text-sm font-bold text-white">Send report</button>
                </div>
            </form>

            <ol class="mt-5 flex flex-col pb-4" aria-live="polite" data-test="messages">
                <li v-if="messages.length === 0" class="rounded-2xl bg-surface p-5 text-center text-sm text-muted ring-1 ring-line">
                    Say hello and ask your question. Only you and {{ thread.teacher.name }} see this conversation, and the school keeps it.
                </li>
                <template v-for="(message, i) in messages" :key="message.id">
                    <li v-if="i === 0 || dayOf(messages[i - 1].sent_at) !== dayOf(message.sent_at)" class="my-3 flex items-center gap-3 text-xs text-muted">
                        <span class="h-px flex-1 bg-line"></span>{{ dayLabel(message.sent_at) }}<span class="h-px flex-1 bg-line"></span>
                    </li>
                    <li class="mb-2 flex flex-col" :class="message.from_me ? 'items-end' : 'items-start'">
                        <ChatAttachment v-if="message.attachment" :thread-id="thread.id" :message="message" />
                        <p
                            v-if="message.body"
                            class="max-w-[85%] rounded-2xl px-3.5 py-2 break-words whitespace-pre-line sm:max-w-[70%]"
                            :class="message.from_me ? 'rounded-br-md bg-school text-school-text' : 'rounded-bl-md bg-surface ring-1 ring-line'"
                        >{{ message.body }}</p>
                        <span class="mt-0.5 px-1 text-[11px] text-muted">
                            {{ time(message.sent_at) }}
                            <template v-if="message.id === lastMine && seenUpTo >= message.id"> · <span data-test="seen">Seen</span></template>
                        </span>
                    </li>
                </template>
            </ol>

            <form
                v-if="thread.open !== false"
                class="sticky bottom-[calc(4.5rem+env(safe-area-inset-bottom))] -mx-4 border-t border-line bg-paper/95 px-4 pt-3 pb-3 backdrop-blur-md md:bottom-0"
                @submit.prevent="send"
            >
                <ErrorNote class="mb-2" :message="sendError" />
                <p v-if="file" class="mb-2 flex items-center gap-2 rounded-xl bg-surface px-3 py-2 text-sm ring-1 ring-line" data-test="chosen-file">
                    <Icon name="clip" size="size-4" class="shrink-0 text-muted" />
                    <span class="min-w-0 flex-1 truncate">{{ file.name }}</span>
                    <button type="button" class="press text-sm font-bold text-muted" @click="file = null">Remove</button>
                </p>
                <div class="flex items-end gap-2">
                    <input ref="picker" type="file" accept="image/jpeg,image/png,image/webp,application/pdf" class="sr-only" tabindex="-1" @change="choose" />
                    <button type="button" class="press grid size-11 shrink-0 place-items-center rounded-full text-muted ring-1 ring-line hover:text-ink" aria-label="Attach a photo or PDF" @click="picker.click()">
                        <Icon name="clip" size="size-5" />
                    </button>
                    <label class="sr-only" for="chat-body">Message</label>
                    <textarea
                        id="chat-body"
                        v-model="body"
                        rows="1"
                        maxlength="2000"
                        placeholder="Write a message"
                        class="field-sizing-content max-h-40 min-h-11 flex-1 resize-none rounded-2xl bg-surface px-4 py-2.5 ring-1 ring-line outline-none focus:ring-2 focus:ring-school"
                        @keydown="onKey"
                    ></textarea>
                    <button type="submit" class="press grid size-11 shrink-0 place-items-center rounded-full bg-school text-school-text disabled:opacity-50" :disabled="!canSend" aria-label="Send" data-test="send">
                        <Icon name="send" size="size-5" />
                    </button>
                </div>
            </form>
            <p v-else class="flex items-start gap-2 rounded-xl bg-surface p-4 text-sm text-muted ring-1 ring-line" data-test="closed">
                <Icon name="lock" size="size-4" class="mt-0.5 shrink-0" />
                This conversation is closed: {{ thread.teacher.name }} no longer teaches {{ thread.child.name }} this year. You can still read it.
            </p>
        </template>

        <div v-else class="mt-6 space-y-3" aria-hidden="true">
            <div class="skeleton h-11 w-1/2"></div>
            <div class="skeleton h-14 w-3/5"></div>
            <div class="ml-auto skeleton h-10 w-2/5"></div>
        </div>
    </section>
</template>
