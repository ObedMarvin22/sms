<script setup>
import { onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { api, download, fetchBlob } from '../api.js';
import { session } from '../session.js';
import { longDate, shortDate } from '../format.js';
import EmptyState from './EmptyState.vue';
import ErrorNote from './ErrorNote.vue';
import ErrorState from './ErrorState.vue';
import Icon from './Icon.vue';

// The child's homework this term, newest first. Opening it marks the new ones seen.
const props = defineProps({ childId: { type: Number, required: true } });
const emit = defineEmits(['seen']);

const items = ref(null);
const term = ref(null);
const error = ref(null);
const fileError = ref(null);
const photos = ref({});

async function load() {
    error.value = null;
    try {
        const response = await api(`children/${props.childId}/homework`);
        items.value = response.data;
        term.value = response.term;
        emit('seen');
        for (const item of items.value.filter((h) => h.attachment?.kind === 'image')) {
            fetchBlob(`children/${props.childId}/homework/${item.id}/file`)
                .then((blob) => (photos.value = { ...photos.value, [item.id]: URL.createObjectURL(blob) }))
                .catch(() => {});
        }
    } catch (e) {
        error.value = e.message;
    }
}

async function openPdf(item) {
    fileError.value = null;
    try {
        await download(`children/${props.childId}/homework/${item.id}/file`, item.attachment.name);
    } catch (e) {
        fileError.value = e.message;
    }
}

// Today in the phone's own time zone, as YYYY-MM-DD.
function todayIso() {
    const now = new Date();

    return `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}-${String(now.getDate()).padStart(2, '0')}`;
}

function openPhoto(id) {
    if (photos.value[id]) {
        window.open(photos.value[id], '_blank', 'noopener');
    }
}

function dueLabel(iso) {
    const today = todayIso();
    if (iso < today) return `Was due ${shortDate(iso)}`;
    if (iso === today) return 'Due today';
    return `Due ${longDate(iso)}`;
}

onMounted(load);
onBeforeUnmount(() => Object.values(photos.value).forEach((url) => URL.revokeObjectURL(url)));
watch(() => session.refreshes, load);
</script>

<template>
    <ErrorState v-if="error" :message="error" @retry="load" />

    <div v-else-if="items === null" class="space-y-3" aria-hidden="true">
        <div v-for="n in 2" :key="n" class="space-y-2 rounded-2xl bg-surface p-4 ring-1 ring-line"><div class="skeleton h-4 w-1/3"></div><div class="skeleton h-3 w-4/5"></div></div>
    </div>

    <EmptyState v-else-if="items.length === 0" icon="book" title="No homework yet" :text="term ? `Homework the teachers set this ${term.toLowerCase().includes('semester') ? 'semester' : 'term'} appears here.` : 'Homework appears here when teachers set it.'" />

    <div v-else class="space-y-3">
        <ErrorNote :message="fileError" />
        <article v-for="item in items" :key="item.id" class="rounded-2xl bg-surface p-4 ring-1 ring-line" data-test="homework">
            <div class="flex items-start justify-between gap-3">
                <div class="min-w-0">
                    <p class="text-xs font-bold tracking-wide text-muted">{{ item.subject }}</p>
                    <h3 class="font-bold">{{ item.title }}</h3>
                </div>
                <span v-if="item.new" class="shrink-0 rounded-full bg-school px-2 py-0.5 text-[11px] font-bold text-school-text">New</span>
            </div>
            <p v-if="item.details" class="mt-2 text-sm leading-relaxed whitespace-pre-line">{{ item.details }}</p>

            <button v-if="item.attachment?.kind === 'image'" type="button" class="press mt-3 block overflow-hidden rounded-xl ring-1 ring-line" :aria-label="`Open photo ${item.attachment.name}`" @click="openPhoto(item.id)">
                <img v-if="photos[item.id]" :src="photos[item.id]" alt="" class="max-h-56 object-cover" />
                <span v-else class="skeleton block h-32 w-48"></span>
            </button>
            <button v-else-if="item.attachment" type="button" class="press mt-3 inline-flex items-center gap-2 rounded-xl bg-paper px-3 py-2 text-sm font-bold ring-1 ring-line" @click="openPdf(item)">
                <Icon name="download" size="size-4" /> {{ item.attachment.name }}
            </button>

            <p class="mt-3 flex flex-wrap gap-x-3 gap-y-1 text-xs text-muted">
                <span v-if="item.due_on" class="font-bold" :class="item.due_on < todayIso() ? '' : 'text-ink'">{{ dueLabel(item.due_on) }}</span>
                <span>Set {{ shortDate(item.set_on) }} by {{ item.teacher }}</span>
            </p>
        </article>
    </div>
</template>
