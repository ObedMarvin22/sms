<script setup>
import { onMounted, ref, watch } from 'vue';
import { api, download } from '../api.js';
import { session } from '../session.js';
import { shortDate } from '../format.js';
import EmptyState from '../components/EmptyState.vue';
import ErrorNote from '../components/ErrorNote.vue';
import ErrorState from '../components/ErrorState.vue';
import Icon from '../components/Icon.vue';

// Booklists, rules and uniform lists from the school, for the family's children's classes.
const documents = ref(null);
const error = ref(null);
const fileError = ref(null);
const busy = ref(null);

async function load() {
    error.value = null;
    try {
        documents.value = (await api('documents')).data;
    } catch (e) {
        error.value = e.message;
    }
}

async function open(doc) {
    busy.value = doc.id;
    fileError.value = null;
    try {
        await download(`documents/${doc.id}/file`, doc.file_name);
    } catch (e) {
        fileError.value = e.message;
    } finally {
        busy.value = null;
    }
}

const size = (bytes) => (bytes >= 1_048_576 ? `${(bytes / 1_048_576).toFixed(1)} MB` : `${Math.max(1, Math.round(bytes / 1024))} KB`);

onMounted(load);
watch(() => session.refreshes, load);
</script>

<template>
    <section class="mx-auto max-w-3xl">
        <RouterLink :to="{ name: 'news' }" class="press inline-flex items-center gap-1 text-sm font-bold text-muted hover:text-ink">
            <Icon name="back" size="size-4" /> News
        </RouterLink>
        <h1 class="mt-3 text-2xl font-bold tracking-tight">School documents</h1>
        <p class="mt-1 text-muted">Booklists, rules and other documents for your children's classes.</p>

        <ErrorNote class="mt-4" :message="fileError" />
        <ErrorState v-if="error" class="mt-6" :message="error" @retry="load" />
        <div v-else-if="documents === null" class="mt-6 space-y-3" aria-hidden="true"><div v-for="n in 3" :key="n" class="skeleton h-16 rounded-2xl"></div></div>
        <EmptyState v-else-if="documents.length === 0" class="mt-6" icon="news" title="No documents yet" text="When the school shares a booklist or the rules, they appear here." />

        <ul v-else class="mt-6 divide-y divide-line overflow-hidden rounded-2xl bg-surface ring-1 ring-line">
            <li v-for="doc in documents" :key="doc.id">
                <button class="press flex w-full items-center gap-3 p-4 text-start hover:bg-paper/60 disabled:opacity-60" :disabled="busy === doc.id" data-test="document" @click="open(doc)">
                    <span class="grid size-11 shrink-0 place-items-center rounded-xl text-[11px] font-bold" :class="doc.kind === 'pdf' ? 'bg-absent-soft text-absent' : 'bg-excused-soft text-excused'">{{ doc.kind === 'pdf' ? 'PDF' : 'IMG' }}</span>
                    <span class="min-w-0 flex-1">
                        <span class="block font-bold">{{ doc.title }}</span>
                        <span v-if="doc.description" class="block text-sm text-muted">{{ doc.description }}</span>
                        <span class="block text-xs text-muted">{{ doc.for }} · {{ shortDate(doc.published_at) }} · {{ size(doc.size) }}</span>
                    </span>
                    <span v-if="busy === doc.id" class="text-sm text-muted">Opening…</span>
                    <Icon v-else name="download" size="size-5" class="shrink-0 text-muted" />
                </button>
            </li>
        </ul>
    </section>
</template>
