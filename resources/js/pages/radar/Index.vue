<script setup lang="ts">
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/AppLayout.vue';
import { lei } from '@/lib/http';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import {
    ArrowDown,
    ArrowUp,
    ArrowUpDown,
    BellRing,
    ExternalLink,
    EyeOff,
    FileText,
    Filter,
    LoaderCircle,
    RefreshCw,
    Star,
    Undo2,
} from 'lucide-vue-next';
import { computed, ref } from 'vue';

interface Rand {
    id: number;
    titlu: string;
    url: string;
    tip_procedura: string | null;
    localizare: string | null;
    valoare: number | null;
    moneda: string | null;
    publicat: string | null;
    termen: string | null;
    zile_ramase: number | null;
    expirata: boolean;
    domeniu: string | null;
    documente: string[];
    status: 'noua' | 'urmarita' | 'ignorata' | 'preluata';
    status_eticheta: string;
    motiv_ignorare: string | null;
    noua: boolean;
    tender_id: number | null;
    gasita: string | null;
}
interface Verificare {
    cand: string;
    in_curs: boolean;
    gasite: number;
    noi: number;
    ignorate_automat: number;
    eroare: string | null;
    automat: boolean;
}

const props = defineProps<{
    licitatii: Rand[];
    vedere: string;
    vederi: Record<string, string>;
    filtre: {
        domeniu: string | null;
        cauta: string | null;
        valoare_min: number | null;
        valoare_max: number | null;
        fara_valoare: boolean;
        sortare: 'valoare_asc' | 'valoare_desc' | null;
    };
    domenii: string[];
    numar_noi: number;
    ultima_verificare: Verificare | null;
    ora_verificare: string;
    activ: boolean;
}>();
const page = usePage<{ flash: { success?: string } }>();

const cauta = ref(props.filtre.cauta ?? '');
const domeniu = ref(props.filtre.domeniu ?? '');
const valoareMin = ref<number | ''>(props.filtre.valoare_min ?? '');
const valoareMax = ref<number | ''>(props.filtre.valoare_max ?? '');
const faraValoare = ref(props.filtre.fara_valoare);
const areFiltruValoare = () => valoareMin.value !== '' || valoareMax.value !== '';
const filtruValoareActiv = computed(() => props.filtre.valoare_min !== null || props.filtre.valoare_max !== null);
const panouValoare = ref(false);
const sortare = ref(props.filtre.sortare);
function stergeValoare() {
    valoareMin.value = '';
    valoareMax.value = '';
    faraValoare.value = true;
    panouValoare.value = false;
    filtreaza();
}
function aplicaValoare() {
    panouValoare.value = false;
    filtreaza();
}
// un clic: descrescător (cele mai mari întâi), al doilea: crescător, al treilea: înapoi la ordinea după termen
function schimbaSortarea() {
    sortare.value = sortare.value === null ? 'valoare_desc' : sortare.value === 'valoare_desc' ? 'valoare_asc' : null;
    filtreaza();
}
const verificaInCurs = ref(false);

function filtreaza(vedere = props.vedere) {
    router.get(
        route('radar.index'),
        {
            vedere,
            domeniu: domeniu.value || undefined,
            cauta: cauta.value || undefined,
            valoare_min: valoareMin.value === '' ? undefined : valoareMin.value,
            valoare_max: valoareMax.value === '' ? undefined : valoareMax.value,
            fara_valoare: areFiltruValoare() && !faraValoare.value ? 0 : undefined,
            sortare: sortare.value ?? undefined,
        },
        { preserveState: true, preserveScroll: true },
    );
}
function seteaza(r: Rand, status: Rand['status']) {
    router.put(route('radar.update', r.id), { status }, { preserveScroll: true });
}
function verifica() {
    verificaInCurs.value = true;
    router.post(route('radar.verifica'), {}, { preserveScroll: true, onFinish: () => (verificaInCurs.value = false) });
}

