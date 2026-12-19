<script setup lang="ts">
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/AppLayout.vue';
import { getJson, lei, postJson } from '@/lib/http';
import { cuMesaj } from '@/lib/incarcare';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { AlertTriangle, ArrowRight, CheckCircle2, Download, FileText, LoaderCircle, Plus, RefreshCw, Trash2, XCircle } from 'lucide-vue-next';
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue';

interface Camp {
    value: string | null;
    doc: string | null;
    page: number | null;
    quote: string | null;
    confirmed: boolean;
    editat_manual?: boolean;
}
interface Verificare {
    cod: string;
    nivel: 'blocant' | 'avertisment' | 'ok';
    titlu: string;
    detaliu: string;
}
interface Calcul {
    elemente: { cheie: string; element: string; valoare: number }[];
    cost_minim_legal: number;
    cost_complet: number;
    pret_recomandat: number;
    plafon_orar: number | null;
    pret_unitar?: number;
    profit_efectiv?: number;
    marja_fata_de_plafon?: number | null;
}
interface Licitatie {
    id: number;
    titlu: string;
    status: string;
    status_eticheta: string;
    etapa_lucru: string | null;
    etapa_secunde: number | null;
    eroare: string | null;
    fisa: Record<string, Camp> | null;
    continut: Record<string, any> | null;
    pret: { parametri?: Record<string, number> } | null;
    pret_unitar: string | null;
    verificari: Verificare[] | null;
    are_pachet: boolean;
    pachet_generat_la: string | null;
    aprobat: string | null;
    comentariu_respingere: string | null;
    ai_usage: { input_tokens: number; output_tokens: number; apeluri: number } | null;
    set: string | null;
    fisiere: { id: number; nume: string; pagini: number | null; scanat: boolean; ocr: boolean }[];
    test: {
        set: string;
        corecte: number;
        total: number;
        campuri: Record<string, { asteptat: string | number; gasit: string | null; ok: boolean }>;
    } | null;
}

const props = defineProps<{
    licitatie: Licitatie;
    campuri: Record<string, string>;
    in_documente: string[];
    critice: string[];
    cifre: { plafon_orar: number | null; ore_total: number | null; valoare_estimata: number | null } | null;
    parametri_impliciti: Record<string, number>;
    biblioteca: Record<string, { id: number; titlu: string; text: string }[]>;
}>();

const page = usePage<{ flash: { success?: string } }>();
const L = computed(() => props.licitatie);
const tab = ref<'documente' | 'fisa' | 'continut' | 'pret' | 'pachet'>(props.licitatie.fisa ? 'fisa' : 'documente');

// ---- reîmprospătare cât timp lucrează coada
let timer: ReturnType<typeof setInterval> | null = null;
watch(
    () => L.value.etapa_lucru,
    (e) => {
        if (e && !timer) timer = setInterval(() => router.reload({ only: ['licitatie', 'cifre'] }), 2500);
        if (!e && timer) {
            clearInterval(timer);
            timer = null;
        }
    },
    { immediate: true },
);
onBeforeUnmount(() => timer && clearInterval(timer));

// Cât durează lucrul curent (cronometrul pornește când pagina vede lucrul) și dacă pare blocat
const inceputLucru = ref<number | null>(null);
const acum = ref(Date.now());
const ceas = setInterval(() => (acum.value = Date.now()), 1000);
onBeforeUnmount(() => clearInterval(ceas));
watch(
    () => !!L.value.etapa_lucru,
    (da) => (inceputLucru.value = da ? Date.now() - (L.value.etapa_secunde ?? 0) * 1000 : null),
    { immediate: true },
);
const durataLucru = computed(() => {
    if (inceputLucru.value === null) return '';
    const s = Math.max(0, Math.floor((acum.value - inceputLucru.value) / 1000));
    return s < 60 ? `${s} s` : `${Math.floor(s / 60)} min ${s % 60} s`;
});
// „Pregătesc…” care nu trece mai departe = fereastra de lucru în fundal nu rulează
const pareNepornit = computed(
    () => !!L.value.etapa_lucru?.startsWith('Pregătesc') && inceputLucru.value !== null && acum.value - inceputLucru.value > 20000,
);
const ceDureaza = computed(() => {
    const e = L.value.etapa_lucru ?? '';
    if (e.includes('OCR')) return 'Documentele scanate se citesc pagină cu pagină: aproximativ 3–6 secunde pe pagină.';
    if (e.includes('PDF')) return 'Transformarea în PDF durează de obicei sub un minut.';
    if (/generare|Completez|Verific|Aprobare|ZIP/.test(e)) return 'Generarea durează de obicei 30 de secunde – 2 minute.';
    return 'Citirea durează de la câteva secunde (documente cu text) la câteva minute (documente scanate).';
});

// ---- documente
const fisiereNoi = useForm<{ fisiere: File[] }>({ fisiere: [] });
function adaugaFisiere(e: Event) {
    fisiereNoi.fisiere = Array.from((e.target as HTMLInputElement).files ?? []);
    cuMesaj('Se trimit documentele noi…');
    fisiereNoi.post(route('licitatii.fisiere', L.value.id), { forceFormData: true, preserveScroll: true });
}
const reextrage = () => {
    cuMesaj('Pornesc citirea din nou a documentelor…');
    router.post(route('licitatii.extrage', L.value.id), {}, { preserveScroll: true });
};

