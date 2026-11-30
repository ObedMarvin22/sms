<script setup>
import { onMounted, ref, watch } from 'vue';
import { useRouter } from 'vue-router';
import { api } from '../api.js';
import { session } from '../session.js';
import { longDate } from '../format.js';
import EmptyState from '../components/EmptyState.vue';
import ErrorState from '../components/ErrorState.vue';
import Icon from '../components/Icon.vue';

const props = defineProps({ id: { type: Number, required: true } });

const item = ref(null);
const error = ref(null);
const gone = ref(false);
const router = useRouter();
const opening = ref(null);
const replyError = ref(null);

// A class teacher's notice is one-way: replies go to a private conversation with them.
async function reply(option) {
    replyError.value = null;
    const draft = { draft: `About "${item.value.title}": ` };
    if (option.thread_id) {
        return router.push({ name: 'conversation', params: { id: option.thread_id }, query: draft });
    }
    opening.value = option.child_id;
    try {
        const thread = (await api(`children/${option.child_id}/teachers/${option.teacher_id}/thread`, { method: 'POST' })).data;
        router.push({ name: 'conversation', params: { id: thread.id }, query: draft });
    } catch (e) {
        replyError.value = e.message;
    } finally {
        opening.value = null;
    }
}

async function load() {
    item.value = null;
    error.value = null;
    gone.value = false;
    try {
        item.value = (await api(`announcements/${props.id}`)).data;
        // Opening it marked its notice read on the server; refresh the badge.
        session.unread = (await api('notifications?per_page=1')).unread ?? session.unread;
    } catch (e) {
        e.status === 404 ? (gone.value = true) : (error.value = e.message);
    }
}

onMounted(load);
watch(() => props.id, load);
</script>

<template>
    <section class="mx-auto max-w-3xl space-y-5">
        <RouterLink :to="{ name: 'news' }" class="press inline-flex items-center gap-1 text-sm font-bold text-muted hover:text-ink">
            <Icon name="back" size="size-4" /> All news
        </RouterLink>

        <EmptyState v-if="gone" icon="megaphone" title="This announcement is no longer available" text="The school may have withdrawn it." />
        <ErrorState v-else-if="error" :message="error" @retry="load" />

        <div v-else-if="!item" class="space-y-3 rounded-2xl bg-surface p-5 ring-1 ring-line" aria-hidden="true">
            <div class="skeleton h-6 w-3/4"></div><div class="skeleton h-3.5 w-1/3"></div><div class="skeleton h-3.5 w-full"></div><div class="skeleton h-3.5 w-5/6"></div>
        </div>

        <article v-else class="rounded-2xl bg-surface p-5 ring-1 ring-line">
            <h1 class="text-xl leading-snug font-bold tracking-tight">{{ item.title }}</h1>
            <p class="mt-1.5 text-sm text-muted">
                {{ longDate(item.sent_at) }}, {{ item.whole_school ? 'to the whole school' : `for ${item.concerns.join(' and ')}` }}
            </p>
            <!-- Plain text with line breaks kept; never rendered as HTML. -->
            <p class="mt-4 max-w-prose leading-relaxed whitespace-pre-line">{{ item.body }}</p>

            <div v-if="item.reply_to?.length" class="mt-5 border-t border-line pt-4" data-test="reply-privately">
                <p class="text-sm text-muted">Questions about this? Only you and the teacher see your reply.</p>
                <div class="mt-3 flex flex-wrap gap-2">
                    <button
                        v-for="option in item.reply_to"
                        :key="option.child_id"
                        class="press inline-flex items-center gap-2 rounded-xl bg-school px-4 py-2.5 text-sm font-bold text-school-text disabled:opacity-60"
                        :disabled="opening !== null"
                        @click="reply(option)"
                    >
                        <Icon name="chat" size="size-4.5" />
                        {{ opening === option.child_id ? 'Opening…' : `Reply privately to ${option.teacher_name}` }}<template v-if="item.reply_to.length > 1"> about {{ option.child_name }}</template>
                    </button>
                </div>
                <p v-if="replyError" class="mt-2 text-sm text-absent" role="alert">{{ replyError }}</p>
            </div>
        </article>
    </section>
</template>
