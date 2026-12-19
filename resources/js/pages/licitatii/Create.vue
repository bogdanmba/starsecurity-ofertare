<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/AppLayout.vue';
import { Head, useForm } from '@inertiajs/vue3';
import { LoaderCircle, Upload } from 'lucide-vue-next';
import { computed } from 'vue';

interface DinRadar {
    id: number;
    titlu: string;
    url: string;
    localizare: string | null;
    documente: string[];
}
const props = defineProps<{ seturi: { id: number; nume: string }[]; radar: DinRadar | null }>();

const form = useForm<{ titlu: string; template_set_id: number | null; fisiere: File[]; radar_id: number | null }>({
    titlu: props.radar ? [props.radar.titlu, props.radar.localizare].filter(Boolean).join(' – ') : '',
    radar_id: props.radar?.id ?? null,
    template_set_id: props.seturi[0]?.id ?? null,
    fisiere: [],
});

function alege(e: Event) {
    form.fisiere = Array.from((e.target as HTMLInputElement).files ?? []);
}
function trimite() {
    form.post(route('licitatii.store'), { forceFormData: true });
}
// toate erorile pe fișiere (fisiere, fisiere.0, fisiere.1…), cu numele fișierului
const eroriFisiere = computed(() =>
    Object.entries(form.errors)
        .filter(([k]) => k.startsWith('fisiere'))
        .map(([, m]) => m),
);
</script>

<template>
    <Head title="Licitație nouă" />
    <AppLayout
        :breadcrumbs="[
            { title: 'Licitații', href: '/licitatii' },
            { title: 'Licitație nouă', href: '/licitatii/noua' },
        ]"
    >
        <form class="flex max-w-2xl flex-col gap-6 p-4" @submit.prevent="trimite">
            <h1 class="text-xl font-semibold">Licitație nouă</h1>

            <div v-if="radar" class="rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm dark:border-amber-700 dark:bg-amber-950/40">
                <p class="font-medium">
                    Din Radar: {{ radar.titlu }}<span v-if="radar.localizare"> ({{ radar.localizare }})</span>
                </p>
                <p class="mt-1 text-muted-foreground">
                    Descarcă documentația de pe
                    <a :href="radar.url" target="_blank" rel="noopener" class="font-medium underline">pagina anunțului</a>
                    sau din SEAP și încarc-o mai jos. Licitația rămâne legată de anunțul din Radar.
                </p>
                <ul v-if="radar.documente.length" class="mt-2 list-inside list-disc text-muted-foreground">
                    <li v-for="d in radar.documente" :key="d">{{ d }}</li>
                </ul>
            </div>

            <div class="grid gap-2">
                <Label for="fisiere">Documentația licitației</Label>
                <label
                    for="fisiere"
                    class="flex cursor-pointer flex-col items-center gap-2 rounded-xl border-2 border-dashed p-8 text-center hover:bg-muted/30"
                >
                    <Upload class="size-6 text-muted-foreground" />
                    <span class="font-medium">Alege fișierele</span>
                    <span class="text-sm text-muted-foreground"
                        >Caiet de sarcini, fișa de date, anunțul, clarificările, modelul de contract. PDF, DOC/DOCX sau o arhivă ZIP, max. 50 MB
                        fiecare.</span
                    >
                </label>
                <input id="fisiere" type="file" multiple class="sr-only" accept=".pdf,.doc,.docx,.odt,.rtf,.zip" @change="alege" />
                <ul v-if="form.fisiere.length" class="text-sm">
                    <li v-for="f in form.fisiere" :key="f.name">• {{ f.name }} ({{ (f.size / 1024 / 1024).toFixed(1) }} MB)</li>
                </ul>
                <InputError v-for="(m, k) in eroriFisiere" :key="k" :message="m" />
            </div>

            <div class="grid gap-2">
                <Label for="set">Tipul ofertei (setul de șabloane)</Label>
                <select id="set" v-model="form.template_set_id" class="h-9 rounded-md border bg-transparent px-3 text-sm">
                    <option v-for="s in seturi" :key="s.id" :value="s.id">{{ s.nume }}</option>
                </select>
            </div>

            <div class="grid gap-2">
                <Label for="titlu">Denumire internă (opțional)</Label>
                <Input id="titlu" v-model="form.titlu" placeholder="Se completează automat cu obiectul contractului" />
            </div>

            <div class="flex items-center gap-3">
                <Button type="submit" :disabled="form.processing || !form.fisiere.length">
                    <LoaderCircle v-if="form.processing" class="size-4 animate-spin" /> Încarcă și extrage datele
                </Button>
                <span class="text-sm text-muted-foreground"
                    >Platforma citește documentele și completează fișa procedurii: de la câteva secunde la 1–2 minute (mai mult pentru PDF-uri
                    scanate). Nu închide pagina.</span
                >
            </div>
        </form>
    </AppLayout>
</template>
