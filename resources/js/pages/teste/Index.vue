<script setup lang="ts">
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/AppLayout.vue';
import { postJson } from '@/lib/http';
import { Head, Link, router } from '@inertiajs/vue3';
import { FlaskConical, Loader2, Play } from 'lucide-vue-next';
import { computed, reactive, ref } from 'vue';

interface Set {
    cheie: string;
    sursa: string;
    descriere: string;
    campuri: number;
    fisiere: number;
    licitatie: { id: number; status: string; corecte: number; total: number } | null;
}
const props = defineProps<{ seturi: Set[]; directoare: Record<string, string>; ocr: boolean }>();

// rezultatele importului din această sesiune (peste cele venite de la server)
const rezultat = reactive<Record<string, { id: number; corecte: number; total: number; eroare?: string | null } | { eroare: string }>>({});
const inLucru = ref<string | null>(null);
const mesaj = ref('');
const lot = ref({ nr: 0, total: 0 });
const pauza = (ms: number) => new Promise((r) => setTimeout(r, ms));
interface Stare {
    id: number;
    gata: boolean;
    etapa_lucru: string | null;
    eroare: string | null;
    corecte: number;
    total: number;
}
const coada = ref<string[]>([]);

const randuri = computed(() =>
    props.seturi.map((s) => {
        const r = rezultat[s.cheie];
        return { ...s, scor: r && 'id' in r ? r : s.licitatie, eroare: r && 'eroare' in r ? r.eroare : null };
    }),
);
const total = computed(() => {
    const cu = randuri.value.filter((r) => r.scor);
    return { corecte: cu.reduce((a, r) => a + r.scor!.corecte, 0), campuri: cu.reduce((a, r) => a + r.scor!.total, 0), seturi: cu.length };
});

async function importa(chei: string[]) {
    coada.value = [...chei];
    lot.value = { nr: 0, total: chei.length };
    while (coada.value.length) {
        const cheie = coada.value.shift()!;
        lot.value.nr++;
        inLucru.value = cheie;
        mesaj.value = 'Copiez documentele setului…';
        try {
            let s = await postJson<Stare>(route('teste.importa'), { cheie }, `Pregătesc setul ${cheie}…`);
            // extragerea rulează în fundal: urmărim pasul curent până se termină
            for (let i = 0; !s.gata; i++) {
                mesaj.value = s.etapa_lucru ?? 'Pregătesc citirea documentelor…';
                if (i === 15 && mesaj.value.startsWith('Pregătesc'))
                    mesaj.value += ' (dacă rămâne aici, verifică fereastra „Ofertare - lucrări în fundal”)';
                await pauza(1500);
                s = await fetch(route('teste.stare', s.id), { headers: { Accept: 'application/json' } }).then((r) => r.json());
            }
            rezultat[cheie] = s.eroare ? { eroare: s.eroare } : s;
        } catch (e) {
            rezultat[cheie] = { eroare: e instanceof Error ? e.message : String(e) };
        }
    }
    inLucru.value = null;
    mesaj.value = '';
    router.reload({ only: ['seturi'] });
}
const surse = computed(() => [...new Set(props.seturi.map((s) => s.sursa))]);
</script>

