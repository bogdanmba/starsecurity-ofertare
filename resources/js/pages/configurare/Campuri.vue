<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/AppLayout.vue';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { Pencil, Plus, Trash2, X } from 'lucide-vue-next';
import { computed, ref } from 'vue';

interface Propriu { id: number; cheie: string; eticheta: string; descriere: string | null; tip: string; critic: boolean; valoare_implicita: string | null }
interface Eticheta { id: number; camp: string; eticheta: string }
const props = defineProps<{
    predefinite: { cheie: string; descriere: string; tip: string }[];
    proprii: Propriu[];
    etichete: Eticheta[];
    tipuri: Record<string, string>;
    critice: string[];
}>();
const page = usePage<{ flash: { success?: string } }>();

// ---- câmpuri proprii
const editat = ref<number | null>(null);
const form = useForm({ cheie: '', eticheta: '', descriere: '', tip: 'text', critic: false, valoare_implicita: '' });
function nou() { editat.value = 0; form.reset(); form.clearErrors(); }
function editeaza(c: Propriu) {
    editat.value = c.id;
    Object.assign(form, { cheie: c.cheie, eticheta: c.eticheta, descriere: c.descriere ?? '', tip: c.tip, critic: props.critice.includes(c.cheie), valoare_implicita: c.valoare_implicita ?? '' });
}
function salveaza() {
    const opt = { preserveScroll: true, onSuccess: () => (editat.value = null) };
    if (editat.value) form.put(route('configurare.campuri.update', editat.value), opt);
    else form.post(route('configurare.campuri.store'), opt);
}
const sterge = (c: Propriu) => confirm(`Ștergi câmpul ${c.cheie}? Șabloanele care îl folosesc vor arăta „[de completat]”.`) && router.delete(route('configurare.campuri.destroy', c.id), { preserveScroll: true });

// ---- etichete de extragere
const toate = computed(() => [
    ...props.proprii.map((c) => ({ cheie: c.cheie, descriere: c.eticheta, tip: c.tip, propriu: true })),
    ...props.predefinite.map((c) => ({ ...c, propriu: false })),
]);
const etichetePe = (camp: string) => props.etichete.filter((e) => e.camp === camp);
const noi = ref<Record<string, string>>({});
function adaugaEticheta(camp: string) {
    const eticheta = (noi.value[camp] ?? '').trim();
    if (eticheta.length < 3) return;
    router.post(route('configurare.etichete.store'), { camp, eticheta }, { preserveScroll: true, onSuccess: () => (noi.value[camp] = '') });
}
const stergeEticheta = (e: Eticheta) => router.delete(route('configurare.etichete.destroy', e.id), { preserveScroll: true });
const cauta = ref('');
const filtrate = computed(() => toate.value.filter((c) => !cauta.value || (c.cheie + ' ' + c.descriere).toLowerCase().includes(cauta.value.toLowerCase())));
</script>

