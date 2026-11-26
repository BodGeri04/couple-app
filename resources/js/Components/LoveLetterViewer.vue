<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { Heart, X } from 'lucide-vue-next';

const props = defineProps({
    letter: { type: Object, required: true },
});

const emit = defineEmits(['close']);

const zoomed = ref(null);

const dateLabel = computed(() =>
    props.letter.scheduled_at
        ? new Date(props.letter.scheduled_at).toLocaleDateString('hu-HU', { year: 'numeric', month: 'long', day: 'numeric' })
        : '',
);

const photos = computed(() => props.letter.photos ?? []);
const tilt = (index) => (index % 2 === 0 ? '-rotate-2' : 'rotate-2');

const onKey = (event) => {
    if (event.key !== 'Escape') return;
    if (zoomed.value) zoomed.value = null;
    else emit('close');
};

onMounted(() => {
    document.body.style.overflow = 'hidden';
    window.addEventListener('keydown', onKey);
});
onBeforeUnmount(() => {
    document.body.style.overflow = '';
    window.removeEventListener('keydown', onKey);
});
</script>

<template>
    <Teleport to="body">
        <div
            class="letter-view fixed inset-0 z-[100] overflow-y-auto bg-black/60 backdrop-blur-sm"
            role="dialog"
            aria-modal="true"
            :aria-label="letter.title"
            @click.self="emit('close')"
        >
            <button
                type="button"
                class="fixed right-4 z-[101] grid h-11 w-11 place-items-center rounded-full bg-white/90 text-[#4a3440] shadow-lg transition active:scale-90"
                style="top: max(1rem, env(safe-area-inset-top))"
                aria-label="Bezárás"
                @click="emit('close')"
            >
                <X :size="22" />
            </button>

            <article
                class="letter-paper relative mx-auto my-6 w-[calc(100%-2rem)] max-w-lg rounded-[1.75rem] bg-[#fffaf5] px-6 pb-10 pt-12 text-[#4a3440] shadow-2xl sm:px-10"
                style="margin-top: max(1.5rem, calc(env(safe-area-inset-top) + 1rem)); margin-bottom: max(1.5rem, env(safe-area-inset-bottom))"
            >
                <div class="pointer-events-none absolute inset-3 rounded-[1.25rem] border border-[#f2cdd8]" aria-hidden="true"></div>

                <header class="relative text-center">
                    <p v-if="dateLabel" class="text-xs font-bold uppercase tracking-[0.22em] text-[#b07a8c]">{{ dateLabel }}</p>
                    <h1 class="mt-3 font-serif text-3xl font-bold leading-tight sm:text-4xl">{{ letter.title }}</h1>
                    <div class="mt-4 flex items-center justify-center gap-3 text-[#ec588a]" aria-hidden="true">
                        <span class="h-px w-12 bg-[#f2cdd8]"></span>
                        <Heart :size="16" fill="currentColor" />
                        <span class="h-px w-12 bg-[#f2cdd8]"></span>
                    </div>
                </header>

                <p class="relative mt-8 whitespace-pre-line break-words font-serif text-lg leading-8">{{ letter.body }}</p>

                <footer class="relative mt-10 text-right font-serif">
                    <p class="text-base italic text-[#b07a8c]">Szeretettel,</p>
                    <p class="mt-1 text-2xl font-bold italic">{{ letter.from }} <span class="text-[#ec588a]">♥</span></p>
                </footer>

                <section v-if="photos.length" class="relative mt-10" :class="photos.length > 1 ? 'grid grid-cols-2 gap-4' : ''">
                    <button
                        v-for="(photo, index) in photos"
                        :key="photo.id"
                        type="button"
                        class="block rounded-sm bg-white p-2 pb-6 shadow-md ring-1 ring-black/5 transition active:scale-95"
                        :class="[tilt(index), photos.length === 1 ? 'mx-auto max-w-xs' : '']"
                        :aria-label="`Fénykép ${index + 1} megnyitása`"
                        @click="zoomed = photo"
                    >
                        <img :src="photo.url" alt="" loading="lazy" class="aspect-square w-full object-cover" />
                    </button>
                </section>
            </article>

            <Transition name="fade">
                <div
                    v-if="zoomed"
                    class="fixed inset-0 z-[102] grid place-items-center bg-black/90 p-4"
                    @click="zoomed = null"
                >
                    <img :src="zoomed.url" alt="" class="max-h-full max-w-full rounded-lg object-contain" />
                    <button
                        type="button"
                        class="fixed right-4 grid h-11 w-11 place-items-center rounded-full bg-white/90 text-[#4a3440]"
                        style="top: max(1rem, env(safe-area-inset-top))"
                        aria-label="Bezárás"
                        @click.stop="zoomed = null"
                    >
                        <X :size="22" />
                    </button>
                </div>
            </Transition>
        </div>
    </Teleport>
</template>
