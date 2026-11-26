<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { router, usePage } from '@inertiajs/vue3';
import { Heart } from 'lucide-vue-next';
import LoveLetterViewer from '@/Components/LoveLetterViewer.vue';
import { useBurst } from '@/Composables/useBurst';

const POLL_MS = 30000;
const DISMISS_KEY = 'love-letter-dismissed';
const REDUCED = window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;

const page = usePage();
const { burst } = useBurst();

const pending = ref(page.props.pendingLetter ?? null);
const phase = ref('closed'); // closed | opening | reading
const letter = ref(null);
const openedIds = new Set();
let pollTimer;

const dismissedId = () => Number(sessionStorage.getItem(DISMISS_KEY)) || null;
const dismissed = ref(dismissedId());

const envelope = computed(() => {
    const value = pending.value;
    return value && !openedIds.has(value.id) && dismissed.value !== value.id ? value : null;
});

const showEnvelope = computed(() => envelope.value && phase.value !== 'reading');

watch(
    () => page.props.pendingLetter,
    (value) => {
        if (phase.value === 'closed') pending.value = value ?? null;
    },
);

const poll = async () => {
    if (document.hidden || phase.value !== 'closed') return;

    try {
        const { data } = await window.axios.get(route('letters.pending'));
        pending.value = data.letter;
    } catch {
        // Transient network error: try again on the next tick.
    }
};
const onVisible = () => poll();

onMounted(() => {
    pollTimer = setInterval(poll, POLL_MS);
    document.addEventListener('visibilitychange', onVisible);
});
onBeforeUnmount(() => {
    clearInterval(pollTimer);
    document.removeEventListener('visibilitychange', onVisible);
});

const wait = (ms) => new Promise((resolve) => setTimeout(resolve, REDUCED ? Math.min(ms, 150) : ms));

const open = async (event) => {
    if (phase.value !== 'closed' || !envelope.value) return;

    const id = envelope.value.id;
    phase.value = 'opening';
    burst(event, 'mixed', 16);

    try {
        // The flap and the letter animate while the text is fetched.
        const [{ data }] = await Promise.all([window.axios.get(route('letters.show', id)), wait(1300)]);
        openedIds.add(id);
        letter.value = data;
        phase.value = 'reading';
    } catch {
        phase.value = 'closed';
    }
};

const later = () => {
    if (!envelope.value || phase.value !== 'closed') return;

    sessionStorage.setItem(DISMISS_KEY, String(envelope.value.id));
    dismissed.value = envelope.value.id;
};

const closeLetter = () => {
    phase.value = 'closed';
    letter.value = null;
    pending.value = null;
    router.reload({ only: ['pendingLetter', 'lettersCount'] });
    poll(); // another letter may be waiting
};
</script>

<template>
    <Teleport to="body">
        <Transition name="fade">
            <div
                v-if="showEnvelope"
                class="fixed inset-0 z-[90] grid place-items-center bg-black/55 p-6 backdrop-blur-sm"
                role="dialog"
                aria-modal="true"
                aria-label="Levelet kaptál"
            >
                <div class="env-pop flex flex-col items-center">
                    <p class="env-caption mb-8 text-center text-white" :class="{ 'opacity-0': phase === 'opening' }">
                        <span class="block text-2xl font-extrabold">{{ envelope.from }} levelet küldött neked</span>
                        <span class="mt-1 block text-base font-semibold text-white/80">Koppints a borítékra a kibontáshoz</span>
                    </p>

                    <button
                        type="button"
                        class="env-wrap"
                        :class="{ 'env-open': phase === 'opening' }"
                        :disabled="phase !== 'closed'"
                        aria-label="Boríték kibontása"
                        @click="open"
                    >
                        <span class="env env-float">
                            <span class="env-back"></span>
                            <span class="env-paper"></span>
                            <span class="env-front"></span>
                            <span class="env-flap"></span>
                            <span class="env-seal">
                                <Heart :size="22" fill="currentColor" class="animate-heartbeat" />
                            </span>
                        </span>
                    </button>

                    <button
                        type="button"
                        class="mt-10 rounded-full px-5 py-2 text-sm font-bold text-white/80 transition active:scale-95"
                        :class="{ 'opacity-0': phase === 'opening' }"
                        @click="later"
                    >
                        Később
                    </button>
                </div>
            </div>
        </Transition>

        <LoveLetterViewer v-if="phase === 'reading' && letter" :letter="letter" @close="closeLetter" />
    </Teleport>
</template>
