<script setup>
import { ref } from 'vue';
import { router } from '@inertiajs/vue3';
import { Lock, Trash2 } from 'lucide-vue-next';

defineProps({
    notes: { type: Array, default: () => [] },
    period: String,
});

const MONTHS = ['január', 'február', 'március', 'április', 'május', 'június', 'július', 'augusztus', 'szeptember', 'október', 'november', 'december'];
const monthName = (period) => MONTHS[Number(period.split('-')[1]) - 1];

const body = ref('');
const processing = ref(false);

const add = () => {
    if (!body.value.trim() || processing.value) return;

    router.post(
        route('checkins.notes.store'),
        { body: body.value },
        {
            preserveScroll: true,
            onStart: () => (processing.value = true),
            onSuccess: () => (body.value = ''),
            onFinish: () => (processing.value = false),
        },
    );
};

const remove = (note) => router.delete(route('checkins.notes.destroy', note.id), { preserveScroll: true });
</script>

<template>
    <section class="card space-y-3 p-5">
        <div>
            <h2 class="flex items-center gap-2 font-extrabold">
                Jegyzetfüzet
                <span class="inline-flex items-center gap-1 rounded-full bg-surface-2 px-2 py-0.5 text-[11px] font-bold text-ink-soft">
                    <Lock :size="11" /> csak te látod
                </span>
            </h2>
            <p class="text-sm text-ink-soft">Dobd ide, ami eszedbe jut, hogy a hónap végén ne kelljen emlékezned rá.</p>
        </div>

        <form class="flex gap-2" @submit.prevent="add">
            <input v-model="body" class="field min-w-0" maxlength="500" placeholder="pl. a tegnapi séta a folyónál…" autocomplete="off" />
            <button type="submit" class="shrink-0 rounded-2xl bg-primary px-4 text-sm font-extrabold text-white shadow-pop transition active:scale-95 disabled:opacity-50" :disabled="!body.trim() || processing">
                Mentés
            </button>
        </form>

        <ul v-if="notes.length" class="space-y-2">
            <li v-for="note in notes" :key="note.id" class="flex items-start gap-3 rounded-2xl bg-surface-2 px-4 py-3">
                <div class="min-w-0 flex-1">
                    <p class="whitespace-pre-line break-words text-sm">{{ note.body }}</p>
                    <p v-if="note.period !== period" class="mt-1 text-xs font-bold text-ink-soft">{{ monthName(note.period) }}</p>
                </div>
                <button type="button" class="shrink-0 text-ink-soft" :aria-label="`Jegyzet törlése`" @click="remove(note)">
                    <Trash2 :size="16" />
                </button>
            </li>
        </ul>
    </section>
</template>
