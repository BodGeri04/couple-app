<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { CalendarHeart, Camera, ShoppingBasket, Gift, Heart, Mail, MoonStar } from 'lucide-vue-next';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import CountdownCard from '@/Components/CountdownCard.vue';
import InstallCard from '@/Components/InstallCard.vue';
import { useBurst } from '@/Composables/useBurst';
import NotificationCard from '@/Components/NotificationCard.vue';

defineOptions({ layout: AuthenticatedLayout });

const props = defineProps({
    checkin: { type: Object, default: null },
    nextEvent: Object,
    shoppingOpen: { type: Number, default: 0 },
    wishesPending: { type: Number, default: 0 },
    lettersCount: { type: Number, default: 0 },
    thinkingIncoming: { type: Object, default: null },
    thinkingCooldown: { type: Number, default: 0 },
});

const page = usePage();
const user = computed(() => page.props.auth.user);
const partner = computed(() => page.props.auth.partner);
const unseen = computed(() => page.props.unseenSnaps ?? 0);
const site = computed(() => page.props.site);
const ui = computed(() => site.value?.ui ?? {});
const { burst } = useBurst();

const hour = new Date().getHours();
const greeting = hour < 10 ? 'Jó reggelt' : hour < 18 ? 'Szia' : 'Jó estét';

// "Gondolok rád": the server clears the nudge once handed over, so it is kept here until dismissed.
const incoming = ref(props.thinkingIncoming);
const cooldown = ref(props.thinkingCooldown);
const now = ref(Date.now());
let pollTimer;
let tickTimer;

watch(
    () => props.thinkingIncoming,
    (value) => {
        if (value) incoming.value = value;
    },
);

const sentAgo = computed(() => {
    if (!incoming.value) return '';
    const minutes = Math.floor((now.value / 1000 - incoming.value.sent_at) / 60);
    return minutes < 1 ? 'épp most' : `${minutes} perce`;
});

const cooldownMinutes = computed(() => Math.max(1, Math.ceil(cooldown.value / 60)));

const sendThought = async (event) => {
    if (cooldown.value > 0) return;

    burst(event, 'mixed', 14);
    cooldown.value = 15 * 60; // optimistic, corrected by the server response

    try {
        const { data } = await window.axios.post(route('thinking.store'));
        cooldown.value = data.cooldown;
    } catch (error) {
        cooldown.value = error.response?.data?.cooldown ?? 0;
    }
};

const poll = async () => {
    if (document.hidden) return;

    try {
        const { data } = await window.axios.get(route('thinking.show'));
        if (data.incoming) incoming.value = data.incoming;
        cooldown.value = data.cooldown;
    } catch {
        // Transient network error: try again on the next tick.
    }
};
const onVisible = () => poll();

onMounted(() => {
    if (props.checkin?.state === 'revealed' && !props.checkin.recap_seen) router.reload({ only: ['checkin'] });
    pollTimer = setInterval(poll, 5000);
    tickTimer = setInterval(() => {
        now.value = Date.now();
        if (cooldown.value > 0) cooldown.value--;
    }, 1000);
    document.addEventListener('visibilitychange', onVisible);
});
onBeforeUnmount(() => {
    clearInterval(pollTimer);
    clearInterval(tickTimer);
    document.removeEventListener('visibilitychange', onVisible);
});

const checkinFresh = computed(() => ['due', 'partner_done'].includes(props.checkin?.state) || (props.checkin?.state === 'revealed' && !props.checkin.recap_seen));

const checkinHint = computed(() => {
    const label = props.checkin?.label;

    return (
        {
            due: `${label}: hogy esett együtt lenni? Pár perc az egész.`,
            snoozed: 'Később visszahozzuk, ráérsz.',
            partner_done: `${partner.value?.name ?? 'A párod'} már kész, te jössz 💗`,
            waiting: `Kész vagy! Várjuk, hogy ${partner.value?.name ?? 'a párod'} is végezzen.`,
            revealed: props.checkin?.recap_seen ? `${label} emlékkártyátok: nézzétek meg újra 💗` : `Kinyílt a ${label} emlékkártyátok ✨`,
        }[props.checkin?.state] ?? ''
    );
});

const tiles = computed(() =>
    [
        { feature: 'calendar', label: 'Naptár', hint: 'Különleges napok', icon: CalendarHeart, href: route('calendar.index') },
        {
            feature: 'snaps',
            label: 'Pillanat',
            hint: unseen.value ? `${unseen.value} új vár rád` : 'Képküldés',
            icon: Camera,
            href: route('snaps.index'),
        },
        {
            feature: 'shopping',
            label: 'Bevásárlás',
            hint: props.shoppingOpen ? `${props.shoppingOpen} tétel vár` : 'Közös lista',
            icon: ShoppingBasket,
            href: route('shopping.index'),
        },
        {
            feature: 'wishes',
            label: 'Kívánságok',
            hint: props.wishesPending ? `${props.wishesPending} vár válaszra` : 'Ötletek ajándékhoz',
            icon: Gift,
            href: route('wishes.index'),
        },
    ].filter((tile) => site.value?.features?.[tile.feature] !== false),
);
</script>