// ---- fișa procedurii
const fisaForm = useForm<{ fisa: Record<string, { value: string | null; confirmed: boolean }> }>({ fisa: {} });
function incarcaFisa() {
    const f: Record<string, { value: string | null; confirmed: boolean }> = {};
    for (const k of Object.keys(props.campuri)) {
        const c = props.licitatie.fisa?.[k];
        f[k] = { value: c?.value ?? null, confirmed: c?.confirmed ?? false };
    }
    fisaForm.defaults({ fisa: f });
    fisaForm.reset();
}
watch(() => props.licitatie.fisa, incarcaFisa, { immediate: true });
const neconfirmate = computed(() => props.critice.filter((k) => !fisaForm.fisa[k]?.confirmed));
function confirmaCritice() {
    for (const k of props.critice) if (fisaForm.fisa[k]?.value) fisaForm.fisa[k].confirmed = true;
}
const salveazaFisa = () => fisaForm.put(route('licitatii.fisa', L.value.id), { preserveScroll: true });

// ---- conținut redactat
const listeContinut = ['vulnerabilitati', 'obiective', 'consemne'] as const;
const titluLista: Record<string, string> = {
    vulnerabilitati: 'Puncte vulnerabile (2.2)',
    obiective: 'Obiectivele serviciului (3)',
    consemne: 'Consemnele posturilor (4.2)',
};
// secțiune din formular → categoria din biblioteca de texte
const categorieBiblioteca: Record<string, string> = {
    amplasament: 'amplasament',
    vulnerabilitati: 'vulnerabilitate',
    obiective: 'obiectiv',
    consemne: 'consemn',
    normare_text: 'normare',
};
const bibliotecaDeschisa = ref<string | null>(null);
function dinBiblioteca(sectiune: string, text: string) {
    const f = continutForm as any;
    if (Array.isArray(f[sectiune])) {
        // înlocuiește un rând gol, altfel adaugă
        const gol = f[sectiune].findIndex((x: string) => !x.trim());
        if (gol >= 0) f[sectiune][gol] = text;
        else f[sectiune].push(text);
    } else {
        f[sectiune] = f[sectiune]?.trim() ? `${f[sectiune].trim()}\n${text}` : text;
    }
}
interface Post {
    nume: string;
    tip: string;
    program: string;
    rol: string;
}
interface Cerinta {
    cerinta: string;
    referinta: string;
    cheie: string;
    capitol: string;
}
const continutForm = useForm({
    amplasament: '',
    normare_text: '',
    vulnerabilitati: [] as string[],
    obiective: [] as string[],
    consemne: [] as string[],
    informatii_confidentiale: '',
    posturi: [] as Post[],
    cerinte: [] as Cerinta[],
});
function incarcaContinut() {
    const c = props.licitatie.continut ?? {};
    continutForm.defaults({
        amplasament: c.amplasament ?? '',
        normare_text: c.normare_text ?? '',
        vulnerabilitati: [...(c.vulnerabilitati ?? [])],
        obiective: [...(c.obiective ?? [])],
        consemne: [...(c.consemne ?? [])],
        informatii_confidentiale: c.informatii_confidentiale ?? 'Nu este cazul.',
        posturi: (c.posturi ?? []).map((p: Post) => ({ nume: p.nume, tip: p.tip, program: p.program, rol: p.rol })),
        cerinte: (c.cerinte ?? []).map((x: Cerinta, i: number) => ({
            cerinta: x.cerinta,
            referinta: x.referinta,
            cheie: x.cheie ?? '',
            capitol: c.f2_capitole?.[i] ?? '',
        })),
    });
    continutForm.reset();
}
watch(() => props.licitatie.continut, incarcaContinut, { immediate: true });
const salveazaContinut = () => continutForm.put(route('licitatii.continut', L.value.id), { preserveScroll: true });

// ---- preț
const etichetaParam: Record<string, [string, string]> = {
    salariu_minim: ['Salariu minim brut', 'lei/lună'],
    ore_lunare_norma: ['Ore lucrate/lună', 'ore'],
    pondere_noapte_pct: ['Ore de noapte din total', '%'],
    spor_noapte_pct: ['Spor de noapte', '%'],
    zile_sarbatori_an: ['Sărbători legale lucrate', 'zile/an'],
    spor_sarbatori_pct: ['Spor sărbători', '%'],
    cam_pct: ['CAM', '%'],
    cota_concediu_inlocuiri_pct: ['Concediu și înlocuiri', '% din cost salarial'],
    echipament_ora: ['Echipament și dotare', 'lei/oră'],
    dispecerat_ora: ['Dispecerat și intervenție', 'lei/oră'],
    management_pct: ['Management și indirecte', '%'],
    profit_pct: ['Profit dorit (pentru prețul recomandat)', '%'],
};
const parametri = ref<Record<string, number>>({ ...props.parametri_impliciti, ...(props.licitatie.pret?.parametri ?? {}) });
const pretUnitar = ref<string>(props.licitatie.pret_unitar ?? '');
const calcul = ref<Calcul | null>(null);
let deb: ReturnType<typeof setTimeout> | null = null;
async function recalculeaza() {
    if (!props.licitatie.fisa) return;
    calcul.value = await postJson<Calcul>(
        route('licitatii.calculeaza', L.value.id),
        { parametri: parametri.value, pret_unitar: pretUnitar.value || null },
        'Recalculez costul pe oră și prețul recomandat…',
    );
}
watch(
    [parametri, pretUnitar],
    () => {
        if (deb) clearTimeout(deb);
        deb = setTimeout(recalculeaza, 300);
    },
    { deep: true, immediate: true },
);
const totalOferta = computed(() => (pretUnitar.value && props.cifre?.ore_total ? Number(pretUnitar.value) * props.cifre.ore_total : null));
const salvarePret = ref(false);
function salveazaPret() {
    salvarePret.value = true;
    router.put(
        route('licitatii.pret', L.value.id),
        { parametri: parametri.value, pret_unitar: pretUnitar.value || null },
        { preserveScroll: true, onFinish: () => (salvarePret.value = false) },
    );
}
const pretNesalvat = computed(() => Number(pretUnitar.value || 0) !== Number(props.licitatie.pret_unitar || 0));

