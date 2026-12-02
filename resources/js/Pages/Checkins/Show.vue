<script setup>
import { Head, Link } from '@inertiajs/vue3';
import { ChevronLeft } from 'lucide-vue-next';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import KeepsakeCard from '@/Components/KeepsakeCard.vue';

defineOptions({ layout: AuthenticatedLayout });

defineProps({
    cycle: Object,
    entries: { type: Array, default: () => [] },
    me: Number,
});
</script>

<template>
    <div class="space-y-5">
        <Head :title="`${cycle.label} · emlékkártya`" />

        <Link :href="route('checkins.index')" class="inline-flex items-center gap-1 text-sm font-bold text-ink-soft">
            <ChevronLeft :size="18" /> Havi visszatekintés
        </Link>

        <KeepsakeCard :label="cycle.label" :stamp="cycle.stamp" :entries="entries" :me="me" />

        <section v-if="entries.some((e) => e.hard_moment)" class="card space-y-4 p-5">
            <h2 class="font-extrabold">Ami nehezebb vagy fárasztóbb volt 🫶</h2>
            <p class="-mt-2 text-xs text-ink-soft">Nem hibáztatásból. Csak hogy tudjatok egymás érzéseiről.</p>
            <div v-for="entry in entries.filter((e) => e.hard_moment)" :key="entry.user_id">
                <h3 class="text-sm font-extrabold text-primary">{{ entry.user_id === me ? 'Te' : entry.name }}</h3>
                <p class="whitespace-pre-line break-words">{{ entry.hard_moment }}</p>
            </div>
        </section>

        <section v-if="entries.some((e) => e.wish)" class="card space-y-4 p-5">
            <h2 class="font-extrabold">Kívánság a következő hónapra 🌱</h2>
            <div v-for="entry in entries.filter((e) => e.wish)" :key="entry.user_id">
                <h3 class="text-sm font-extrabold text-primary">{{ entry.user_id === me ? 'Te' : entry.name }}</h3>
                <p class="whitespace-pre-line break-words">{{ entry.wish }}</p>
            </div>
        </section>
    </div>
</template>
