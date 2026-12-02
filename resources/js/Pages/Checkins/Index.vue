<script setup>
import { computed, onMounted, ref } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { BookHeart, Check, Hourglass, Lock, Sparkles } from 'lucide-vue-next';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import CheckinNotes from '@/Components/CheckinNotes.vue';
import CheckinSheet from '@/Components/CheckinSheet.vue';

defineOptions({ layout: AuthenticatedLayout });

const props = defineProps({
    cycle: Object,
    mine: Object,
    partnerSubmitted: Boolean,
    notes: { type: Array, default: () => [] },
    notePeriod: String,
    vibes: { type: Array, default: () => [] },
    snoozeDays: { type: Array, default: () => [2, 3] },
    archive: { type: Array, default: () => [] },
});

const page = usePage();
const partnerName = computed(() => page.props.auth.partner?.name ?? 'A párod');

const sheetOpen = ref(false);
const state = computed(() => props.cycle?.state ?? 'none');

// Coming back with the browser's back button restores cached props, so re-check whether it has been seen.
onMounted(() => {
    if (state.value === 'revealed' && !props.cycle.recap_seen) router.reload({ only: ['cycle'] });
});
const canSnooze = computed(() => ['due', 'partner_done'].includes(state.value));
const iAmDone = computed(() => !!props.mine?.submitted);

const snooze = (days) => router.post(route('checkins.snooze', props.cycle.id), { days }, { preserveScroll: true });

const snoozedUntil = computed(() =>
    props.mine?.snoozed_until
        ? new Date(props.mine.snoozed_until).toLocaleDateString('hu-HU', { month: 'long', day: 'numeric' })
        : '',
);
</script>

