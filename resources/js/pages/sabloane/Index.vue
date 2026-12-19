<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { cuMesaj } from '@/lib/incarcare';
import AppLayout from '@/layouts/AppLayout.vue';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { Download, Pencil, Plus, Trash2, Upload } from 'lucide-vue-next';
import { ref } from 'vue';

interface Fisier { id: number; ordine: number; document: string; sectiune_seap: string | null; se_depune: boolean; versiune: number; actualizat: string; nr_campuri: number; necunoscute: string[] }
interface DocFirma { document: string; sectiune: string }
interface Set { id: number; nume: string; descriere: string | null; tip_procedura: string | null; documente_firma: DocFirma[]; nr_licitatii: number; fisiere: Fisier[] }
const props = defineProps<{ seturi: Set[] }>();
const page = usePage<{ flash: { success?: string }; errors: Record<string, string> }>();

// tip nou
const nouForm = useForm({ nume: '', tip_procedura: '', copiaza_din: props.seturi[0]?.id ?? null as number | null });
const arataNou = ref(false);
const creeaza = () => nouForm.post(route('sabloane.store'), { preserveScroll: true, onSuccess: () => { arataNou.value = false; nouForm.reset(); } });

// editare tip
const editatSet = ref<number | null>(null);
const setForm = useForm({ nume: '', descriere: '', tip_procedura: '', documente_firma: [] as DocFirma[] });
function editeazaSet(s: Set) {
    editatSet.value = s.id;
    Object.assign(setForm, { nume: s.nume, descriere: s.descriere ?? '', tip_procedura: s.tip_procedura ?? '', documente_firma: s.documente_firma.map((d) => ({ ...d })) });
}
const salveazaSet = () => setForm.put(route('sabloane.update', editatSet.value!), { preserveScroll: true, onSuccess: () => (editatSet.value = null) });
const stergeSet = (s: Set) => confirm(`Ștergi tipul de ofertă „${s.nume}” cu toate șabloanele lui?`) && router.delete(route('sabloane.destroy', s.id), { preserveScroll: true });

// documente
function versiuneNoua(f: Fisier, e: Event) {
    const file = (e.target as HTMLInputElement).files?.[0];
    if (file) cuMesaj('Se încarcă versiunea nouă a șablonului…');
    if (file) router.post(route('sabloane.versiune', f.id), { fisier: file }, { forceFormData: true, preserveScroll: true });
}
const editatFisier = ref<number | null>(null);
const fisierForm = useForm({ document: '', sectiune_seap: '', se_depune: true });
function editeazaFisier(f: Fisier) { editatFisier.value = f.id; Object.assign(fisierForm, { document: f.document, sectiune_seap: f.sectiune_seap ?? '', se_depune: f.se_depune }); }
const salveazaFisier = () => fisierForm.put(route('sabloane.fisiere.update', editatFisier.value!), { preserveScroll: true, onSuccess: () => (editatFisier.value = null) });
const stergeFisier = (f: Fisier) => confirm(`Scoți „${f.document}” din acest tip de ofertă?`) && router.delete(route('sabloane.fisiere.destroy', f.id), { preserveScroll: true });

const adaugaPentru = ref<number | null>(null);
const adaugaForm = useForm<{ fisier: File | null; document: string; ordine: number | null; sectiune_seap: string; se_depune: boolean }>({ fisier: null, document: '', ordine: null, sectiune_seap: 'Documente de ofertă tehnică', se_depune: true });
function deschideAdauga(s: Set) {
    adaugaPentru.value = s.id;
    adaugaForm.reset();
    adaugaForm.ordine = Math.max(0, ...s.fisiere.map((f) => f.ordine)) + 1;
}
const adauga = () => adaugaForm.post(route('sabloane.fisiere.store', adaugaPentru.value!), { forceFormData: true, preserveScroll: true, onSuccess: () => (adaugaPentru.value = null) });
const sectiuni = ['Documente de ofertă tehnică', 'Ofertă financiară (preț criptat)', 'Documente de calificare', 'DUAE', 'Garanție de participare'];
</script>

