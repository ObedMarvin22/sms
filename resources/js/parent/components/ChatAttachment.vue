<script setup>
import { onBeforeUnmount, onMounted, ref } from 'vue';
import { download, fetchBlob } from '../api.js';
import Icon from './Icon.vue';

// A chat photo or PDF. Files need the parent's token, so a photo is fetched and shown from
// memory, and a PDF downloads on tap.
const props = defineProps({
    threadId: { type: Number, required: true },
    message: { type: Object, required: true },
});

const path = () => `messages/${props.threadId}/attachments/${props.message.id}`;
const src = ref(null);
const failed = ref(false);
const busy = ref(false);

function size(bytes) {
    return bytes >= 1_048_576 ? `${(bytes / 1_048_576).toFixed(1)} MB` : `${Math.max(1, Math.round(bytes / 1024))} KB`;
}

async function openPdf() {
    busy.value = true;
    try {
        await download(path(), props.message.attachment.name);
    } catch {
        failed.value = true;
    } finally {
        busy.value = false;
    }
}

function openPhoto() {
    if (src.value) {
        window.open(src.value, '_blank', 'noopener');
    }
}

onMounted(async () => {
    if (props.message.attachment.kind !== 'image') {
        return;
    }
    try {
        src.value = URL.createObjectURL(await fetchBlob(path()));
    } catch {
        failed.value = true;
    }
});
onBeforeUnmount(() => src.value && URL.revokeObjectURL(src.value));
</script>

<template>
    <button v-if="message.attachment.kind === 'image'" type="button" class="press mb-1 block overflow-hidden rounded-2xl bg-surface ring-1 ring-line" :aria-label="`Open photo ${message.attachment.name}`" @click="openPhoto">
        <img v-if="src" :src="src" alt="" class="max-h-64 max-w-[16rem] object-cover" />
        <span v-else-if="failed" class="flex items-center gap-2 px-4 py-3 text-sm text-muted"><Icon name="alert" size="size-4" /> The photo could not load.</span>
        <span v-else class="skeleton block h-40 w-56"></span>
    </button>
    <button v-else type="button" class="press mb-1 flex max-w-[18rem] items-center gap-3 rounded-2xl bg-surface px-3 py-2.5 text-start text-ink ring-1 ring-line disabled:opacity-60" :disabled="busy" @click="openPdf">
        <span class="grid size-9 shrink-0 place-items-center rounded-lg bg-absent-soft text-[11px] font-bold text-absent">PDF</span>
        <span class="min-w-0">
            <span class="block truncate text-sm font-bold">{{ message.attachment.name }}</span>
            <span class="text-xs text-muted">{{ failed ? 'Could not download. Tap to try again.' : busy ? 'Downloading…' : size(message.attachment.size) }}</span>
        </span>
        <Icon name="download" size="size-4" class="shrink-0 text-muted" />
    </button>
</template>