<template>
    <div class="space-y-5">
        <Head title="Havi visszatekintés" />

        <div>
            <h1 class="text-2xl font-extrabold tracking-tight">Havi visszatekintés</h1>
            <p class="text-sm text-ink-soft">Havonta egyszer, pár perc. Hogy esett együtt lenni? Nincs jó és rossz válasz. 💗</p>
        </div>

        <!-- Unlocked: straight to the keepsake. Only glows until it has been opened once. -->
        <Link
            v-if="state === 'revealed'"
            :href="route('checkins.show', cycle.id)"
            class="card flex items-center gap-4 p-5 transition active:scale-[.98]"
            :class="cycle.recap_seen ? '' : 'animate-glow border border-primary/40'"
        >
            <div class="grid h-14 w-14 shrink-0 place-items-center rounded-2xl bg-primary/15 text-3xl">{{ cycle.stamp?.emoji ?? '✨' }}</div>
            <div class="min-w-0">
                <h2 class="font-extrabold">
                    <template v-if="cycle.recap_seen">{{ cycle.label }} emlékkártyátok</template>
                    <template v-else>Kinyílt a(z) {{ cycle.label }} emlékkártyátok</template>
                </h2>
                <p class="text-sm text-ink-soft">{{ cycle.stamp?.label }} · {{ cycle.recap_seen ? 'koppints az újranézéshez' : 'koppints a megnyitáshoz' }}</p>
            </div>
        </Link>

        <section v-else-if="cycle" class="card space-y-4 p-5">
            <div>
                <p class="text-xs font-extrabold uppercase tracking-widest text-primary">{{ cycle.label }}</p>
                <h2 class="mt-1 text-lg font-extrabold">
                    <template v-if="state === 'waiting'">Kész vagy, köszönjük! 🌸</template>
                    <template v-else-if="state === 'partner_done'">{{ partnerName }} már elkészült 💗</template>
                    <template v-else-if="state === 'snoozed'">Rendben, később jön az értesítés 🌿</template>
                    <template v-else>Hogy esett együtt lenni az elmúlt hónapban?</template>
                </h2>
                <p class="mt-1 text-sm text-ink-soft">
                    <template v-if="state === 'waiting'">A közös emlékkártya akkor nyílik meg, amint {{ partnerName }} is végez. Addig a válaszaid csak nálad vannak.</template>
                    <template v-else-if="state === 'partner_done'">Ha te is kész vagy, együtt nyílik meg a közös emlékkártyátok. Amit {{ partnerName }} írt, addig titok. 🤫</template>
                    <template v-else-if="state === 'snoozed'">Legközelebb {{ snoozedUntil }} körül szólunk. Ha mégis most jó, nyugodtan kezdheted.</template>
                    <template v-else>Egy hangulat, egy szép pillanat, ha van, egy nehezebb is. A többi nem kötelező.</template>
                </p>
            </div>

            <!-- Reveal together: both locks have to open -->
            <div class="grid grid-cols-2 gap-2 text-sm font-bold">
                <div class="flex items-center gap-2 rounded-2xl px-3 py-2.5" :class="iAmDone ? 'bg-primary/15 text-primary' : 'bg-surface-2 text-ink-soft'">
                    <component :is="iAmDone ? Check : Hourglass" :size="16" class="shrink-0" />
                    <span class="truncate">Te: {{ iAmDone ? 'kész' : 'még nem' }}</span>
                </div>
                <div class="flex items-center gap-2 rounded-2xl px-3 py-2.5" :class="partnerSubmitted ? 'bg-primary/15 text-primary' : 'bg-surface-2 text-ink-soft'">
                    <component :is="partnerSubmitted ? Check : Hourglass" :size="16" class="shrink-0" />
                    <span class="truncate">{{ partnerName }}: {{ partnerSubmitted ? 'kész' : 'még nem' }}</span>
                </div>
            </div>

            <button type="button" class="btn-primary" @click="sheetOpen = true">
                <Sparkles :size="18" />
                <template v-if="iAmDone">Válaszaim módosítása</template>
                <template v-else-if="mine?.vibe || mine?.highlight || mine?.hard_moment || mine?.wish">Folytatom a piszkozatot</template>
                <template v-else>Kitöltöm</template>
            </button>

            <div v-if="canSnooze" class="flex flex-wrap items-center justify-center gap-2 text-sm">
                <span class="text-ink-soft">Most nem alkalmas?</span>
                <button
                    v-for="days in snoozeDays"
                    :key="days"
                    type="button"
                    class="rounded-full bg-surface-2 px-3 py-1.5 font-extrabold text-ink-soft transition active:scale-95"
                    @click="snooze(days)"
                >
                    {{ days }} nap múlva
                </button>
            </div>
        </section>

        <div v-else class="card p-8 text-center">
            <div class="animate-float text-5xl">🌙</div>
            <h2 class="mt-3 text-lg font-extrabold">Még nincs mit visszanézni</h2>
            <p class="mt-1 text-sm text-ink-soft">A havi visszatekintés a hónap első napján nyílik meg, amint mindketten csatlakoztatok.</p>
        </div>

        <CheckinNotes :notes="notes" :period="notePeriod" />

        <section v-if="archive.length" class="space-y-3">
            <h2 class="flex items-center gap-2 text-lg font-extrabold"><BookHeart :size="20" class="text-primary" /> Korábbi hónapok</h2>
            <ul class="grid grid-cols-2 gap-3">
                <li v-for="past in archive" :key="past.id">
                    <Link :href="route('checkins.show', past.id)" class="card block p-4 transition active:scale-95">
                        <div class="text-3xl">{{ past.stamp?.emoji ?? '💗' }}</div>
                        <div class="mt-2 text-sm font-extrabold">{{ past.label }}</div>
                        <div class="text-xs text-ink-soft">{{ past.stamp?.label }}</div>
                    </Link>
                </li>
            </ul>
        </section>

        <p class="flex items-center justify-center gap-1.5 text-center text-xs text-ink-soft">
            <Lock :size="12" /> A jegyzeteid és a piszkozataid titkosítva vannak tárolva, és csak te láthatod őket.
        </p>

        <CheckinSheet v-if="cycle && state !== 'revealed'" :open="sheetOpen" :cycle="cycle" :mine="mine" :vibes="vibes" :notes="notes" @close="sheetOpen = false" />
    </div>
</template>
