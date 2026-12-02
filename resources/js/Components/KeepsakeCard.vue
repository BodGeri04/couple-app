<script setup>
import { computed } from 'vue';

const props = defineProps({
    label: String,
    stamp: Object,
    entries: { type: Array, default: () => [] },
    me: Number,
});

const TONES = {
    sparkle: 'from-primary/30 via-peach/25 to-accent/30',
    sunny: 'from-peach/35 to-primary/15',
    cozy: 'from-surface-2 to-peach/25',
    weathered: 'from-accent/30 to-primary/15',
    twoviews: 'from-primary/20 to-accent/30',
};

const tone = computed(() => TONES[props.stamp?.tone] ?? TONES.cozy);
const owner = (entry) => (entry.user_id === props.me ? 'Te' : entry.name);
</script>

<template>
    <article class="card relative overflow-hidden">
        <div class="bg-gradient-to-br px-6 pb-6 pt-7 text-center" :class="tone">
            <p class="text-xs font-extrabold uppercase tracking-widest text-ink-soft">{{ label }}</p>

            <div v-if="stamp" class="mx-auto mt-4 w-fit -rotate-2 rounded-3xl border-2 border-dashed border-primary/50 bg-surface/80 px-6 py-4 shadow-soft">
                <div class="text-5xl">{{ stamp.emoji }}</div>
                <h2 class="mt-1 text-xl font-extrabold tracking-tight">{{ stamp.label }}</h2>
            </div>
            <p v-if="stamp" class="mx-auto mt-4 max-w-xs text-sm text-ink-soft">{{ stamp.blurb }}</p>
        </div>

        <ul class="divide-y divide-line/70">
            <li v-for="entry in entries" :key="entry.user_id" class="p-5">
                <div class="flex items-center justify-between gap-3">
                    <h3 class="font-extrabold">{{ owner(entry) }}</h3>
                    <span class="rounded-full bg-surface-2 px-3 py-1 text-sm font-bold text-ink-soft">
                        {{ entry.vibe_emoji }} {{ entry.vibe_label }}
                    </span>
                </div>
                <p class="mt-3 text-xs font-extrabold uppercase tracking-wide text-primary">Ami jólesett</p>
                <p v-if="entry.highlight" class="mt-1 whitespace-pre-line break-words">{{ entry.highlight }}</p>
                <p v-else class="mt-1 text-sm italic text-ink-soft">Most nem írt ide semmit 🌿</p>
            </li>
        </ul>
    </article>
</template>
