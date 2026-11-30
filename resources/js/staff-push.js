/**
 * Messages → "Get a notification for new messages": web push for this browser (Sprint 7).
 * Used as x-data="staffPush(publicKey, csrfToken, subscriptionsUrl)". The service worker is
 * public/staff-sw.js; the subscription is stored on the teacher (StaffPushSubscriptionController).
 */
export function staffPush(key, csrf, url) {
    return {
        state: 'unsupported',
        busy: false,
        sub: null,

        async init() {
            if (!key || !('serviceWorker' in navigator) || !('PushManager' in window) || !('Notification' in window)) {
                return;
            }
            const registration = await navigator.serviceWorker.register('/staff-sw.js');
            this.sub = await registration.pushManager.getSubscription();
            this.state = this.sub ? 'on' : Notification.permission === 'denied' ? 'blocked' : 'off';
        },

        bytes(base64) {
            const padded = (base64 + '='.repeat((4 - (base64.length % 4)) % 4)).replace(/-/g, '+').replace(/_/g, '/');

            return Uint8Array.from(atob(padded), (c) => c.charCodeAt(0));
        },

        async send(method, body) {
            const response = await fetch(url, {
                method,
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
                body: JSON.stringify(body),
            });
            if (!response.ok) {
                throw new Error('Notifications could not be saved.');
            }
        },

        async turnOn() {
            this.busy = true;
            try {
                if ((await Notification.requestPermission()) !== 'granted') {
                    this.state = Notification.permission === 'denied' ? 'blocked' : 'off';
                    return;
                }
                const registration = await navigator.serviceWorker.ready;
                this.sub = await registration.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: this.bytes(key) });
                const json = this.sub.toJSON();
                await this.send('POST', { endpoint: json.endpoint, keys: json.keys });
                this.state = 'on';
            } finally {
                this.busy = false;
            }
        },

        async turnOff() {
            this.busy = true;
            try {
                const endpoint = this.sub.endpoint;
                await this.sub.unsubscribe();
                await this.send('DELETE', { endpoint });
                this.sub = null;
                this.state = 'off';
            } finally {
                this.busy = false;
            }
        },
    };
}
