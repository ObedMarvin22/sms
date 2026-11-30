<script setup>
import { computed, onMounted, ref } from 'vue';
import { api } from '../api.js';
import { session } from '../session.js';
import Icon from './Icon.vue';

// "Get a notice when a teacher replies": web push for this phone. Browsers ask the parent
// first; nothing is turned on without that. Hidden where push cannot work.
const supported = 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window && Boolean(session.pushKey);
const subscription = ref(null);
const permission = ref(supported ? Notification.permission : 'denied');
const busy = ref(false);
const error = ref(null);

const state = computed(() => {
    if (!supported) return 'unsupported';
    if (subscription.value) return 'on';
    return permission.value === 'denied' ? 'blocked' : 'off';
});

function keyBytes(base64) {
    const padded = (base64 + '='.repeat((4 - (base64.length % 4)) % 4)).replace(/-/g, '+').replace(/_/g, '/');
    return Uint8Array.from(atob(padded), (c) => c.charCodeAt(0));
}

async function turnOn() {
    busy.value = true;
    error.value = null;
    try {
        permission.value = await Notification.requestPermission();
        if (permission.value !== 'granted') {
            return;
        }
        const registration = await navigator.serviceWorker.ready;
        const sub = await registration.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: keyBytes(session.pushKey) });
        const json = sub.toJSON();
        await api('push-subscriptions', { method: 'POST', body: { endpoint: json.endpoint, keys: json.keys } });
        subscription.value = sub;
    } catch (e) {
        error.value = e.message ?? 'Notices could not be turned on on this phone.';
    } finally {
        busy.value = false;
    }
}

async function turnOff() {
    busy.value = true;
    error.value = null;
    try {
        const endpoint = subscription.value.endpoint;
        await subscription.value.unsubscribe();
        await api('push-subscriptions', { method: 'DELETE', body: { endpoint } });
        subscription.value = null;
    } catch (e) {
        error.value = e.message;
    } finally {
        busy.value = false;
    }
}

onMounted(async () => {
    if (supported) {
        const registration = await navigator.serviceWorker.getRegistration('/parent');
        subscription.value = (await registration?.pushManager.getSubscription()) ?? null;
    }
});
</script>

<template>
    <div v-if="state !== 'unsupported'" class="flex items-start gap-3 rounded-xl bg-surface px-3.5 py-3 text-sm ring-1 ring-line" data-test="push-toggle">
        <Icon name="bell" size="size-5" class="mt-0.5 shrink-0 text-muted" />
        <div class="min-w-0 flex-1">
            <p v-if="state === 'on'" class="font-bold">Notices are on for this phone</p>
            <p v-else-if="state === 'blocked'" class="font-bold">Notices are blocked for this app</p>
            <p v-else class="font-bold">Get a notice when a teacher replies</p>
            <p class="text-muted">
                <template v-if="state === 'blocked'">Allow notifications for this site in your phone's browser settings to get them.</template>
                <template v-else-if="state === 'on'">The notice says who wrote, not what they wrote.</template>
                <template v-else>Even when the app is closed. On an iPhone, add the app to your Home Screen first.</template>
            </p>
            <p v-if="error" class="mt-1 text-absent" role="alert">{{ error }}</p>
        </div>
        <button v-if="state === 'off'" class="press shrink-0 rounded-lg bg-school px-3 py-1.5 font-bold text-school-text disabled:opacity-60" :disabled="busy" @click="turnOn">
            {{ busy ? 'Turning on…' : 'Turn on' }}
        </button>
        <button v-else-if="state === 'on'" class="press shrink-0 rounded-lg px-3 py-1.5 font-bold text-muted ring-1 ring-line disabled:opacity-60" :disabled="busy" @click="turnOff">
            Turn off
        </button>
    </div>
</template>