<template>
    <Head title="Tipuri de ofertă și șabloane" />
    <AppLayout :breadcrumbs="[{ title: 'Configurare', href: '/configurare/setari' }, { title: 'Tipuri de ofertă și șabloane', href: '/sabloane' }]">
        <div class="flex max-w-5xl flex-col gap-6 p-4">
            <div>
                <h1 class="text-xl font-semibold">Tipuri de ofertă și șabloane</h1>
                <p class="text-sm text-muted-foreground">
                    Un tip de ofertă (ex. „Pază umană – licitație”, „Monitorizare și intervenție”, „Achiziție directă”) are propriile documente Word, în ordinea din opis.
                    Un șablon e un document Word obișnuit cu câmpuri ca <code>${autoritate}</code>, <code>${pret_unitar}</code>: îl descarci, îl modifici în Word și îl încarci înapoi ca versiune nouă.
                    Lista completă a câmpurilor e în Ajutor → Șabloanele Word și în Câmpuri și extragere.
                </p>
            </div>
            <div v-if="page.props.flash?.success" class="rounded-lg border border-green-200 bg-green-50 p-3 text-sm text-green-900">{{ page.props.flash.success }}</div>
            <InputError :message="page.props.errors?.set" />

            <div>
                <Button v-if="!arataNou" size="sm" @click="arataNou = true"><Plus class="size-4" /> Tip de ofertă nou</Button>
                <div v-else class="grid items-end gap-2 rounded-xl border-2 border-primary/30 p-4 text-sm md:grid-cols-[1fr_1fr_1fr_auto]">
                    <label class="grid gap-1">Denumire<Input v-model="nouForm.nume" placeholder="Monitorizare și intervenție – licitație" /></label>
                    <label class="grid gap-1">Tip de procedură<Input v-model="nouForm.tip_procedura" placeholder="Procedură simplificată" /></label>
                    <label class="grid gap-1">Pornește de la<select v-model="nouForm.copiaza_din" class="h-9 rounded-md border bg-transparent px-2"><option :value="null">gol (adaugi tu documentele)</option><option v-for="s in seturi" :key="s.id" :value="s.id">copie după „{{ s.nume }}”</option></select></label>
                    <div class="flex gap-2"><Button :disabled="nouForm.processing || !nouForm.nume" @click="creeaza">Creează</Button><Button variant="ghost" @click="arataNou = false">Renunță</Button></div>
                    <InputError class="md:col-span-4" :message="nouForm.errors.nume" />
                </div>
            </div>

            <section v-for="s in seturi" :key="s.id" class="flex flex-col gap-2 rounded-xl border p-4">
                <div v-if="editatSet !== s.id" class="flex flex-wrap items-start gap-2">
                    <div class="flex-1">
                        <h2 class="text-lg font-semibold">{{ s.nume }}</h2>
                        <p class="text-sm text-muted-foreground">{{ s.tip_procedura }}<span v-if="s.descriere"> · {{ s.descriere }}</span> · {{ s.nr_licitatii }} licitații</p>
                    </div>
                    <Button variant="ghost" size="sm" @click="editeazaSet(s)"><Pencil class="size-4" /> Editează</Button>
                    <Button v-if="!s.nr_licitatii" variant="ghost" size="sm" class="text-red-700" @click="stergeSet(s)"><Trash2 class="size-4" /></Button>
                </div>
                <div v-else class="grid gap-2 text-sm">
                    <div class="grid gap-2 md:grid-cols-3">
                        <label class="grid gap-1">Denumire<Input v-model="setForm.nume" /></label>
                        <label class="grid gap-1">Tip de procedură<Input v-model="setForm.tip_procedura" /></label>
                        <label class="grid gap-1">Descriere<Input v-model="setForm.descriere" /></label>
                    </div>
                    <div class="grid gap-1">
                        <span class="font-medium">Documente aduse de firmă (apar în opisul din ghid, marcate „F”)</span>
                        <div v-for="(d, i) in setForm.documente_firma" :key="i" class="grid gap-2 md:grid-cols-[2fr_1fr_auto]">
                            <Input v-model="d.document" /><Input v-model="d.sectiune" placeholder="Secțiunea SEAP" />
                            <Button variant="ghost" size="sm" @click="setForm.documente_firma.splice(i, 1)"><Trash2 class="size-4" /></Button>
                        </div>
                        <Button variant="outline" size="sm" class="w-fit" @click="setForm.documente_firma.push({ document: '', sectiune: 'Documente de calificare' })"><Plus class="size-4" /> Adaugă document</Button>
                    </div>
                    <div class="flex gap-2"><Button :disabled="setForm.processing" @click="salveazaSet">Salvează</Button><Button variant="ghost" @click="editatSet = null">Renunță</Button></div>
                </div>

                <table class="w-full text-sm">
                    <thead class="text-left text-muted-foreground"><tr><th class="py-1">#</th><th>Document</th><th>Secțiunea SEAP</th><th>Versiune</th><th>Câmpuri</th><th></th></tr></thead>
                    <tbody>
                        <template v-for="f in s.fisiere" :key="f.id">
                            <tr class="border-t align-top">
                                <td class="py-2">{{ String(f.ordine).padStart(2, '0') }}</td>
                                <td>{{ f.document }}<span v-if="!f.se_depune" class="ml-1 text-xs text-muted-foreground">(intern, nu se depune)</span><div v-if="f.necunoscute.length" class="text-xs text-amber-700">Câmpuri necunoscute: {{ f.necunoscute.join(', ') }}</div></td>
                                <td>{{ f.sectiune_seap ?? 'intern' }}</td>
                                <td>v{{ f.versiune }} · {{ f.actualizat }}</td>
                                <td>{{ f.nr_campuri }}</td>
                                <td class="flex flex-wrap justify-end gap-1 py-2">
                                    <a :href="route('sabloane.descarca', f.id)" class="inline-flex items-center gap-1 rounded border px-2 py-1" title="Descarcă"><Download class="size-4" /></a>
                                    <label class="inline-flex cursor-pointer items-center gap-1 rounded border px-2 py-1" title="Încarcă versiune nouă"><Upload class="size-4" /><input type="file" accept=".docx" class="sr-only" @change="versiuneNoua(f, $event)" /></label>
                                    <Button variant="ghost" size="sm" @click="editeazaFisier(f)"><Pencil class="size-4" /></Button>
                                    <Button variant="ghost" size="sm" @click="stergeFisier(f)"><Trash2 class="size-4" /></Button>
                                </td>
                            </tr>
                            <tr v-if="editatFisier === f.id"><td colspan="6" class="pb-3">
                                <div class="grid items-end gap-2 rounded-lg border p-2 md:grid-cols-[2fr_1fr_auto_auto]">
                                    <Input v-model="fisierForm.document" />
                                    <select v-model="fisierForm.sectiune_seap" class="h-9 rounded-md border bg-transparent px-2"><option value="">intern</option><option v-for="x in sectiuni" :key="x" :value="x">{{ x }}</option></select>
                                    <label class="flex items-center gap-1"><input v-model="fisierForm.se_depune" type="checkbox" class="size-4" /> se depune</label>
                                    <div class="flex gap-1"><Button size="sm" @click="salveazaFisier">Salvează</Button><Button size="sm" variant="ghost" @click="editatFisier = null">Renunță</Button></div>
                                </div>
                            </td></tr>
                        </template>
                    </tbody>
                </table>
                <p v-if="!s.fisiere.length" class="text-sm text-muted-foreground">Niciun document. Adaugă șabloanele Word ale acestui tip de ofertă.</p>

                <Button v-if="adaugaPentru !== s.id" variant="outline" size="sm" class="w-fit" @click="deschideAdauga(s)"><Plus class="size-4" /> Adaugă document Word</Button>
                <div v-else class="grid items-end gap-2 rounded-lg border-2 border-primary/30 p-3 text-sm md:grid-cols-[2fr_5rem_1.5fr_auto]">
                    <label class="grid gap-1">Denumirea din opis<Input v-model="adaugaForm.document" placeholder="Formular 7 – Declarație privind..." /></label>
                    <label class="grid gap-1">Nr.<Input v-model.number="adaugaForm.ordine" type="number" min="0" max="99" /></label>
                    <label class="grid gap-1">Secțiunea SEAP<select v-model="adaugaForm.sectiune_seap" class="h-9 rounded-md border bg-transparent px-2"><option value="">intern</option><option v-for="x in sectiuni" :key="x" :value="x">{{ x }}</option></select></label>
                    <label class="flex items-center gap-1"><input v-model="adaugaForm.se_depune" type="checkbox" class="size-4" /> se depune</label>
                    <label class="grid gap-1 md:col-span-3">Fișierul Word (.docx)<input type="file" accept=".docx" @change="adaugaForm.fisier = ($event.target as HTMLInputElement).files?.[0] ?? null" /></label>
                    <div class="flex gap-1"><Button size="sm" :disabled="adaugaForm.processing || !adaugaForm.fisier || !adaugaForm.document" @click="adauga">Adaugă</Button><Button size="sm" variant="ghost" @click="adaugaPentru = null">Renunță</Button></div>
                    <InputError class="md:col-span-4" :message="adaugaForm.errors.ordine || adaugaForm.errors.fisier || adaugaForm.errors.document" />
                </div>
            </section>
        </div>
    </AppLayout>
</template>