<template>
    <Head title="Teste extragere" />
    <AppLayout :breadcrumbs="[{ title: 'Teste extragere', href: '/teste' }]">
        <div class="flex flex-col gap-4 p-4">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h1 class="flex items-center gap-2 text-xl font-semibold"><FlaskConical class="size-5" /> Teste extragere</h1>
                <div class="flex gap-2">
                    <Button
                        v-for="s in surse"
                        :key="s"
                        variant="outline"
                        :disabled="!!inLucru"
                        @click="importa(seturi.filter((x) => x.sursa === s).map((x) => x.cheie))"
                    >
                        <Play class="size-4" /> Importă toate „{{ s }}”
                    </Button>
                    <Button :disabled="!!inLucru || !seturi.length" @click="importa(seturi.map((x) => x.cheie))"
                        ><Play class="size-4" /> Importă toate</Button
                    >
                </div>
            </div>

            <p class="text-sm text-muted-foreground">
                Fiecare set e documentația unei licitații și un <code>asteptat.json</code> cu valorile corecte, verificate de om. Importul creează o
                licitație obișnuită (marcată „TEST” în lista Licitații), rulează extragerea și compară câmp cu câmp. Un import repetat înlocuiește
                licitația de test anterioară. Cu OCR, un set scanat durează 1–2 minute; seturile se importă pe rând.
            </p>
            <p v-if="!ocr" class="rounded-lg border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900">
                OCR indisponibil: documentele scanate nu vor fi citite (rulează <code>tools\instaleaza-ocr.bat</code>).
            </p>
            <p v-if="!seturi.length" class="rounded-xl border p-6 text-center text-muted-foreground">
                Niciun set găsit în: <span v-for="(d, k) in directoare" :key="k" class="block font-mono text-xs">{{ k }}: {{ d }}</span>
            </p>

            <div
                v-if="inLucru"
                class="flex items-center gap-3 rounded-xl border border-blue-200 bg-blue-50 p-3 text-sm text-blue-900 dark:border-blue-900 dark:bg-blue-950 dark:text-blue-100"
                role="status"
                aria-live="polite"
            >
                <Loader2 class="size-5 shrink-0 animate-spin" />
                <span class="flex-1"
                    ><b>{{ lot.total > 1 ? `Import ${lot.nr} din ${lot.total}` : 'Import' }}</b> ({{ inLucru
                    }}<template v-if="coada.length">, încă {{ coada.length }} în așteptare</template>): {{ mesaj }}</span
                >
            </div>
            <div v-if="total.seturi" class="rounded-xl border bg-muted/30 p-3 text-sm">
                Total pe {{ total.seturi }} seturi importate: <b>{{ total.corecte }} / {{ total.campuri }}</b> câmpuri corecte ({{
                    Math.round((100 * total.corecte) / Math.max(1, total.campuri))
                }}%).
            </div>

            <div v-if="seturi.length" class="overflow-x-auto rounded-xl border">
                <table class="w-full text-sm">
                    <thead class="bg-muted/50 text-left">
                        <tr>
                            <th class="p-3">Set</th>
                            <th class="p-3">Descriere</th>
                            <th class="p-3 text-right">Fișiere</th>
                            <th class="p-3 text-right">Câmpuri</th>
                            <th class="p-3">Rezultat</th>
                            <th class="p-3"></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="s in randuri" :key="s.cheie" class="border-t align-top">
                            <td class="p-3 font-mono text-xs">{{ s.cheie }}</td>
                            <td class="p-3">{{ s.descriere }}</td>
                            <td class="p-3 text-right tabular-nums">{{ s.fisiere }}</td>
                            <td class="p-3 text-right tabular-nums">{{ s.campuri }}</td>
                            <td class="whitespace-nowrap p-3">
                                <span v-if="inLucru === s.cheie" class="flex max-w-sm items-start gap-1 whitespace-normal text-blue-700"
                                    ><Loader2 class="mt-0.5 size-4 shrink-0 animate-spin" /> {{ mesaj }}</span
                                >
                                <span v-else-if="coada.includes(s.cheie)" class="text-muted-foreground">în așteptare</span>
                                <span v-else-if="s.eroare" class="text-red-700">eroare: {{ s.eroare }}</span>
                                <Link
                                    v-else-if="s.scor"
                                    :href="route('licitatii.show', s.scor.id)"
                                    class="rounded-full px-2 py-0.5 text-xs font-medium hover:underline"
                                    :class="s.scor.corecte === s.scor.total ? 'bg-green-100 text-green-800' : 'bg-violet-100 text-violet-800'"
                                >
                                    {{ s.scor.corecte }}/{{ s.scor.total }} corecte →
                                </Link>
                                <span v-else class="text-muted-foreground">neimportat</span>
                            </td>
                            <td class="p-3 text-right">
                                <Button size="sm" variant="outline" :disabled="!!inLucru" @click="importa([s.cheie])">{{
                                    s.scor ? 'Din nou' : 'Importă'
                                }}</Button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </AppLayout>
</template>
