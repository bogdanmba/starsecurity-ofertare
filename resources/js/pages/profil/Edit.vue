<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/AppLayout.vue';
import { lei } from '@/lib/http';
import { cuMesaj } from '@/lib/incarcare';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { Trash2 } from 'lucide-vue-next';
import { onMounted, ref } from 'vue';

interface Doc {
    id: number;
    tip: string;
    tip_eticheta: string;
    denumire: string;
    are_fisier: boolean;
    emis_la: string | null;
    expira_la: string | null;
    expirat: boolean;
    expira_curand: boolean;
}
interface Exp {
    id: number;
    obiect: string;
    beneficiar: string;
    contract_nr: string | null;
    valoare: string | null;
    perioada: string | null;
    calitate: string;
}
const props = defineProps<{ profil: Record<string, any>; documente: Doc[]; tipuri: Record<string, string>; experienta: Exp[] }>();
const page = usePage<{ flash: { success?: string } }>();

const campuri: [string, string, boolean?][] = [
    ['denumire', 'Denumire (exact ca în O.N.R.C.)'],
    ['cui', 'C.U.I.'],
    ['orc', 'Nr. O.R.C.'],
    ['sediu', 'Sediul social'],
    ['reprezentant', 'Reprezentant legal (nume, prenume)'],
    ['functie', 'Funcția reprezentantului'],
    ['banca', 'Banca'],
    ['email', 'Email'],
    ['telefon', 'Telefon'],
    ['caen', 'Cod CAEN principal'],
    ['licenta_igpr', 'Licența I.G.P.R. (nr. și dată)'],
    ['licenta_ancom', 'Licența ANCOM (nr. și dată)'],
];
const texte: [string, string][] = [
    ['prezentare', 'Prezentarea firmei (cap. 1 din propunerea tehnică)'],
    ['acoperire', 'Dispecerat și acoperire teritorială (cap. 7)'],
    ['persoane_decizie', 'Persoane cu funcții de decizie (Formular 10 – conflict de interese)'],
];

const form = useForm({ ...Object.fromEntries([...campuri, ...texte].map(([k]) => [k, props.profil[k] ?? ''])), iban: '' });
const salveaza = () => form.put(route('profil.update'), { preserveScroll: true, onSuccess: () => form.reset('iban') });

const cheieFisier = ref(0);
const docForm = useForm<{ tip: string; denumire: string; emis_la: string; expira_la: string; fisier: File | null }>({
    tip: 'onrc',
    denumire: '',
    emis_la: '',
    expira_la: '',
    fisier: null,
});
const adaugaDoc = () => cuMesaj('Se încarcă documentul…');
docForm.post(route('profil.documente.store'), {
    forceFormData: true,
    preserveScroll: true,
    onSuccess: () => {
        docForm.reset();
        cheieFisier.value++; // golește și câmpul de fișier (altfel rămâne afișat fișierul anterior)
    },
});

const expForm = useForm({ obiect: '', beneficiar: '', contract_nr: '', valoare: '', perioada: '', calitate: 'Contractant unic' });
const adaugaExp = () => expForm.post(route('profil.experienta.store'), { preserveScroll: true, onSuccess: () => expForm.reset() });
// venit dintr-o verificare („Mergi la …”): arată câmpul de completat
onMounted(() => {
    const el = location.hash ? document.getElementById(location.hash.slice(1)) : null;
    if (!el) return;
    el.scrollIntoView({ block: 'center' });
    el.classList.add('ring-2', 'ring-red-400', 'rounded-md');
    setTimeout(() => el.classList.remove('ring-2', 'ring-red-400'), 2500);
    (el.querySelector('input, textarea') as HTMLElement | null)?.focus({ preventScroll: true });
});
const sterge = (url: string) => confirm('Ștergi definitiv?') && router.delete(url, { preserveScroll: true });
</script>