const termenClasa = (r: Rand) =>
    r.expirata
        ? 'text-muted-foreground line-through'
        : r.zile_ramase !== null && r.zile_ramase <= 2
          ? 'font-semibold text-red-700 dark:text-red-400'
          : r.zile_ramase !== null && r.zile_ramase <= 7
            ? 'text-amber-700 dark:text-amber-400'
            : '';
const zileText = (r: Rand) =>
    r.expirata ? 'expirată' : r.zile_ramase === null ? '' : r.zile_ramase === 0 ? 'azi' : r.zile_ramase === 1 ? 'mâine' : `în ${r.zile_ramase} zile`;
</script>

<template>
    <Head title="Radar licitații" />
    <AppLayout :breadcrumbs="[{ title: 'Radar licitații', href: '/radar' }]">
        <div class="flex flex-col gap-4 p-4">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h1 class="text-xl font-semibold">Radar licitații</h1>
                    <p class="text-sm text-muted-foreground">
                        Licitațiile active de pe licitatiipublice.ro din domeniile urmărite ({{ domenii.join(', ') || 'niciun domeniu setat' }}).
                        <template v-if="activ">Se verifică automat în fiecare zi la {{ ora_verificare }}.</template>
                        <template v-else>Verificarea automată e oprită.</template>
                        Domeniile și cuvintele excluse se schimbă din <Link :href="route('configurare.setari')" class="underline">Setări</Link>.
                    </p>
                </div>
                <Button :disabled="verificaInCurs || ultima_verificare?.in_curs" @click="verifica">
                    <LoaderCircle v-if="verificaInCurs || ultima_verificare?.in_curs" class="size-4 animate-spin" />
                    <RefreshCw v-else class="size-4" /> Verifică acum
                </Button>
            </div>

            <div v-if="page.props.flash?.success" class="rounded-lg border border-green-200 bg-green-50 p-3 text-sm text-green-900">
                {{ page.props.flash.success }}
            </div>

            <div
                v-if="numar_noi"
                class="flex items-center gap-3 rounded-xl border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900 dark:border-amber-700 dark:bg-amber-950/40 dark:text-amber-200"
            >
                <BellRing class="size-5 shrink-0" />
                <span
                    ><b>{{ numar_noi === 1 ? 'O licitație nouă' : `${numar_noi} licitații noi` }}</b> de la ultima vizită. Sunt marcate „Nou” în
                    listă.</span
                >
            </div>

            <div class="text-sm text-muted-foreground">
                <template v-if="ultima_verificare">
                    Ultima verificare: {{ ultima_verificare.cand }} ({{ ultima_verificare.automat ? 'automată' : 'pornită manual' }})
                    <template v-if="ultima_verificare.in_curs"> – în curs…</template>
                    <template v-else>
                        – {{ ultima_verificare.gasite }} anunțuri active, {{ ultima_verificare.noi }} noi<template
                            v-if="ultima_verificare.ignorate_automat"
                            >, {{ ultima_verificare.ignorate_automat }} ignorate automat</template
                        >.</template
                    >
                </template>
                <template v-else>Nicio verificare încă. Apasă „Verifică acum”.</template>
                <div v-if="ultima_verificare?.eroare" class="mt-2 whitespace-pre-line rounded-lg border border-red-200 bg-red-50 p-2 text-red-800">
                    Verificarea a avut erori: {{ ultima_verificare.eroare }}
                </div>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <div class="flex flex-wrap gap-1 rounded-lg border p-1">
                    <button
                        v-for="(et, cheie) in vederi"
                        :key="cheie"
                        type="button"
                        class="rounded-md px-3 py-1 text-sm"
                        :class="vedere === cheie ? 'bg-primary text-primary-foreground' : 'hover:bg-muted'"
                        @click="filtreaza(cheie as string)"
                    >
                        {{ et }}
                    </button>
                </div>
                <select v-model="domeniu" class="h-9 rounded-md border bg-transparent px-3 text-sm" @change="filtreaza()">
                    <option value="">Toate domeniile</option>
                    <option v-for="d in domenii" :key="d" :value="d">{{ d }}</option>
                </select>
                <form class="flex gap-2" @submit.prevent="filtreaza()">
                    <Input v-model="cauta" placeholder="Caută în titlu sau județ" class="w-60" />
                </form>
            </div>

            <div v-if="!licitatii.length && !filtruValoareActiv" class="rounded-xl border p-8 text-center text-muted-foreground">
                Nicio licitație în această listă.
            </div>

            <div v-else class="rounded-xl border" :class="panouValoare ? 'overflow-visible' : 'overflow-x-auto'">
                <table class="w-full text-sm">
                    <thead class="bg-muted/50 text-left">
                        <tr>
                            <th class="p-3">Termen limită</th>
                            <th class="p-3">Obiect</th>
                            <th class="p-3">Județ</th>
                            <th class="relative p-3 text-right">
                                <div class="flex items-center justify-end gap-1">
                                    <button
                                        type="button"
                                        class="inline-flex items-center gap-1 rounded px-1 hover:bg-muted"
                                        :title="
                                            sortare === 'valoare_desc'
                                                ? 'Sortat descrescător – clic pentru crescător'
                                                : sortare === 'valoare_asc'
                                                  ? 'Sortat crescător – clic pentru ordinea după termen'
                                                  : 'Sortează după valoare'
                                        "
                                        @click="schimbaSortarea"
                                    >
                                        Valoare estimată
                                        <ArrowDown v-if="sortare === 'valoare_desc'" class="size-4 text-primary" />
                                        <ArrowUp v-else-if="sortare === 'valoare_asc'" class="size-4 text-primary" />
                                        <ArrowUpDown v-else class="size-4 text-muted-foreground" />
                                    </button>
                                    <button
                                        type="button"
                                        class="rounded p-1 hover:bg-muted"
                                        :class="filtruValoareActiv ? 'text-primary' : 'text-muted-foreground'"
                                        title="Filtrează după valoare"
                                        @click="panouValoare = !panouValoare"
                                    >
                                        <Filter class="size-4" :class="{ 'fill-current': filtruValoareActiv }" />
                                    </button>
                                </div>
                                <form
                                    v-if="panouValoare"
                                    class="absolute right-0 top-full z-20 mt-1 flex w-64 flex-col gap-2 rounded-lg border bg-background p-3 text-left font-normal shadow-lg"
                                    @submit.prevent="aplicaValoare"
                                >
                                    <span class="text-xs text-muted-foreground">Valoare estimată (lei)</span>
                                    <Input v-model.number="valoareMin" type="number" min="0" step="1000" placeholder="de la" />
                                    <Input v-model.number="valoareMax" type="number" min="0" step="1000" placeholder="până la" />
                                    <label class="flex items-center gap-2 text-sm"
                                        ><input v-model="faraValoare" type="checkbox" /> și cele fără valoare publicată</label
                                    >
                                    <div class="flex justify-between">
                                        <button type="button" class="text-sm text-muted-foreground underline" @click="stergeValoare">
                                            Șterge filtrul
                                        </button>
                                        <Button type="submit" size="sm">Aplică</Button>
                                    </div>
                                </form>
                            </th>
                            <th class="p-3">Procedură</th>
                            <th class="p-3">Documentație</th>
                            <th class="p-3">Publicat</th>
                            <th class="p-3 text-right">Acțiuni</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-if="!licitatii.length">
                            <td colspan="8" class="p-8 text-center text-muted-foreground">Nicio licitație în intervalul de valoare ales.</td>
                        </tr>
                        <tr
                            v-for="r in licitatii"
                            :key="r.id"
                            class="border-t align-top hover:bg-muted/30"
                            :class="{ 'bg-amber-50/60 dark:bg-amber-950/20': r.noua }"
                        >
                            <td class="whitespace-nowrap p-3" :class="termenClasa(r)">
                                {{ r.termen ?? '—' }}
                                <div class="text-xs">{{ zileText(r) }}</div>
                            </td>
                            <td class="p-3">
                                <a :href="r.url" target="_blank" rel="noopener" class="inline-flex items-center gap-1 font-medium hover:underline">
                                    {{ r.titlu }} <ExternalLink class="size-3 text-muted-foreground" />
                                </a>
                                <span v-if="r.noua" class="ml-2 rounded-full bg-red-600 px-1.5 py-0.5 text-xs font-semibold text-white">Nou</span>
                                <span v-if="r.status === 'urmarita'" class="ml-2 rounded-full bg-blue-100 px-1.5 py-0.5 text-xs text-blue-800"
                                    >Urmărită</span
                                >
                                <div class="text-xs text-muted-foreground">
                                    {{ r.domeniu }}<template v-if="r.gasita"> · găsită pe {{ r.gasita }}</template>
                                    <template v-if="r.motiv_ignorare"> · {{ r.motiv_ignorare }}</template>
                                </div>
                            </td>
                            <td class="p-3">{{ r.localizare ?? '—' }}</td>
                            <td class="whitespace-nowrap p-3 text-right tabular-nums">
                                <template v-if="r.valoare !== null">{{ lei(r.valoare, 0) }} {{ r.moneda === 'RON' ? 'lei' : r.moneda }}</template>
                                <span v-else class="text-muted-foreground">nepublicată</span>
                            </td>
                            <td class="p-3">{{ r.tip_procedura ?? '—' }}</td>
                            <td class="p-3">
                                <details v-if="r.documente.length">
                                    <summary class="cursor-pointer whitespace-nowrap text-muted-foreground">
                                        <FileText class="inline size-3" />
                                        {{ r.documente.length === 1 ? '1 fișier' : `${r.documente.length} fișiere` }}
                                    </summary>
                                    <ul class="mt-1 max-w-xs text-xs">
                                        <li v-for="d in r.documente" :key="d" class="truncate" :title="d">{{ d }}</li>
                                    </ul>
                                </details>
                                <span v-else class="text-muted-foreground">—</span>
                            </td>
                            <td class="whitespace-nowrap p-3 text-muted-foreground">{{ r.publicat ?? '—' }}</td>
                            <td class="p-3">
                                <div class="flex justify-end gap-1">
                                    <Link
                                        v-if="r.tender_id"
                                        :href="route('licitatii.show', r.tender_id)"
                                        class="whitespace-nowrap rounded-md border px-2 py-1 text-xs hover:bg-muted"
                                        >Deschide oferta</Link
                                    >
                                    <template v-else-if="r.status !== 'ignorata'">
                                        <Button
                                            v-if="r.status !== 'urmarita'"
                                            variant="ghost"
                                            size="sm"
                                            title="Urmăresc"
                                            @click="seteaza(r, 'urmarita')"
                                            ><Star class="size-4"
                                        /></Button>
                                        <Button v-else variant="ghost" size="sm" title="Nu mai urmăresc" @click="seteaza(r, 'noua')"
                                            ><Star class="size-4 fill-current text-amber-500"
                                        /></Button>
                                        <Button variant="ghost" size="sm" title="Ignoră" @click="seteaza(r, 'ignorata')"
                                            ><EyeOff class="size-4"
                                        /></Button>
                                        <Button
                                            v-if="!r.expirata"
                                            size="sm"
                                            variant="outline"
                                            class="whitespace-nowrap"
                                            @click="router.post(route('radar.preia', r.id))"
                                            >Preia în ofertare</Button
                                        >
                                    </template>
                                    <Button v-else variant="ghost" size="sm" title="Readu în listă" @click="seteaza(r, 'noua')"
                                        ><Undo2 class="size-4" /> Readu</Button
                                    >
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <p class="text-xs text-muted-foreground">
                Fără cont pe licitatiipublice.ro, site-ul arată titlul trunchiat și ascunde autoritatea contractantă. Pentru detalii complete,
                deschide anunțul sau caută procedura în SEAP.
            </p>
        </div>
    </AppLayout>
</template>