// ---- generare
const preverificari = ref<Verificare[] | null>(null);
async function verificaAcum() {
    preverificari.value = await getJson<Verificare[]>(route('licitatii.verifica', L.value.id), 'Verific dacă pachetul poate fi generat…');
}
watch(tab, (t) => {
    if (t === 'pachet' && props.licitatie.fisa) verificaAcum();
});
const genereaza = () => {
    cuMesaj('Pornesc generarea pachetului…');
    router.post(route('licitatii.genereaza', L.value.id), {}, { preserveScroll: true });
};
const aproba = () => {
    cuMesaj('Pornesc aprobarea: pachetul se generează din nou, cu numele tău…');
    router.post(route('licitatii.aproba', L.value.id), {}, { preserveScroll: true });
};
const respingere = useForm({ comentariu: '' });
const respinge = () => respingere.post(route('licitatii.respinge', L.value.id), { preserveScroll: true, onSuccess: () => respingere.reset() });
const blocante = computed(() => (L.value.verificari ?? []).filter((v) => v.nivel === 'blocant').length);
const sterge = () => {
    if (confirm('Ștergi licitația și toate fișierele ei? Acțiunea nu se poate anula.')) router.delete(route('licitatii.destroy', L.value.id));
};

const costAi = computed(() => {
    const u = L.value.ai_usage;
    return u
        ? `${u.apeluri} apeluri AI · ${(u.input_tokens / 1000).toFixed(0)}k tokeni intrare · ${(u.output_tokens / 1000).toFixed(1)}k ieșire`
        : null;
});
const nivelClasa = { blocant: 'text-red-700', avertisment: 'text-amber-700', ok: 'text-green-700' };

// Linkuri „Mergi la …” din verificări: tabul și locul exact unde se corectează problema.
type Tinta = { eticheta: string; tab?: typeof tab.value; id?: string; url?: string };
const sectiuniText: [RegExp, string, string][] = [
    [/amplasament/i, 'amplasament', 'Amplasament'],
    [/vulnerabil/i, 'vulnerabilitati', 'Puncte vulnerabile'],
    [/obiectivele/i, 'obiective', 'Obiectivele serviciului'],
    [/posturile/i, 'posturi', 'Posturi'],
    [/consemn/i, 'consemne', 'Consemne'],
    [/normare/i, 'normare_text', 'Program și normare'],
    [/formularul 2|cerin/i, 'cerinte', 'Formularul 2'],
];
const campProfil: Record<string, string> = {
    firma_denumire: 'denumire',
    firma_cui: 'cui',
    firma_orc: 'orc',
    firma_sediu: 'sediu',
    firma_reprezentant: 'reprezentant',
    firma_functie: 'functie',
    firma_iban: 'iban',
    firma_banca: 'banca',
    firma_email: 'email',
    firma_telefon: 'telefon',
    firma_caen: 'caen',
    firma_licenta_igpr: 'licenta_igpr',
    firma_licenta_ancom: 'licenta_ancom',
    firma_prezentare: 'prezentare',
    firma_acoperire: 'acoperire',
    persoane_decizie: 'persoane_decizie',
};
const laCamp = (k: string): Tinta => ({ eticheta: k, tab: 'fisa', id: 'camp-' + k });
const laPret: Tinta = { eticheta: 'Calculatorul de preț', tab: 'pret', id: 'sect-pret' };
function tinte(v: Verificare): Tinta[] {
    if (v.nivel === 'ok') return [];
    const lista = (v.detaliu ?? '')
        .split(/,\s*|;\s*/)
        .map((x) =>
            x
                .replace(/\s*\(\d+ documente\)|\..*$/g, '')
                .replace(/^\$\{|\}$/g, '')
                .trim(),
        )
        .filter(Boolean);
    const c = v.cod;
    if (c === 'campuri_goale' || c === 'neconfirmate') return lista.filter((k) => k in props.campuri).map(laCamp);
    if (c === 'texte')
        return sectiuniText.filter(([re]) => re.test(v.detaliu)).map(([, id, et]) => ({ eticheta: et, tab: 'continut' as const, id: 'sect-' + id }));
    if (c === 'spatii_text' || c === 'copiere') return [{ eticheta: 'Textele propunerii tehnice', tab: 'continut', id: 'sect-amplasament' }];
    if (c === 'cerinte') return [{ eticheta: 'Formularul 2', tab: 'continut', id: 'sect-cerinte' }];
    if (['pret_lipsa', 'peste_plafon', 'sub_minim', 'sub_complet', 'total', 'total_peste'].includes(c)) return [laPret];
    if (c === 'termen') return [laCamp('termen_depunere')];
    if (c === 'garantie') return [laCamp('garantie_participare'), laCamp('garantie_valabilitate_zile')];
    if (c === 'consecventa') return [laCamp('procedura_nr')];
    if (c.startsWith('doc_')) return [{ eticheta: 'Documentele firmei', url: route('profil.edit') + '#documente' }];
    if (c.startsWith('regula_')) {
        const camp = (v.detaliu ?? '').split(':')[0].trim();
        const t: Tinta[] = camp in props.campuri ? [laCamp(camp)] : ['pret_unitar', 'plafon_orar', 'valoare_totala'].includes(camp) ? [laPret] : [];
        return [...t, { eticheta: 'Regula (Configurare → Verificări)', url: route('configurare.verificari') }];
    }
    if (c === 'necompletate') {
        const t: Tinta[] = [];
        for (const k of lista) {
            if (k in props.campuri) t.push(laCamp(k));
            else if (campProfil[k]) t.push({ eticheta: k, url: route('profil.edit') + '#profil-' + campProfil[k] });
        }
        if (!t.length) t.push({ eticheta: 'Profilul firmei', url: route('profil.edit') });
        return t.slice(0, 12);
    }
    return [];
}
async function mergi(t: Tinta) {
    if (t.url) return router.visit(t.url);
    tab.value = t.tab!;
    await nextTick();
    const el = t.id ? document.getElementById(t.id) : null;
    if (!el) return;
    el.scrollIntoView({ behavior: 'smooth', block: 'center' });
    el.classList.add('ring-2', 'ring-red-400', 'rounded-md');
    setTimeout(() => el.classList.remove('ring-2', 'ring-red-400'), 2500);
    (el.querySelector('input, textarea') as HTMLElement | null)?.focus({ preventScroll: true });
}
</script>