<template>
    <Head title="Profilul firmei" />
    <AppLayout :breadcrumbs="[{ title: 'Profilul firmei', href: '/profil-firma' }]">
        <div class="flex max-w-5xl flex-col gap-8 p-4">
            <div v-if="page.props.flash?.success" class="rounded-lg border border-green-200 bg-green-50 p-3 text-sm text-green-900">
                {{ page.props.flash.success }}
            </div>

            <section class="flex flex-col gap-3">
                <h2 class="text-lg font-semibold">Datele fixe ale firmei</h2>
                <p class="text-sm text-muted-foreground">
                    Se introduc o singură dată și apar identic în toate documentele. Câmpurile goale apar în documente ca „[de completat]” și
                    blochează validarea.
                </p>
                <div class="grid gap-3 md:grid-cols-2">
                    <label v-for="[k, et] in campuri" :id="'profil-' + k" :key="k" class="grid gap-1 text-sm"
                        >{{ et }}<Input v-model="form[k]" /><InputError :message="form.errors[k]"
                    /></label>
                    <label id="profil-iban" class="grid gap-1 text-sm"
                        >IBAN
                        <span class="text-xs text-muted-foreground"
                            >{{
                                profil.iban_setat ? `salvat (se termină în ${profil.iban_final}); completează doar pentru a-l schimba` : 'nesalvat'
                            }}
                            · stocat criptat</span
                        >
                        <Input v-model="form.iban" placeholder="RO49AAAA1B31007593840000" autocomplete="off" /><InputError
                            :message="form.errors.iban"
                    /></label>
                </div>
                <label v-for="[k, et] in texte" :id="'profil-' + k" :key="k" class="grid gap-1 text-sm"
                    >{{ et }}<textarea v-model="form[k]" rows="4" class="rounded-md border bg-transparent p-2" />
                </label>
                <Button class="w-fit" :disabled="form.processing" @click="salveaza">{{
                    form.processing ? 'Se salvează…' : 'Salvează profilul'
                }}</Button>
            </section>

            <section class="flex flex-col gap-3">
                <h2 id="documente" class="text-lg font-semibold">Documentele oficiale</h2>
                <p class="text-sm text-muted-foreground">
                    Aplicația urmărește expirarea și blochează oferta dacă un document expiră înainte de termenul de depunere.
                </p>
                <table class="w-full text-sm">
                    <thead class="text-left text-muted-foreground">
                        <tr>
                            <th class="py-1">Tip</th>
                            <th>Denumire</th>
                            <th>Emis</th>
                            <th>Expiră</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="d in documente" :key="d.id" class="border-t">
                            <td class="py-2">{{ d.tip_eticheta }}</td>
                            <td>
                                <a v-if="d.are_fisier" :href="route('profil.documente.show', d.id)" class="underline">{{ d.denumire }}</a
                                ><span v-else>{{ d.denumire }}</span>
                            </td>
                            <td>{{ d.emis_la ?? '—' }}</td>
                            <td :class="d.expirat ? 'font-medium text-red-700' : d.expira_curand ? 'text-amber-700' : ''">
                                {{ d.expira_la ?? '—' }}<span v-if="d.expirat"> (expirat)</span>
                            </td>
                            <td class="text-right">
                                <Button variant="ghost" size="sm" @click="sterge(route('profil.documente.destroy', d.id))"
                                    ><Trash2 class="size-4"
                                /></Button>
                            </td>
                        </tr>
                    </tbody>
                </table>
                <div class="grid items-end gap-2 rounded-xl border p-3 md:grid-cols-6">
                    <label class="grid gap-1 text-sm md:col-span-2"
                        >Tip<select v-model="docForm.tip" class="h-9 rounded-md border bg-transparent px-2">
                            <option v-for="(et, k) in tipuri" :key="k" :value="k">{{ et }}</option>
                        </select></label
                    >
                    <label class="grid gap-1 text-sm md:col-span-2"
                        >Denumire<Input v-model="docForm.denumire" placeholder="ex. Licența nr. 1234/2006, viză 2026"
                    /></label>
                    <label class="grid gap-1 text-sm">Emis la<Input v-model="docForm.emis_la" type="date" /></label>
                    <label class="grid gap-1 text-sm">Expiră la<Input v-model="docForm.expira_la" type="date" /></label>
                    <label class="grid gap-1 text-sm md:col-span-4"
                        >Fișier (opțional)<input
                            :key="cheieFisier"
                            type="file"
                            accept=".pdf,.jpg,.jpeg,.png,.doc,.docx"
                            @change="docForm.fisier = ($event.target as HTMLInputElement).files?.[0] ?? null"
                    /></label>
                    <Button class="md:col-span-2" :disabled="docForm.processing || !docForm.denumire" @click="adaugaDoc">{{
                        docForm.processing ? 'Se încarcă…' : 'Adaugă documentul'
                    }}</Button>
                    <InputError class="md:col-span-6" :message="docForm.errors.fisier || docForm.errors.expira_la" />
                </div>
            </section>

            <section class="flex flex-col gap-3">
                <h2 class="text-lg font-semibold">Experiența similară (ultimii 3 ani)</h2>
                <table class="w-full text-sm">
                    <thead class="text-left text-muted-foreground">
                        <tr>
                            <th class="py-1">Obiect / beneficiar</th>
                            <th>Contract</th>
                            <th class="text-right">Valoare (lei)</th>
                            <th>Perioadă</th>
                            <th>Calitate</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="e in experienta" :key="e.id" class="border-t">
                            <td class="py-2">{{ e.obiect }} / {{ e.beneficiar }}</td>
                            <td>{{ e.contract_nr ?? '—' }}</td>
                            <td class="text-right tabular-nums">{{ lei(e.valoare) }}</td>
                            <td>{{ e.perioada ?? '—' }}</td>
                            <td>{{ e.calitate }}</td>
                            <td class="text-right">
                                <Button variant="ghost" size="sm" @click="sterge(route('profil.experienta.destroy', e.id))"
                                    ><Trash2 class="size-4"
                                /></Button>
                            </td>
                        </tr>
                    </tbody>
                </table>
                <div class="grid items-end gap-2 rounded-xl border p-3 md:grid-cols-6">
                    <label class="grid gap-1 text-sm md:col-span-2">Obiect<Input v-model="expForm.obiect" placeholder="Servicii de pază" /></label>
                    <label class="grid gap-1 text-sm md:col-span-2">Beneficiar<Input v-model="expForm.beneficiar" /></label>
                    <label class="grid gap-1 text-sm">Nr./dată contract<Input v-model="expForm.contract_nr" /></label>
                    <label class="grid gap-1 text-sm">Valoare fără TVA<Input v-model="expForm.valoare" type="number" step="0.01" /></label>
                    <label class="grid gap-1 text-sm md:col-span-2">Perioadă<Input v-model="expForm.perioada" placeholder="01.2024–12.2025" /></label>
                    <label class="grid gap-1 text-sm md:col-span-2">Calitate<Input v-model="expForm.calitate" /></label>
                    <Button class="md:col-span-2" :disabled="expForm.processing || !expForm.obiect || !expForm.beneficiar" @click="adaugaExp"
                        >Adaugă contractul</Button
                    >
                </div>
            </section>
        </div>
    </AppLayout>
</template>
