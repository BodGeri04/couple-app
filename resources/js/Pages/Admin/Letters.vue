<script setup>
import { computed, onBeforeUnmount, ref } from 'vue';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { Eye, ImagePlus, Mail, MailOpen, Pencil, Plus, Send, Trash2, X } from 'lucide-vue-next';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import LoveLetterViewer from '@/Components/LoveLetterViewer.vue';
import InputError from '@/Components/InputError.vue';
import { resizeImage } from '@/lib/image';
import AdminTabs from './Partials/AdminTabs.vue';

defineOptions({ layout: AuthenticatedLayout });

const props = defineProps({
    letters: Array,
    recipients: Array,
    defaultRecipientId: Number,
    maxPhotos: { type: Number, default: 6 },
});

const pad = (n) => String(n).padStart(2, '0');
const toLocalInput = (date) =>
    `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}T${pad(date.getHours())}:${pad(date.getMinutes())}`;

const tomorrowMorning = () => {
    const date = new Date();
    date.setDate(date.getDate() + 1);
    date.setHours(8, 0, 0, 0);
    return toLocalInput(date);
};

const editing = ref(null); // null | 'new' | letter id
const existing = ref([]); // photos already stored on the letter being edited
const added = ref([]); // [{ key, file, url }] newly picked photos
const busy = ref(false);
const preview = ref(null);

const form = useForm({
    title: '',
    body: '',
    recipient_id: props.defaultRecipientId ?? props.recipients[0]?.id ?? '',
    scheduled_at: tomorrowMorning(),
    photos: [],
    remove_photos: [],
});

const keptPhotos = computed(() => existing.value.filter((photo) => !form.remove_photos.includes(photo.id)));
const photoCount = computed(() => keptPhotos.value.length + added.value.length);
const photoError = computed(() => form.errors.photos ?? Object.entries(form.errors).find(([key]) => key.startsWith('photos.'))?.[1]);

const releaseUrls = () => added.value.forEach((item) => URL.revokeObjectURL(item.url));
onBeforeUnmount(releaseUrls);

const close = () => {
    releaseUrls();
    added.value = [];
    existing.value = [];
    editing.value = null;
    form.reset();
    form.clearErrors();
};

const startNew = () => {
    close();
    form.defaults({
        title: '',
        body: '',
        recipient_id: props.defaultRecipientId ?? props.recipients[0]?.id ?? '',
        scheduled_at: tomorrowMorning(),
        photos: [],
        remove_photos: [],
    }).reset();
    editing.value = 'new';
};

const startEdit = (letter) => {
    close();
    form.defaults({
        title: letter.title,
        body: letter.body,
        recipient_id: letter.recipient_id,
        scheduled_at: letter.scheduled_at,
        photos: [],
        remove_photos: [],
    }).reset();
    existing.value = letter.photos;
    editing.value = letter.id;
    window.scrollTo({ top: 0, behavior: 'smooth' });
};

const pickPhotos = async (event) => {
    const files = [...event.target.files];
    event.target.value = '';

    const room = props.maxPhotos - photoCount.value;
    busy.value = true;

    try {
        for (const file of files.slice(0, Math.max(0, room))) {
            const resized = await resizeImage(file, 1800, 0.85);
            added.value.push({ key: crypto.randomUUID?.() ?? `${Date.now()}-${Math.random()}`, file: resized, url: URL.createObjectURL(resized) });
        }
    } catch (error) {
        form.setError('photos', error.message);
    } finally {
        busy.value = false;
    }
};

const dropNew = (item) => {
    URL.revokeObjectURL(item.url);
    added.value = added.value.filter((entry) => entry !== item);
};

const toggleExisting = (photo) => {
    form.remove_photos = form.remove_photos.includes(photo.id)
        ? form.remove_photos.filter((id) => id !== photo.id)
        : [...form.remove_photos, photo.id];
};

const save = () => {
    const isNew = editing.value === 'new';
    const url = isNew ? route('admin.letters.store') : route('admin.letters.update', editing.value);

    form.transform((data) => ({
        ...data,
        photos: added.value.map((item) => item.file),
        ...(isNew ? {} : { _method: 'patch' }), // PHP cannot read a multipart PATCH
    })).post(url, { forceFormData: true, preserveScroll: true, onSuccess: close });
};