<template>
    <Head :title="L.titlu" />
    <AppLayout
        :breadcrumbs="[
            { title: 'Licitații', href: '/licitatii' },
            { title: L.titlu, href: `/licitatii/${L.id}` },
        ]"
    >
        <div class="flex flex-col gap-4 p-4">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h1 class="text-xl font-semibold">{{ L.titlu }}</h1>
                    <p class="text-sm text-muted-foreground">
                        {{ L.set }} · <span class="font-medium">{{ L.status_eticheta }}</span
                        ><span v-if="L.continut?.metoda === 'reguli'"> · extragere prin reguli (fără AI)</span
                        ><span v-else-if="costAi"> · {{ costAi }}</span>
                    </p>
                </div>
                <div class="flex items-center gap-1">
                    <a :href="route('ajutor.ghid') + '#pas-fisa'" class="rounded-md px-2 py-1 text-sm text-muted-foreground hover:bg-muted"
                        >Ajutor: pașii unei oferte</a
                    >
                    <Button variant="ghost" size="sm" class="text-red-700" @click="sterge"><Trash2 class="size-4" /> Șterge</Button>
                </div>
            </div>

            <div
                v-if="L.etapa_lucru"
                class="rounded-xl border border-blue-200 bg-blue-50 p-4 text-sm text-blue-900 dark:border-blue-900 dark:bg-blue-950 dark:text-blue-100"
                role="status"
                aria-live="polite"
            >
                <div class="flex items-center gap-3">
                    <LoaderCircle class="size-6 shrink-0 animate-spin" />
                    <div class="flex-1">
                        <p class="font-medium">{{ L.etapa_lucru }}</p>
                        <p class="mt-0.5 text-xs opacity-80">{{ ceDureaza }} Poți rămâne pe pagină: se actualizează singură.</p>
                    </div>
                    <span class="text-xs tabular-nums opacity-80">{{ durataLucru }}</span>
                </div>
                <div class="mt-3 h-1.5 overflow-hidden rounded-full bg-blue-100 dark:bg-blue-900">
                    <div class="h-full w-1/3 animate-[nedeterminat_1.2s_ease-in-out_infinite] rounded-full bg-blue-600" />
                </div>
                <p v-if="pareNepornit" class="mt-3 rounded-md bg-amber-100 p-2 text-amber-900">
                    Lucrul nu a început încă. Verifică dacă e deschisă fereastra „Ofertare - lucrări în fundal” (pornită de porneste.bat, de obicei
                    minimizată în bara de jos). Dacă nu e, închide aplicația și pornește din nou porneste.bat.
                </p>
            </div>
            <div v-if="L.eroare" class="rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-900"><b>Eroare:</b> {{ L.eroare }}</div>
            <div v-if="page.props.flash?.success" class="rounded-lg border border-green-200 bg-green-50 p-3 text-sm text-green-900">
                {{ page.props.flash.success }}
            </div>

            <nav class="flex flex-wrap gap-1 border-b">
                <button
                    v-for="[k, t] in [
                        ['documente', '1. Documentație'],
                        ['fisa', '2. Fișa procedurii'],
                        ['continut', '3. Texte propunere tehnică'],
                        ['pret', '4. Preț'],
                        ['pachet', '5. Generare și descărcare'],
                    ]"
                    :key="k"
                    class="-mb-px border-b-2 px-3 py-2 text-sm"
                    :class="tab === k ? 'border-primary font-medium' : 'border-transparent text-muted-foreground hover:text-foreground'"
                    @click="tab = k as any"
                >
                    {{ t }}
                </button>
            </nav>

            <!-- 1. Documentație -->
            <section v-if="tab === 'documente'" class="flex flex-col gap-4">
                <ul class="divide-y rounded-xl border">
                    <li v-for="f in L.fisiere" :key="f.id" class="flex items-center gap-3 p-3 text-sm">
                        <FileText class="size-4 text-muted-foreground" />
                        <span class="flex-1">{{ f.nume }}</span>
                        <span class="text-muted-foreground">{{ f.pagini ? `${f.pagini} pagini` : 'necitit încă' }}</span>
                        <span v-if="f.scanat" class="rounded bg-amber-100 px-2 text-xs text-amber-800">{{
                            f.ocr ? 'scanat – citit prin OCR, verifică cifrele' : 'scanat – citit doar de AI, ca imagine'
                        }}</span>
                    </li>
                </ul>
                <div class="flex flex-wrap gap-2">
                    <label class="inline-flex cursor-pointer items-center gap-2 rounded-md border px-3 py-2 text-sm hover:bg-muted/40">
                        <Plus class="size-4" /> Adaugă documente (ex. clarificări)
                        <input type="file" multiple class="sr-only" accept=".pdf,.doc,.docx,.odt,.rtf,.zip" @change="adaugaFisiere" />
                    </label>
                    <Button variant="outline" :disabled="!!L.etapa_lucru" @click="reextrage"><RefreshCw class="size-4" /> Extrage din nou</Button>
                </div>
                <p
                    v-for="(m, k) in Object.fromEntries(Object.entries(fisiereNoi.errors).filter(([x]) => x.startsWith('fisiere')))"
                    :key="k"
                    class="text-sm text-red-700"
                >
                    {{ m }}
                </p>
                <p class="text-xs text-muted-foreground">
                    „Extrage din nou” înlocuiește fișa și textele redactate cu o variantă nouă; modificările tale manuale se pierd.
                </p>
                <div v-if="L.continut?.observatii?.length" class="rounded-xl border p-4 text-sm">
                    <h3 class="mb-2 font-medium">Observații la citirea documentelor</h3>
                    <ul class="list-disc pl-5">
                        <li v-for="(o, i) in L.continut.observatii" :key="i">{{ o }}</li>
                    </ul>
                </div>
                <div v-if="L.continut?.cerinte_calificare?.length" class="rounded-xl border p-4 text-sm">
                    <h3 class="mb-2 font-medium">Cerințe de calificare găsite</h3>
                    <ul class="list-disc pl-5">
                        <li v-for="(o, i) in L.continut.cerinte_calificare" :key="i">{{ o }}</li>
                    </ul>
                </div>
            </section>

            <!-- 2. Fișa procedurii -->
            <section v-if="tab === 'fisa'" class="flex flex-col gap-3">
                <p v-if="!L.fisa" class="text-sm text-muted-foreground">Fișa apare după extragere.</p>
                <template v-else>
                    <div v-if="L.test" class="rounded-xl border border-violet-300 bg-violet-50 p-3 text-sm text-violet-900">
                        <b>Licitație de test</b> ({{ L.test.set }}): extragerea a găsit corect
                        <b>{{ L.test.corecte }} din {{ L.test.total }}</b> câmpuri verificate de om. Valoarea corectă apare sub fiecare câmp
                        verificat, cu ✓ sau ✗.
                    </div>
                    <div class="flex flex-wrap items-center gap-2 text-sm">
                        <span v-if="neconfirmate.length" class="text-amber-800"
                            >{{ neconfirmate.length }} valori critice de verificat (marcate cu galben). Compară cu sursa și bifează „Verificat”.</span
                        >
                        <span v-else class="text-green-800">Toate valorile critice sunt verificate.</span>
                        <Button size="sm" variant="outline" @click="confirmaCritice">Marchează critice ca verificate</Button>
                        <Button size="sm" :disabled="fisaForm.processing || !fisaForm.isDirty" @click="salveazaFisa">{{
                            fisaForm.processing ? 'Se salvează…' : 'Salvează fișa'
                        }}</Button>
                    </div>
                    <div class="overflow-x-auto rounded-xl border">
                        <table class="w-full text-sm">
                            <thead class="bg-muted/50 text-left">
                                <tr>
                                    <th class="p-2">Câmp</th>
                                    <th class="p-2">Valoare</th>
                                    <th class="p-2">Sursa</th>
                                    <th class="p-2">Verificat</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr
                                    v-for="(desc, k) in campuri"
                                    :id="'camp-' + k"
                                    :key="k"
                                    class="border-t align-top"
                                    :class="critice.includes(k) && !fisaForm.fisa[k]?.confirmed ? 'bg-amber-50' : ''"
                                >
                                    <td class="w-56 p-2">
                                        <div class="font-medium">{{ k }}</div>
                                        <div class="text-xs text-muted-foreground">{{ desc }}</div>
                                    </td>
                                    <td class="p-2">
                                        <Input v-model="fisaForm.fisa[k].value" class="min-w-64" />
                                        <div v-if="!fisaForm.fisa[k].value && in_documente.includes(k)" class="mt-1 text-xs text-red-700">
                                            Apare în documentele ofertei: completează-l, altfel pachetul nu trece.
                                        </div>
                                        <div
                                            v-if="L.test?.campuri[k]"
                                            class="mt-1 text-xs"
                                            :class="L.test.campuri[k].ok ? 'text-green-700' : 'text-red-700'"
                                        >
                                            {{ L.test.campuri[k].ok ? '✓' : '✗' }} corect: <b>{{ L.test.campuri[k].asteptat }}</b>
                                        </div>
                                    </td>
                                    <td class="w-72 p-2 text-xs">
                                        <template v-if="L.fisa[k]?.doc">
                                            <div class="font-medium">
                                                {{ L.fisa[k].doc }}<span v-if="L.fisa[k].page">, p. {{ L.fisa[k].page }}</span>
                                            </div>
                                            <div v-if="L.fisa[k].quote" class="italic text-muted-foreground">„{{ L.fisa[k].quote }}”</div>
                                        </template>
                                        <span v-else class="text-muted-foreground">—</span>
                                        <div v-if="L.fisa[k]?.editat_manual" class="text-blue-700">modificat manual</div>
                                    </td>
                                    <td class="p-2 text-center"><input v-model="fisaForm.fisa[k].confirmed" type="checkbox" class="size-4" /></td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <div class="flex justify-end">
                        <Button :disabled="fisaForm.processing || !fisaForm.isDirty" @click="salveazaFisa">{{
                            fisaForm.processing ? 'Se salvează…' : 'Salvează fișa'
                        }}</Button>
                    </div>
                </template>
            </section>

            <!-- 3. Texte propunere tehnică -->
            <section v-if="tab === 'continut'" class="flex max-w-4xl flex-col gap-5">
                <p v-if="!L.continut" class="text-sm text-muted-foreground">Textele apar după extragere.</p>
                <template v-else>
                    <p class="text-sm text-muted-foreground">
                        Capitolele specifice obiectivului{{ L.continut.metoda === 'reguli' ? '' : ', redactate de AI' }}. Restul propunerii tehnice
                        vine din șablonul firmei. Butonul „Din bibliotecă” inserează textele standard ale firmei (Configurare → Biblioteca de texte),
                        cu câmpurile din fișă deja completate; ce e între [ ] completezi tu.
                    </p>
                    <template v-for="sect in ['amplasament']" :key="sect">
                        <div id="sect-amplasament" class="flex items-center gap-2 text-sm">
                            <span class="font-medium">Amplasamentul și caracteristicile obiectivului (2.1)</span>
                            <Button
                                variant="outline"
                                size="sm"
                                class="ml-auto"
                                @click="bibliotecaDeschisa = bibliotecaDeschisa === sect ? null : sect"
                                >Din bibliotecă ({{ biblioteca[categorieBiblioteca[sect]]?.length ?? 0 }})</Button
                            >
                        </div>
                        <div v-if="bibliotecaDeschisa === sect" class="grid gap-1 rounded-lg border bg-muted/30 p-2 text-sm">
                            <button
                                v-for="b in biblioteca[categorieBiblioteca[sect]] ?? []"
                                :key="b.id"
                                class="rounded p-1 text-left hover:bg-background"
                                @click="dinBiblioteca(sect, b.text)"
                            >
                                <b>{{ b.titlu }}</b> – <span class="text-muted-foreground">{{ b.text.slice(0, 140) }}…</span>
                            </button>
                            <span v-if="!biblioteca[categorieBiblioteca[sect]]?.length" class="text-muted-foreground"
                                >Niciun text în bibliotecă pentru această secțiune.</span
                            >
                        </div>
                        <textarea v-model="continutForm.amplasament" rows="7" class="rounded-md border bg-transparent p-2 text-sm" />
                    </template>
                    <div v-for="l in listeContinut" :id="'sect-' + l" :key="l" class="grid gap-2 text-sm">
                        <div class="flex items-center gap-2">
                            <span class="font-medium">{{ titluLista[l] }}</span>
                            <Button variant="outline" size="sm" class="ml-auto" @click="bibliotecaDeschisa = bibliotecaDeschisa === l ? null : l"
                                >Din bibliotecă ({{ biblioteca[categorieBiblioteca[l]]?.length ?? 0 }})</Button
                            >
                        </div>
                        <div v-if="bibliotecaDeschisa === l" class="grid gap-1 rounded-lg border bg-muted/30 p-2">
                            <button
                                v-for="b in biblioteca[categorieBiblioteca[l]] ?? []"
                                :key="b.id"
                                class="rounded p-1 text-left hover:bg-background"
                                @click="dinBiblioteca(l, b.text)"
                            >
                                <b>{{ b.titlu }}</b> – <span class="text-muted-foreground">{{ b.text.slice(0, 140) }}…</span>
                            </button>
                            <span v-if="!biblioteca[categorieBiblioteca[l]]?.length" class="text-muted-foreground"
                                >Niciun text în bibliotecă pentru această secțiune.</span
                            >
                        </div>
                        <div v-for="(_, i) in continutForm[l]" :key="i" class="flex gap-2">
                            <textarea v-model="continutForm[l][i]" rows="2" class="flex-1 rounded-md border bg-transparent p-2" />
                            <Button variant="ghost" size="sm" @click="continutForm[l].splice(i, 1)"><Trash2 class="size-4" /></Button>
                        </div>
                        <Button variant="outline" size="sm" class="w-fit" @click="continutForm[l].push('')"><Plus class="size-4" /> Adaugă</Button>
                    </div>
                    <div class="grid gap-1 text-sm">
                        <div id="sect-normare_text" class="flex items-center gap-2">
                            <span class="font-medium">Program și normare (4.1)</span>
                            <Button
                                variant="outline"
                                size="sm"
                                class="ml-auto"
                                @click="bibliotecaDeschisa = bibliotecaDeschisa === 'normare_text' ? null : 'normare_text'"
                                >Din bibliotecă ({{ biblioteca.normare?.length ?? 0 }})</Button
                            >
                        </div>
                        <div v-if="bibliotecaDeschisa === 'normare_text'" class="grid gap-1 rounded-lg border bg-muted/30 p-2">
                            <button
                                v-for="b in biblioteca.normare ?? []"
                                :key="b.id"
                                class="rounded p-1 text-left hover:bg-background"
                                @click="continutForm.normare_text = b.text"
                            >
                                <b>{{ b.titlu }}</b> – <span class="text-muted-foreground">{{ b.text.slice(0, 140) }}…</span>
                            </button>
                        </div>
                        <textarea v-model="continutForm.normare_text" rows="2" class="rounded-md border bg-transparent p-2" />
                    </div>
                    <label class="grid gap-1 text-sm"
                        ><span class="font-medium">Informații confidențiale (Formular 3) – decizie umană</span>
                        <Input v-model="continutForm.informatii_confidentiale"
                    /></label>
                    <div id="sect-posturi" class="grid gap-2 text-sm">
                        <span class="font-medium">Posturile de pază (tabelul 4.1)</span>
                        <div
                            v-for="(p, i) in continutForm.posturi"
                            :key="i"
                            class="grid gap-2 rounded-lg border p-2 md:grid-cols-[8rem_1fr_9rem_2fr_auto]"
                        >
                            <Input v-model="p.nume" placeholder="Postul 1" />
                            <Input v-model="p.tip" placeholder="Fix / mobil, amplasare" />
                            <Input v-model="p.program" placeholder="24/24 h, 365 zile" />
                            <Input v-model="p.rol" placeholder="Rolul principal" />
                            <Button variant="ghost" size="sm" @click="continutForm.posturi.splice(i, 1)"><Trash2 class="size-4" /></Button>
                        </div>
                        <Button
                            variant="outline"
                            size="sm"
                            class="w-fit"
                            @click="
                                continutForm.posturi.push({
                                    nume: `Postul ${continutForm.posturi.length + 1}`,
                                    tip: '',
                                    program: '24/24 h, 365 zile',
                                    rol: '',
                                })
                            "
                            ><Plus class="size-4" /> Adaugă post</Button
                        >
                    </div>
                    <div id="sect-cerinte" class="grid gap-2 text-sm">
                        <span class="font-medium">Formularul 2 – cerință din caiet → capitolul din propunere</span>
                        <div
                            v-for="(c, i) in continutForm.cerinte"
                            :key="i"
                            class="grid gap-2 rounded-lg border p-2 md:grid-cols-[2fr_7rem_2fr_8rem_auto]"
                        >
                            <Input v-model="c.cerinta" placeholder="Cerința din caietul de sarcini" />
                            <Input v-model="c.referinta" placeholder="Cap. IV" />
                            <Input v-model="c.capitol" placeholder="Cap. 7 – Dispecerat și intervenție" />
                            <Input
                                v-model="c.cheie"
                                placeholder="cuvânt-cheie"
                                title="Cuvânt care trebuie să apară în propunere; altfel apare un avertisment"
                            />
                            <Button variant="ghost" size="sm" @click="continutForm.cerinte.splice(i, 1)"><Trash2 class="size-4" /></Button>
                        </div>
                        <Button
                            variant="outline"
                            size="sm"
                            class="w-fit"
                            @click="continutForm.cerinte.push({ cerinta: '', referinta: '', cheie: '', capitol: '' })"
                            ><Plus class="size-4" /> Adaugă cerință</Button
                        >
                    </div>
                    <div class="flex justify-end">
                        <Button :disabled="continutForm.processing || !continutForm.isDirty" @click="salveazaContinut">{{
                            continutForm.processing ? 'Se salvează…' : 'Salvează textele'
                        }}</Button>
                    </div>
                </template>
            </section>

            <!-- 4. Preț -->
            <section v-if="tab === 'pret'" id="sect-pret" class="grid gap-6 lg:grid-cols-2">
                <div class="flex flex-col gap-2">
                    <h3 class="font-medium">Parametrii costului (pe oră de pază)</h3>
                    <div v-for="(et, k) in etichetaParam" :key="k" class="grid grid-cols-[1fr_8rem_7rem] items-center gap-2 text-sm">
                        <span>{{ et[0] }}</span>
                        <Input v-model.number="parametri[k]" type="number" step="0.01" min="0" class="text-right" />
                        <span class="text-xs text-muted-foreground">{{ et[1] }}</span>
                    </div>
                    <Button variant="ghost" size="sm" class="w-fit" @click="parametri = { ...parametri_impliciti }"
                        >Revino la valorile implicite</Button
                    >
                </div>
                <div v-if="calcul" class="flex flex-col gap-3">
                    <table class="w-full text-sm">
                        <tbody>
                            <tr v-for="e in calcul.elemente" :key="e.cheie" class="border-b">
                                <td class="py-1 pr-2">{{ e.element }}</td>
                                <td class="py-1 text-right tabular-nums">{{ lei(e.valoare) }}</td>
                            </tr>
                        </tbody>
                    </table>
                    <div class="grid grid-cols-2 gap-2 text-sm">
                        <div class="rounded-lg border p-3">
                            <div class="text-muted-foreground">Cost minim legal</div>
                            <div class="text-lg font-semibold tabular-nums">{{ lei(calcul.cost_minim_legal) }}</div>
                            <div class="text-xs text-muted-foreground">salariu + noapte + CAM; sub el e blocant</div>
                        </div>
                        <div class="rounded-lg border p-3">
                            <div class="text-muted-foreground">Cost complet</div>
                            <div class="text-lg font-semibold tabular-nums">{{ lei(calcul.cost_complet) }}</div>
                            <div class="text-xs text-muted-foreground">fără profit</div>
                        </div>
                        <div class="rounded-lg border p-3">
                            <div class="text-muted-foreground">Plafon (valoare estimată ÷ ore)</div>
                            <div class="text-lg font-semibold tabular-nums">{{ lei(calcul.plafon_orar) }}</div>
                        </div>
                        <div class="rounded-lg border p-3">
                            <div class="text-muted-foreground">Preț cu profitul dorit</div>
                            <div class="text-lg font-semibold tabular-nums">{{ lei(calcul.pret_recomandat) }}</div>
                        </div>
                    </div>
                    <div
                        v-if="calcul.plafon_orar !== null && calcul.cost_complet > calcul.plafon_orar"
                        class="rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900"
                    >
                        <AlertTriangle class="mr-1 inline size-4" /> Costul complet ({{ lei(calcul.cost_complet) }}) depășește plafonul ({{
                            lei(calcul.plafon_orar)
                        }}). Cu acești parametri oferta nu poate avea profit; verifică dacă sunt costurile reale ale firmei.
                    </div>
                    <div class="rounded-xl border-2 border-primary/30 p-4">
                        <label class="grid gap-1 text-sm font-medium"
                            >Preț unitar ofertat (lei/oră fără TVA) – decizia ta
                            <Input v-model="pretUnitar" type="number" step="0.01" min="0" class="w-40 text-right text-lg"
                        /></label>
                        <div v-if="totalOferta !== null" class="mt-2 text-sm">
                            Valoare totală: <b class="tabular-nums">{{ lei(totalOferta) }} lei</b> fără TVA ({{ lei(cifre?.ore_total, 0) }} ore)
                        </div>
                        <div v-if="calcul.pret_unitar !== undefined" class="mt-1 text-sm">
                            Profit pe oră:
                            <b :class="(calcul.profit_efectiv ?? 0) < 0 ? 'text-red-700' : 'text-green-700'">{{ lei(calcul.profit_efectiv) }}</b>
                            <span v-if="calcul.marja_fata_de_plafon !== null">
                                · față de plafon:
                                <b :class="(calcul.marja_fata_de_plafon ?? 0) < 0 ? 'text-red-700' : ''">{{
                                    lei(calcul.marja_fata_de_plafon)
                                }}</b></span
                            >
                        </div>
                        <Button class="mt-3" :disabled="salvarePret" @click="salveazaPret">{{
                            salvarePret ? 'Se salvează…' : 'Salvează prețul și parametrii'
                        }}</Button>
                        <span v-if="pretNesalvat" class="ml-2 text-xs text-amber-700">nesalvat</span>
                    </div>
                </div>
            </section>

            <!-- 5. Generare -->
            <section v-if="tab === 'pachet'" class="flex max-w-4xl flex-col gap-4">
                <div v-if="preverificari" class="rounded-xl border p-4 text-sm">
                    <h3 class="mb-2 font-medium">Verificări pe date (înainte de generare)</h3>
                    <ul class="grid gap-1">
                        <li v-for="v in preverificari" :key="v.cod" :class="nivelClasa[v.nivel]">
                            <XCircle v-if="v.nivel === 'blocant'" class="mr-1 inline size-4" /><AlertTriangle
                                v-else-if="v.nivel === 'avertisment'"
                                class="mr-1 inline size-4"
                            /><CheckCircle2 v-else class="mr-1 inline size-4" /> {{ v.titlu
                            }}<span v-if="v.detaliu" class="text-muted-foreground"> – {{ v.detaliu }}</span>
                            <span v-if="tinte(v).length" class="ml-1 inline-flex flex-wrap gap-1 align-middle">
                                <button
                                    v-for="t in tinte(v)"
                                    :key="t.eticheta"
                                    type="button"
                                    class="border-current/30 inline-flex items-center gap-0.5 rounded border px-1.5 text-xs hover:bg-muted"
                                    @click="mergi(t)"
                                >
                                    <ArrowRight class="size-3" />{{ t.eticheta }}
                                </button>
                            </span>
                        </li>
                    </ul>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <Button :disabled="!!L.etapa_lucru || !L.fisa" @click="genereaza"
                        ><RefreshCw class="size-4" /> {{ L.are_pachet ? 'Generează din nou' : 'Generează pachetul' }}</Button
                    >
                    <Button v-if="L.are_pachet" variant="outline" as-child
                        ><a :href="route('licitatii.descarca', L.id)"><Download class="size-4" /> Descarcă ZIP (DOCX + PDF)</a></Button
                    >
                    <span v-if="L.pachet_generat_la" class="text-sm text-muted-foreground">generat la {{ L.pachet_generat_la }}</span>
                </div>
                <div v-if="L.verificari" class="rounded-xl border p-4 text-sm">
                    <h3 class="mb-2 font-medium">Rezultatul verificărilor pe pachetul generat</h3>
                    <p class="mb-2" :class="blocante ? 'text-red-700' : 'text-green-700'">
                        {{
                            blocante
                                ? `${blocante} erori blocante: pachetul e o ciornă și nu poate fi validat până la corectare.`
                                : 'Fără erori blocante. Pachetul poate merge la aprobare.'
                        }}
                    </p>
                    <ul class="grid gap-1">
                        <li v-for="v in L.verificari" :key="v.cod" :class="nivelClasa[v.nivel]">
                            <XCircle v-if="v.nivel === 'blocant'" class="mr-1 inline size-4" /><AlertTriangle
                                v-else-if="v.nivel === 'avertisment'"
                                class="mr-1 inline size-4"
                            /><CheckCircle2 v-else class="mr-1 inline size-4" /> {{ v.titlu
                            }}<span v-if="v.detaliu" class="text-muted-foreground"> – {{ v.detaliu }}</span>
                            <span v-if="tinte(v).length" class="ml-1 inline-flex flex-wrap gap-1 align-middle">
                                <button
                                    v-for="t in tinte(v)"
                                    :key="t.eticheta"
                                    type="button"
                                    class="border-current/30 inline-flex items-center gap-0.5 rounded border px-1.5 text-xs hover:bg-muted"
                                    @click="mergi(t)"
                                >
                                    <ArrowRight class="size-3" />{{ t.eticheta }}
                                </button>
                            </span>
                        </li>
                    </ul>
                </div>
                <div v-if="L.aprobat" class="rounded-lg border border-green-200 bg-green-50 p-3 text-sm text-green-900">
                    <CheckCircle2 class="mr-1 inline size-4" /> Validată de {{ L.aprobat }}. Orice modificare ulterioară o readuce la ciornă.
                </div>
                <div v-if="L.comentariu_respingere" class="rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-900">
                    <b>Respins:</b> {{ L.comentariu_respingere }}
                </div>
                <div v-if="L.status === 'de_aprobat'" class="flex flex-col gap-2 rounded-xl border-2 border-primary/30 p-4 text-sm">
                    <h3 class="font-medium">Aprobare</h3>
                    <p class="text-muted-foreground">
                        Deschide documentele din ZIP și verifică-le. La aprobare pachetul se regenerează cu numele tău în ghid și devine „Validată”.
                    </p>
                    <div class="flex flex-wrap items-center gap-2">
                        <Button :disabled="!!L.etapa_lucru" @click="aproba"><CheckCircle2 class="size-4" /> Aprobă pachetul</Button>
                        <Input v-model="respingere.comentariu" placeholder="Motivul respingerii" class="max-w-md" />
                        <Button variant="outline" :disabled="!respingere.comentariu || respingere.processing" @click="respinge"
                            ><XCircle class="size-4" /> Respinge</Button
                        >
                    </div>
                </div>
                <p class="text-xs text-muted-foreground">
                    Aplicația nu semnează și nu depune oferta. Semnătura electronică extinsă, DUAE și încărcarea în SEAP rămân la reprezentantul
                    legal.
                </p>
            </section>
        </div>
    </AppLayout>
</template>