<template>
    <div class="space-y-5">
        <Head title="Kezdőlap" />

        <section class="card relative overflow-hidden p-6">
            <div class="pointer-events-none absolute -right-8 -top-8 h-32 w-32 rounded-full bg-primary/15 blur-2xl"></div>
            <h1 class="text-2xl font-extrabold tracking-tight">{{ greeting }}, {{ user.name }}!</h1>
            <p class="mt-1 text-ink-soft">
                <template v-if="ui.welcome_text">{{ ui.welcome_text }}</template>
                <template v-else-if="partner">Csak te és {{ partner.name }}. Ez a ti kis titkos világotok.</template>
                <template v-else>Ez a ti kis titkos világotok.</template>
            </p>
        </section>

        <button
            v-if="incoming"
            type="button"
            class="card animate-glow flex w-full items-center gap-4 border border-primary/40 p-5 text-left"
            @click="incoming = null"
        >
            <div class="grid h-12 w-12 shrink-0 place-items-center rounded-2xl bg-primary/15 text-primary">
                <Heart :size="24" fill="currentColor" class="animate-heartbeat" />
            </div>
            <div>
                <h2 class="font-extrabold">{{ incoming.from_name }} gondolt rád nemrégiben!</h2>
                <p class="text-sm text-ink-soft">{{ sentAgo }} · koppints az elrejtéshez 💗</p>
            </div>
        </button>

        <InstallCard v-if="ui.install_card !== false" />
        <NotificationCard v-if="ui.notification_card !== false" />

        <template v-if="ui.countdown !== false && site?.features?.calendar !== false">
            <Link v-if="nextEvent" :href="route('calendar.index')" class="block transition active:scale-[.98]">
                <CountdownCard :event="nextEvent" compact />
            </Link>
            <Link v-else :href="route('calendar.index')" class="card flex items-center gap-4 p-5 transition active:scale-[.98]">
                <div class="grid h-12 w-12 shrink-0 place-items-center rounded-2xl bg-surface-2 text-primary">
                    <CalendarHeart :size="24" />
                </div>
                <div>
                    <h2 class="font-extrabold">Még nincs közelgő esemény</h2>
                    <p class="text-sm text-ink-soft">Koppints ide, és add hozzá az első különleges napotokat.</p>
                </div>
            </Link>
        </template>

        <Link
            v-if="checkin && checkin.state !== 'none'"
            :href="route('checkins.index')"
            class="card flex items-center gap-4 p-5 transition active:scale-[.98]"
            :class="checkinFresh ? 'border-primary/50' : ''"
        >
            <div class="grid h-12 w-12 shrink-0 place-items-center rounded-2xl bg-surface-2 text-primary">
                <MoonStar :size="24" />
            </div>
            <div class="min-w-0">
                <h2 class="font-extrabold">Havi visszatekintés</h2>
                <p class="text-sm text-ink-soft">{{ checkinHint }}</p>
            </div>
        </Link>

        <section v-if="ui.tiles !== false && tiles.length" class="grid grid-cols-2 gap-3">
            <Link v-for="tile in tiles" :key="tile.label" :href="tile.href" class="card p-4 transition active:scale-95">
                <div class="mb-3 grid h-11 w-11 place-items-center rounded-2xl bg-surface-2 text-primary">
                    <component :is="tile.icon" :size="22" />
                </div>
                <div class="font-extrabold">{{ tile.label }}</div>
                <div class="text-sm text-ink-soft">{{ tile.hint }}</div>
            </Link>
        </section>

        <Link v-if="lettersCount" :href="route('letters.index')" class="card flex items-center gap-4 p-5 transition active:scale-[.98]">
            <div class="grid h-12 w-12 shrink-0 place-items-center rounded-2xl bg-surface-2 text-primary">
                <Mail :size="24" />
            </div>
            <div>
                <h2 class="font-extrabold">Leveleid</h2>
                <p class="text-sm text-ink-soft">{{ lettersCount }} levél · olvasd újra őket 💌</p>
            </div>
        </Link>

        <section v-if="ui.burst_button !== false" class="text-center">
            <button type="button" class="btn-primary disabled:opacity-60" :disabled="cooldown > 0" @click="sendThought">
                <Heart :size="20" fill="currentColor" />
                Gondolok rád
            </button>
            <p class="mt-2 text-xs text-ink-soft">
                <template v-if="cooldown > 0">Elküldve 💗 Újra {{ cooldownMinutes }} perc múlva küldhetsz.</template>
                <template v-else>Koppints, és {{ partner?.name ?? 'a párod' }} értesül róla!</template>
            </p>
        </section>
    </div>
</template>