<template>
    <Head title="Câmpuri și extragere" />
    <AppLayout :breadcrumbs="[{ title: 'Configurare', href: '/configurare/setari' }, { title: 'Câmpuri și extragere', href: '/configurare/campuri' }]">
        <div class="flex max-w-5xl flex-col gap-8 p-4">
            <div v-if="page.props.flash?.success" class="rounded-lg border border-green-200 bg-green-50 p-3 text-sm text-green-900">{{ page.props.flash.success }}</div>

            <section class="flex flex-col gap-3">
                <div>
                    <h1 class="text-xl font-semibold">Câmpuri proprii</h1>
                    <p class="text-sm text-muted-foreground">
                        Date pe care le vrei în fișa fiecărei licitații, pe lângă cele predefinite: de exemplu „Număr de agenți ceruți”, „Persoană de contact la autoritate”.
                        Apar în tabul „Fișa procedurii”, se pot extrage cu etichete (mai jos) sau cu AI și se folosesc în șabloanele Word ca <code>${cheie}</code>.
                    </p>
                </div>
                <table v-if="proprii.length" class="w-full text-sm">
                    <thead class="text-left text-muted-foreground"><tr><th class="py-1">Cheie în șablon</th><th>Denumire</th><th>Tip</th><th>Critic</th><th>Implicit</th><th></th></tr></thead>
                    <tbody>
                        <tr v-for="c in proprii" :key="c.id" class="border-t">
                            <td class="py-2 font-mono text-xs">${{ '{' + c.cheie + '}' }}</td><td>{{ c.eticheta }}</td><td>{{ tipuri[c.tip] }}</td>
                            <td>{{ critice.includes(c.cheie) ? 'da' : '—' }}</td><td>{{ c.valoare_implicita ?? '—' }}</td>
                            <td class="text-right"><Button variant="ghost" size="sm" @click="editeaza(c)"><Pencil class="size-4" /></Button><Button variant="ghost" size="sm" @click="sterge(c)"><Trash2 class="size-4" /></Button></td>
                        </tr>
                    </tbody>
                </table>
                <Button v-if="editat === null" size="sm" class="w-fit" @click="nou"><Plus class="size-4" /> Câmp nou</Button>
                <div v-else class="grid gap-2 rounded-xl border-2 border-primary/30 p-4 text-sm md:grid-cols-2">
                    <label class="grid gap-1">Denumire<Input v-model="form.eticheta" placeholder="Număr de agenți ceruți" /></label>
                    <label class="grid gap-1">Cheie în șablon (litere mici, cifre, _)<Input v-model="form.cheie" placeholder="nr_agenti" class="font-mono" /></label>
                    <label class="grid gap-1">Tip<select v-model="form.tip" class="h-9 rounded-md border bg-transparent px-2"><option v-for="(et, k) in tipuri" :key="k" :value="k">{{ et }}</option></select></label>
                    <label class="grid gap-1">Valoare implicită (opțional)<Input v-model="form.valoare_implicita" /></label>
                    <label class="grid gap-1 md:col-span-2">Descriere pentru AI (ce să caute în documentație)<Input v-model="form.descriere" placeholder="Numărul minim de agenți de pază cerut în caietul de sarcini" /></label>
                    <label class="flex items-center gap-2"><input v-model="form.critic" type="checkbox" class="size-4" /> Câmp critic: trebuie confirmat de om înainte de generare</label>
                    <InputError class="md:col-span-2" :message="form.errors.cheie || form.errors.eticheta" />
                    <div class="flex gap-2 md:col-span-2"><Button :disabled="form.processing" @click="salveaza">Salvează</Button><Button variant="ghost" @click="editat = null">Renunță</Button></div>
                </div>
            </section>

            <section class="flex flex-col gap-3">
                <div>
                    <h2 class="text-xl font-semibold">Etichete de extragere (fără AI)</h2>
                    <p class="text-sm text-muted-foreground">
                        Spune aplicației după ce text din documentație vine valoarea unui câmp. Exemplu: pentru <code>valoare_estimata</code>, eticheta „Valoarea totală estimată a contractului”.
                        Aplicația caută eticheta în documente și ia valoarea de după ea (numărul, suma, data sau restul rândului, după tipul câmpului). Etichetele tale au prioritate față de regulile predefinite.
                        Se aplică la următoarea extragere („Extrage din nou” în licitație).
                    </p>
                </div>
                <Input v-model="cauta" placeholder="Caută un câmp…" class="max-w-sm" />
                <div class="divide-y rounded-xl border">
                    <div v-for="c in filtrate" :key="c.cheie" class="grid gap-2 p-3 text-sm md:grid-cols-[16rem_1fr]">
                        <div><div class="font-mono text-xs">{{ c.cheie }} <span class="text-muted-foreground">· {{ tipuri[c.tip] ?? c.tip }}</span><span v-if="c.propriu" class="ml-1 rounded bg-blue-100 px-1 text-blue-800">propriu</span></div><div class="text-xs text-muted-foreground">{{ c.descriere }}</div></div>
                        <div class="flex flex-wrap items-center gap-1">
                            <span v-for="e in etichetePe(c.cheie)" :key="e.id" class="inline-flex items-center gap-1 rounded-full border bg-muted/40 px-2 py-0.5">„{{ e.eticheta }}”<button title="Șterge" @click="stergeEticheta(e)"><X class="size-3" /></button></span>
                            <Input v-model="noi[c.cheie]" placeholder="eticheta din documente…" class="h-8 w-64" @keyup.enter="adaugaEticheta(c.cheie)" />
                            <Button variant="outline" size="sm" :disabled="(noi[c.cheie] ?? '').trim().length < 3" @click="adaugaEticheta(c.cheie)">Adaugă</Button>
                        </div>
                    </div>
                </div>
            </section>
        </div>
    </AppLayout>
</template>
