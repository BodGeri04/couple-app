<script setup>
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import { Lock, NotebookPen } from 'lucide-vue-next';
import BottomSheet from '@/Components/BottomSheet.vue';
import { useBurst } from '@/Composables/useBurst';

const props = defineProps({
    open: Boolean,
    cycle: Object,
    mine: Object,
    vibes: { type: Array, default: () => [] },
    notes: { type: Array, default: () => [] },
});
const emit = defineEmits(['close']);

const { burst } = useBurst();

const FIELDS = [
    { key: 'highlight', label: 'Egy pillanat, ami jólesett', placeholder: 'pl. a vasárnapi reggelink…', max: 800, rows: 3 },
    {
        key: 'hard_moment',
        label: 'Egy kicsit nehezebb vagy fárasztóbb pillanat',
        hint: 'Nem keressük, ki tehet róla. Csak azt írd le, te hogyan érezted magad.',
        placeholder: 'pl. a hét közepe nagyon kimerítő volt…',
        max: 800,
        rows: 3,
    },
    { key: 'wish', label: 'Egy apró kívánság a következő hónapra', placeholder: 'pl. több közös séta', max: 400, rows: 2 },
];

const form = useForm({ vibe: null, highlight: '', hard_moment: '', wish: '' });
const submitted = computed(() => !!props.mine?.submitted);

const pickerFor = ref(null);
const usedNotes = ref([]);
const availableNotes = computed(() => props.notes.filter((note) => !usedNotes.value.includes(note.id)));

const saveState = ref('idle'); // idle | saving | saved
let lastSaved = '';
let timer;

const snapshot = () => JSON.stringify([form.vibe, form.highlight, form.hard_moment, form.wish]);

watch(
    () => props.open,
    (open) => {
        if (!open) return;
        form.clearErrors();
        form.vibe = props.mine?.vibe ?? null;
        form.highlight = props.mine?.highlight ?? '';
        form.hard_moment = props.mine?.hard_moment ?? '';
        form.wish = props.mine?.wish ?? '';
        pickerFor.value = null;
        usedNotes.value = [];
        saveState.value = 'idle';
        lastSaved = snapshot();
    },
);

// The private draft is saved as you type, so closing the sheet never loses anything.
const saveDraft = async () => {
    clearTimeout(timer);
    const current = snapshot();
    if (submitted.value || current === lastSaved) return;

    saveState.value = 'saving';
    try {
        await window.axios.put(route('checkins.draft', props.cycle.id), form.data());
        lastSaved = current;
        saveState.value = 'saved';
    } catch {
        saveState.value = 'idle';
    }
};

watch(snapshot, () => {
    if (!props.open || submitted.value) return;
    clearTimeout(timer);
    timer = setTimeout(saveDraft, 1200);
});

onBeforeUnmount(() => clearTimeout(timer));

const close = async () => {
    await saveDraft();
    router.reload({ only: ['mine'] });
    emit('close');
};

const pull = (field, note) => {
    const current = (form[field.key] ?? '').trim();
    form[field.key] = (current ? `${current}\n${note.body}` : note.body).slice(0, field.max);
    usedNotes.value.push(note.id);
    if (!availableNotes.value.length) pickerFor.value = null;
};

const submit = () => {
    clearTimeout(timer);
    form.post(route('checkins.submit', props.cycle.id), {
        preserveScroll: true,
        onSuccess: () => {
            burst({ clientX: window.innerWidth / 2, clientY: window.innerHeight / 2 }, 'heart', 12);
            emit('close');
        },
    });
};
</script>

<template>
    <BottomSheet
        :model-value="open"
        :title="submitted ? 'Válaszaid módosítása' : `${cycle?.label ?? ''} · visszatekintés`"
        @update:model-value="close"
    >
        <form class="space-y-5" @submit.prevent="submit">
            <p class="flex items-center gap-2 rounded-2xl bg-surface-2 px-4 py-3 text-sm text-ink-soft">
                <Lock :size="16" class="shrink-0" />
                Amit írsz, addig csak te látod, amíg a párod is kész nem lesz. Csak az első kérdés kötelező.
            </p>

            <fieldset>
                <legend class="mb-2 text-sm font-bold">Összességében milyen volt együtt lenni?</legend>
                <div class="grid grid-cols-5 gap-1.5">
                    <button
                        v-for="vibe in vibes"
                        :key="vibe.value"
                        type="button"
                        class="flex flex-col items-center gap-1 rounded-2xl border px-1 py-2.5 transition active:scale-95"
                        :class="form.vibe === vibe.value ? 'border-primary bg-primary/10 shadow-soft' : 'border-line bg-surface'"
                        :aria-pressed="form.vibe === vibe.value"
                        @click="form.vibe = vibe.value"
                    >
                        <span class="text-2xl">{{ vibe.emoji }}</span>
                        <span class="text-center text-[10px] font-bold leading-tight text-ink-soft">{{ vibe.label }}</span>
                    </button>
                </div>
                <p v-if="form.errors.vibe" class="mt-1.5 text-sm font-semibold text-primary">{{ form.errors.vibe }}</p>
            </fieldset>

            <div v-for="field in FIELDS" :key="field.key">
                <div class="mb-1.5 flex items-end justify-between gap-2">
                    <label :for="`checkin-${field.key}`" class="text-sm font-bold">
                        {{ field.label }} <span class="font-semibold text-ink-soft">(nem kötelező)</span>
                    </label>
                </div>
                <p v-if="field.hint" class="mb-1.5 text-xs text-ink-soft">{{ field.hint }}</p>

                <textarea
                    :id="`checkin-${field.key}`"
                    v-model="form[field.key]"
                    class="field"
                    :rows="field.rows"
                    :maxlength="field.max"
                    :placeholder="field.placeholder"
                ></textarea>
                <p v-if="form.errors[field.key]" class="mt-1.5 text-sm font-semibold text-primary">{{ form.errors[field.key] }}</p>

                <template v-if="availableNotes.length">
                    <button
                        type="button"
                        class="mt-2 inline-flex items-center gap-1.5 rounded-full bg-surface-2 px-3 py-1.5 text-xs font-extrabold text-primary transition active:scale-95"
                        @click="pickerFor = pickerFor === field.key ? null : field.key"
                    >
                        <NotebookPen :size="14" /> Beillesztés a jegyzeteimből ({{ availableNotes.length }})
                    </button>

                    <ul v-if="pickerFor === field.key" class="mt-2 flex flex-col gap-1.5">
                        <li v-for="note in availableNotes" :key="note.id">
                            <button
                                type="button"
                                class="w-full rounded-2xl border border-primary/30 bg-primary/5 px-3 py-2 text-left text-sm transition active:scale-[.98]"
                                @click="pull(field, note)"
                            >
                                {{ note.body }}
                            </button>
                        </li>
                    </ul>
                </template>
            </div>

            <button type="submit" class="btn-primary" :disabled="form.processing || !form.vibe">
                {{ submitted ? 'Mentés' : 'Kész, mehet 💗' }}
            </button>

            <p v-if="!submitted" class="text-center text-xs text-ink-soft">
                <template v-if="saveState === 'saving'">Piszkozat mentése…</template>
                <template v-else-if="saveState === 'saved'">Piszkozat elmentve ✓ Nyugodtan folytathatod később.</template>
                <template v-else>Bármikor bezárhatod, a piszkozat megmarad.</template>
            </p>
        </form>
    </BottomSheet>
</template>
