import { createRouter, createWebHashHistory } from 'vue-router';
import { whenSignedOut } from './api.js';
import { session } from './session.js';
import Account from './pages/Account.vue';
import Announcement from './pages/Announcement.vue';
import Bus from './pages/Bus.vue';
import Calendar from './pages/Calendar.vue';
import Child from './pages/Child.vue';
import Children from './pages/Children.vue';
import ChildTimetable from './pages/ChildTimetable.vue';
import Conversation from './pages/Conversation.vue';
import Details from './pages/Details.vue';
import Documents from './pages/Documents.vue';
import Exeats from './pages/Exeats.vue';
import FamilyPay from './pages/FamilyPay.vue';
import Meetings from './pages/Meetings.vue';
import Messages from './pages/Messages.vue';
import News from './pages/News.vue';
import Pickup from './pages/Pickup.vue';
import Notifications from './pages/Notifications.vue';
import SetPassword from './pages/SetPassword.vue';
import SignIn from './pages/SignIn.vue';
import Slips from './pages/Slips.vue';

// Hash URLs (/parent#/children/5): one Laravel page serves every screen, also offline.
export const router = createRouter({
    history: createWebHashHistory(),
    routes: [
        { path: '/sign-in', name: 'sign-in', component: SignIn, meta: { guest: true } },
        { path: '/set-password', name: 'set-password', component: SetPassword, meta: { guest: true } },
        { path: '/', name: 'children', component: Children },
        { path: '/children/:id(\\d+)', name: 'child', component: Child, props: (route) => ({ id: Number(route.params.id) }) },
        { path: '/children/:id(\\d+)/timetable', name: 'child-timetable', component: ChildTimetable, props: (route) => ({ id: Number(route.params.id) }) },
        { path: '/messages', name: 'messages', component: Messages },
        { path: '/messages/:id(\\d+)', name: 'conversation', component: Conversation, props: (route) => ({ id: Number(route.params.id) }) },
        { path: '/news', name: 'news', component: News },
        { path: '/pickup', name: 'pickup', component: Pickup },
        { path: '/exeats', name: 'exeats', component: Exeats },
        { path: '/bus', name: 'bus', component: Bus },
        { path: '/documents', name: 'documents', component: Documents },
        { path: '/calendar', name: 'calendar', component: Calendar },
        { path: '/meetings', name: 'meetings', component: Meetings },
        { path: '/pay', name: 'family-pay', component: FamilyPay },
        { path: '/slips', name: 'slips', component: Slips },
        { path: '/details', name: 'details', component: Details },
        { path: '/news/:id(\\d+)', name: 'announcement', component: Announcement, props: (route) => ({ id: Number(route.params.id) }) },
        { path: '/notifications', name: 'notifications', component: Notifications },
        { path: '/account', name: 'account', component: Account },
        { path: '/:rest(.*)*', redirect: '/' },
    ],
    scrollBehavior: () => ({ top: 0 }),
});

router.beforeEach((to) => {
    if (!to.meta.guest && !session.token) {
        return { name: 'sign-in' };
    }
    if (to.meta.guest && session.token) {
        return { name: 'children' };
    }
});

whenSignedOut(() => router.push({ name: 'sign-in' }));
