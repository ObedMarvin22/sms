<script setup>
import { computed, onMounted, ref } from 'vue';
import { api, ApiError } from '../api.js';
import { shortDate } from '../format.js';
import ErrorNote from '../components/ErrorNote.vue';
import ErrorState from '../components/ErrorState.vue';
import Icon from '../components/Icon.vue';
import PrimaryButton from '../components/PrimaryButton.vue';

// One payment for several children (Parent app 2): choose who and how much, see the total
// with any Paystack charge, then one Paystack page. Each child gets their own receipt.
const children = ref(null);
const error = ref(null);
const rows = ref([]); // { id, name, class, balance, next_due, chosen, amount }
const paying = ref(false);
const payError = ref(null);
const checkout = ref(null);

async function load() {
    error.value = null;
    try {
        children.value = (await api('children')).data.filter((c) => c.sees_fees);
        rows.value = children.value.map((c) => ({
            id: c.id,
            name: c.first_name,
            class: c.class,
            balance: c.balance,
            next_due: c.next_due,
            chosen: (c.balance?.pesewas ?? 0) > 0,
            // What is due now if there is a plan, else the whole balance.
            amount: (c.next_due?.amount.pesewas ?? Math.max(0, c.balance?.pesewas ?? 0)) > 0
                ? ((c.next_due?.amount.pesewas ?? c.balance.pesewas) / 100).toFixed(2)
                : '',
        }));
    } catch (e) {
        error.value = e.message;
    }
}

const chosen = computed(() => rows.value.filter((r) => r.chosen));
const total = computed(() => chosen.value.reduce((sum, r) => sum + Math.round((Number.parseFloat(String(r.amount).replace(/,/g, '')) || 0) * 100), 0));
const cedis = (pesewas) => `GH₵${(pesewas / 100).toLocaleString('en-GH', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;

/** The server's field error for a chosen row, e.g. "lines.1.amount". */
function rowError(row, field) {
    const index = chosen.value.indexOf(row);
    return index < 0 ? null : payError.value?.field(`lines.${index}.${field}`) ?? null;
}

async function start() {
    payError.value = null;
    if (chosen.value.length === 0) {
        payError.value = new ApiError(0, 'Tick at least one child to pay for.');
        return;
    }
    paying.value = true;
    try {
        checkout.value = (await api('payments', { method: 'POST', body: { lines: chosen.value.map((r) => ({ student_id: r.id, amount: String(r.amount) })) } })).data;
    } catch (e) {
        payError.value = e instanceof ApiError ? e : new ApiError(0, e.message);
    } finally {
        paying.value = false;
    }
}

function continueToPaystack() {
    window.location.assign(checkout.value.authorization_url);
}

const generalError = computed(() => {
    if (!payError.value) {
        return null;
    }
    const fieldErrors = Object.keys(payError.value.errors ?? {}).some((k) => k.startsWith('lines.'));
    return fieldErrors ? 'Please check the amounts below.' : payError.value.message;
});

onMounted(load);
</script>

<template>
    <section class="mx-auto max-w-2xl">
        <RouterLink :to="{ name: 'children' }" class="press inline-flex items-center gap-1 text-sm font-bold text-muted hover:text-ink">
            <Icon name="back" size="size-4" /> Children
        </RouterLink>
        <h1 class="mt-3 text-2xl font-bold tracking-tight">Pay for several children</h1>
        <p class="mt-1 text-muted">One payment by card or mobile money. Each child gets their own receipt.</p>

        <ErrorState v-if="error" class="mt-6" :message="error" @retry="load" />
        <div v-else-if="children === null" class="mt-6 space-y-3" aria-hidden="true"><div v-for="n in 2" :key="n" class="skeleton h-20 rounded-2xl"></div></div>

        <form v-else-if="!checkout" class="mt-6 space-y-4" novalidate @submit.prevent="start">
            <ErrorNote :message="generalError" />
            <ul class="divide-y divide-line overflow-hidden rounded-2xl bg-surface ring-1 ring-line">
                <li v-for="row in rows" :key="row.id" class="p-4" data-test="family-row">
                    <label class="flex cursor-pointer items-start gap-3">
                        <input v-model="row.chosen" type="checkbox" class="mt-1 size-5 shrink-0 accent-[var(--color-school)]" />
                        <span class="min-w-0 flex-1">
                            <span class="block font-bold">{{ row.name }}</span>
                            <span class="block text-sm text-muted">
                                {{ row.class ?? 'Not in a class' }} ·
                                <template v-if="row.balance.pesewas > 0">owes {{ row.balance.display }}</template>
                                <template v-else>nothing owed</template>
                                <template v-if="row.next_due"> · <span :class="row.next_due.overdue ? 'font-bold text-absent' : ''">{{ row.next_due.overdue ? `${row.next_due.amount.display} overdue` : `${row.next_due.amount.display} due ${shortDate(row.next_due.due_on)}` }}</span></template>
                            </span>
                        </span>
                    </label>
                    <div v-if="row.chosen" class="mt-3 ml-8">
                        <label class="sr-only" :for="`amount-${row.id}`">Amount for {{ row.name }} (GH₵)</label>
                        <div class="flex items-center gap-2">
                            <span class="text-sm text-muted">GH₵</span>
                            <input :id="`amount-${row.id}`" v-model="row.amount" inputmode="decimal" placeholder="500.00" class="w-36 rounded-xl border bg-surface px-3 py-2 text-base outline-none focus:border-school focus:ring-2 focus:ring-school/25" :class="rowError(row, 'amount') ? 'border-absent' : 'border-line'" />
                        </div>
                        <p v-if="rowError(row, 'amount')" class="mt-1 text-sm text-absent">{{ rowError(row, 'amount') }}</p>
                    </div>
                </li>
            </ul>

            <div class="flex items-center justify-between rounded-2xl bg-surface p-4 ring-1 ring-line">
                <span class="text-muted">{{ chosen.length }} {{ chosen.length === 1 ? 'child' : 'children' }}</span>
                <span class="text-xl font-bold tabular-nums" data-test="family-total">{{ cedis(total) }}</span>
            </div>
            <PrimaryButton :busy="paying"><Icon name="card" /> {{ paying ? 'Preparing payment…' : 'Continue' }}</PrimaryButton>
        </form>

        <div v-else class="mt-6 space-y-3">
            <dl class="space-y-1.5 rounded-2xl bg-surface p-4 text-sm ring-1 ring-line">
                <div v-for="line in checkout.lines" :key="line.student_id" class="flex justify-between"><dt>{{ line.name }}</dt><dd class="tabular-nums">{{ line.amount.display }}</dd></div>
                <div v-if="checkout.charge.pesewas > 0" class="flex justify-between text-muted"><dt>Paystack charge</dt><dd class="tabular-nums">{{ checkout.charge.display }}</dd></div>
                <div class="flex justify-between border-t border-line pt-1.5 text-base font-bold"><dt>You pay</dt><dd class="tabular-nums">{{ checkout.total.display }}</dd></div>
            </dl>
            <PrimaryButton type="button" @click="continueToPaystack">Continue to Paystack</PrimaryButton>
            <button type="button" class="press w-full py-1 text-sm font-bold text-muted" @click="checkout = null">Change the amounts</button>
        </div>
    </section>
</template>