const remove = (letter) => {
    if (!confirm('Biztosan törlöd ezt a levelet? Ez nem vonható vissza.')) return;

    router.delete(route('admin.letters.destroy', letter.id), {
        preserveScroll: true,
        onSuccess: () => editing.value === letter.id && close(),
    });
};

const recipientName = computed(() => props.recipients.find((r) => r.id === Number(form.recipient_id))?.name ?? '');

const page = usePage();

const openPreview = () => {
    preview.value = {
        id: 0,
        title: form.title || 'Cím nélkül',
        from: page.props.auth.user?.name,
        body: form.body,
        scheduled_at: form.scheduled_at ? new Date(form.scheduled_at).toISOString() : null,
        photos: [...keptPhotos.value, ...added.value.map((item, index) => ({ id: `new-${index}`, url: item.url }))],
    };
};

const statusLabel = { scheduled: 'Ütemezve', arrived: 'Megérkezett', opened: 'Elolvasva' };
const statusClass = {
    scheduled: 'bg-accent/20 text-accent',
    arrived: 'bg-primary/15 text-primary',
    opened: 'bg-surface-2 text-ink-soft',
};

const when = (iso) =>
    new Date(iso).toLocaleString('hu-HU', { year: 'numeric', month: 'long', day: 'numeric', hour: '2-digit', minute: '2-digit' });
</script>

