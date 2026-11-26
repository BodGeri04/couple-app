<script setup>
import { ref } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import { Mail, MailOpen } from 'lucide-vue-next';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import LoveLetterViewer from '@/Components/LoveLetterViewer.vue';

defineOptions({ layout: AuthenticatedLayout });

defineProps({ letters: Array });

const reading = ref(null);
const loadingId = ref(null);

const open = async (letter) => {
    if (loadingId.value) return;
    loadingId.value = letter.id;

    try {
        const { data } = await window.axios.get(route('letters.show', letter.id));
        reading.value = data;
    } finally {
        loadingId.value = null;
    }
};

const close = () => {
    reading.value = null;
    router.reload({ only: ['letters', 'pendingLetter', 'lettersCount'] });
};

const when = (iso) => new Date(iso).toLocaleDateString('hu-HU', { year: 'numeric', month: 'long', day: 'numeric' });
</script>

<template>
    <div class="space-y-5">
        <Head title="Levelek" />

        <div>
            <h1 class="text-2xl font-extrabold tracking-tight">Leveleid</h1>
            <p class="text-sm text-ink-soft">Minden levél, ami eddig megérkezett hozzád. 💌</p>
        </div>

        <div v-if="!letters.length" class="card p-8 text-center">
            <div class="text-5xl">💌</div>
            <h2 class="mt-3 text-lg font-extrabold">Még nem érkezett levél</h2>
            <p class="mt-1 text-sm text-ink-soft">Ha egyszer megérkezik, itt újra elolvashatod.</p>
        </div>

        <ul v-else class="space-y-3">
            <li v-for="letter in letters" :key="letter.id">
                <button
                    type="button"
                    class="card flex w-full items-center gap-4 p-4 text-left transition active:scale-[.98]"
                    :class="{ 'border-primary/50': !letter.opened }"
                    :disabled="loadingId === letter.id"
                    @click="open(letter)"
                >
                    <div class="grid h-12 w-12 shrink-0 place-items-center rounded-2xl bg-surface-2 text-primary">
                        <MailOpen v-if="letter.opened" :size="24" />
                        <Mail v-else :size="24" class="animate-heartbeat" />
                    </div>
                    <div class="min-w-0">
                        <div class="truncate font-extrabold">{{ letter.title }}</div>
                        <div class="text-sm text-ink-soft">{{ letter.from }} · {{ when(letter.scheduled_at) }}</div>
                    </div>
                </button>
            </li>
        </ul>

        <LoveLetterViewer v-if="reading" :letter="reading" @close="close" />
    </div>
</template>