<template>
    <div class="space-y-5">
        <Head title="Levelek" />

        <div class="flex items-start justify-between gap-3">
            <div>
                <h1 class="text-2xl font-extrabold tracking-tight">Levelek</h1>
                <p class="text-sm text-ink-soft">
                    A kiválasztott időpontban a címzett értesítést kap, és egy boríték jelenik meg a képernyőjén.
                </p>
            </div>
            <button v-if="!editing" type="button" class="icon-btn !bg-primary !text-white" aria-label="Új levél" @click="startNew">
                <Plus :size="20" />
            </button>
        </div>

        <AdminTabs />

        <form v-if="editing" class="card space-y-4 p-5" @submit.prevent="save">
            <div class="flex items-center justify-between">
                <h2 class="text-lg font-extrabold">{{ editing === 'new' ? 'Új levél' : 'Levél szerkesztése' }}</h2>
                <button type="button" class="icon-btn" aria-label="Mégse" @click="close"><X :size="18" /></button>
            </div>

            <div>
                <label for="letter-title" class="mb-1 block text-sm font-bold">Cím</label>
                <input id="letter-title" v-model="form.title" type="text" maxlength="120" class="field" placeholder="Pl. Boldog évforduló, szerelmem" />
                <InputError :message="form.errors.title" class="mt-1" />
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label for="letter-recipient" class="mb-1 block text-sm font-bold">Kinek</label>
                    <select id="letter-recipient" v-model="form.recipient_id" class="field">
                        <option v-for="user in recipients" :key="user.id" :value="user.id">{{ user.name }}</option>
                    </select>
                    <InputError :message="form.errors.recipient_id" class="mt-1" />
                </div>
                <div>
                    <label for="letter-when" class="mb-1 block text-sm font-bold">Mikor érkezzen meg</label>
                    <input id="letter-when" v-model="form.scheduled_at" type="datetime-local" class="field" />
                    <InputError :message="form.errors.scheduled_at" class="mt-1" />
                </div>
            </div>

            <div>
                <label for="letter-body" class="mb-1 block text-sm font-bold">A levél</label>
                <textarea
                    id="letter-body"
                    v-model="form.body"
                    rows="12"
                    maxlength="20000"
                    class="field font-serif leading-7"
                    placeholder="Írd le, mit jelent neked, és miért vagy hálás…"
                ></textarea>
                <InputError :message="form.errors.body" class="mt-1" />
            </div>

            <div>
                <div class="mb-2 flex items-center justify-between">
                    <span class="text-sm font-bold">Fényképek <span class="font-normal text-ink-soft">({{ photoCount }}/{{ maxPhotos }})</span></span>
                    <label
                        class="inline-flex cursor-pointer items-center gap-1.5 rounded-full bg-surface-2 px-3.5 py-2 text-sm font-extrabold text-primary transition active:scale-95"
                        :class="{ 'pointer-events-none opacity-50': photoCount >= maxPhotos || busy }"
                    >
                        <ImagePlus :size="16" />
                        {{ busy ? 'Feldolgozás…' : 'Hozzáadás' }}
                        <input type="file" accept="image/jpeg,image/png,image/webp" multiple class="sr-only" @change="pickPhotos" />
                    </label>
                </div>

                <ul v-if="existing.length || added.length" class="grid grid-cols-3 gap-2">
                    <li v-for="photo in existing" :key="photo.id" class="relative aspect-square overflow-hidden rounded-2xl bg-surface-2">
                        <img :src="photo.url" alt="" class="h-full w-full object-cover" :class="{ 'opacity-30': form.remove_photos.includes(photo.id) }" />
                        <button
                            type="button"
                            class="absolute right-1.5 top-1.5 grid h-8 w-8 place-items-center rounded-full bg-ink/80 text-canvas"
                            :aria-label="form.remove_photos.includes(photo.id) ? 'Mégis marad' : 'Eltávolítás'"
                            @click="toggleExisting(photo)"
                        >
                            <Plus v-if="form.remove_photos.includes(photo.id)" :size="16" class="rotate-45" />
                            <X v-else :size="16" />
                        </button>
                    </li>
                    <li v-for="item in added" :key="item.key" class="relative aspect-square overflow-hidden rounded-2xl bg-surface-2">
                        <img :src="item.url" alt="" class="h-full w-full object-cover" />
                        <button
                            type="button"
                            class="absolute right-1.5 top-1.5 grid h-8 w-8 place-items-center rounded-full bg-ink/80 text-canvas"
                            aria-label="Eltávolítás"
                            @click="dropNew(item)"
                        >
                            <X :size="16" />
                        </button>
                    </li>
                </ul>
                <p v-else class="text-sm text-ink-soft">Nem kötelező. A képek titkosítva tárolódnak.</p>
                <InputError :message="photoError" class="mt-1" />
            </div>

            <div class="flex flex-col gap-2 sm:flex-row">
                <button type="submit" class="btn-primary" :disabled="form.processing || busy">
                    <Send :size="18" />
                    {{ editing === 'new' ? `Ütemezés${recipientName ? ` – ${recipientName}` : ''}` : 'Mentés' }}
                </button>
                <button
                    type="button"
                    class="inline-flex w-full items-center justify-center gap-2 rounded-2xl border border-line bg-surface px-5 py-3.5 text-base font-extrabold text-ink transition active:scale-[.97] sm:w-auto"
                    @click="openPreview"
                >
                    <Eye :size="18" />
                    Előnézet
                </button>
            </div>
        </form>

        <div v-if="!letters.length && !editing" class="card p-8 text-center">
            <div class="text-5xl">💌</div>
            <h2 class="mt-3 text-lg font-extrabold">Még nincs levél</h2>
            <p class="mt-1 text-sm text-ink-soft">Írj egyet egy különleges napra, és meglepi a párodat.</p>
            <button type="button" class="btn-primary mt-4" @click="startNew"><Plus :size="18" /> Új levél</button>
        </div>

        <ul class="space-y-3">
            <li v-for="letter in letters" :key="letter.id" class="card flex items-center gap-3 p-4" :class="{ 'border-primary/50': editing === letter.id }">
                <div class="grid h-11 w-11 shrink-0 place-items-center rounded-2xl bg-surface-2 text-primary">
                    <MailOpen v-if="letter.status === 'opened'" :size="22" />
                    <Mail v-else :size="22" />
                </div>
                <div class="min-w-0 flex-1">
                    <div class="truncate font-extrabold">{{ letter.title }}</div>
                    <div class="truncate text-sm text-ink-soft">{{ letter.recipient }} · {{ when(letter.scheduled_iso) }}</div>
                    <span class="mt-1 inline-block rounded-full px-2.5 py-0.5 text-xs font-extrabold" :class="statusClass[letter.status]">
                        {{ statusLabel[letter.status] }}
                    </span>
                </div>
                <button type="button" class="icon-btn" aria-label="Szerkesztés" @click="startEdit(letter)"><Pencil :size="18" /></button>
                <button type="button" class="icon-btn" aria-label="Törlés" @click="remove(letter)"><Trash2 :size="18" /></button>
            </li>
        </ul>

        <LoveLetterViewer v-if="preview" :letter="preview" @close="preview = null" />
    </div>
</template>
