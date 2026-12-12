<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/AppLayout.vue';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { Pencil, Plus, Trash2 } from 'lucide-vue-next';
import { ref } from 'vue';

interface Regula { id: number; template_set_id: number | null; camp: string; operator: string; valoare: string | null; nivel: string; mesaj: string; activ: boolean }
const props = defineProps<{ reguli: Regula[]; operatori: Record<string, string>; campuri: Record<string, string>; seturi: { id: number; nume: string }[] }>();
const page = usePage<{ flash: { success?: string } }>();

const faraValoare = ['lipsa', 'completat'];
const editat = ref<number | null>(null);
const form = useForm({ camp: 'valabilitate_oferta_zile', operator: '>=', valoare: '', nivel: 'avertisment', mesaj: '', template_set_id: null as number | null, activ: true });
function nou() { editat.value = 0; form.reset(); form.clearErrors(); }
function editeaza(r: Regula) {
    editat.value = r.id;
    Object.assign(form, { camp: r.camp, operator: r.operator, valoare: r.valoare ?? '', nivel: r.nivel, mesaj: r.mesaj, template_set_id: r.template_set_id, activ: r.activ });
}
function salveaza() {
    const opt = { preserveScroll: true, onSuccess: () => (editat.value = null) };
    if (editat.value) form.put(route('configurare.verificari.update', editat.value), opt);
    else form.post(route('configurare.verificari.store'), opt);
}
const sterge = (r: Regula) => confirm(`Ștergi verificarea „${r.mesaj}”?`) && router.delete(route('configurare.verificari.destroy', r.id), { preserveScroll: true });
const comuta = (r: Regula) => router.put(route('configurare.verificari.update', r.id), { ...r, activ: !r.activ }, { preserveScroll: true });
const descriere = (r: { camp: string; operator: string; valoare: string | null }) =>
    `${r.camp} trebuie să fie ${(props.operatori[r.operator] ?? r.operator).replace('N zile', `${r.valoare} zile`)}${faraValoare.includes(r.operator) || r.operator === 'zile_pana_la' ? '' : ' ' + (r.valoare ?? '')}`;

const exemple = [
    { camp: 'valabilitate_oferta_zile', operator: '>=', valoare: '90', nivel: 'blocant', mesaj: 'Valabilitatea ofertei e sub 90 de zile' },
    { camp: 'interventie_minute', operator: '>=', valoare: '5', nivel: 'avertisment', mesaj: 'Timp de intervenție cerut sub 5 minute: verifică dacă echipajele îl pot respecta' },
    { camp: 'termen_depunere', operator: 'zile_pana_la', valoare: '5', nivel: 'avertisment', mesaj: 'Mai puțin de 5 zile până la depunere' },
    { camp: 'criteriu', operator: 'contine', valoare: 'prețul cel mai scăzut', nivel: 'avertisment', mesaj: 'Criteriul nu e prețul cel mai scăzut: propunerea tehnică contează la punctaj' },
];
function dinExemplu(e: (typeof exemple)[number]) { nou(); Object.assign(form, e); }
</script>

<template>
    <Head title="Verificări" />
    <AppLayout :breadcrumbs="[{ title: 'Configurare', href: '/configurare/setari' }, { title: 'Verificări', href: '/configurare/verificari' }]">
        <div class="flex max-w-5xl flex-col gap-4 p-4">
            <div>
                <h1 class="text-xl font-semibold">Verificări proprii</h1>
                <p class="text-sm text-muted-foreground">
                    Reguli ale firmei, rulate la fiecare generare, pe lângă verificările predefinite. O regulă spune cum <b>trebuie</b> să fie un câmp; dacă nu e așa, apare mesajul tău,
                    ca <span class="text-red-700">blocant</span> (pachetul nu poate fi validat) sau <span class="text-amber-700">avertisment</span>. Pragurile verificărilor predefinite se schimbă din Setări.
                </p>
            </div>
            <div v-if="page.props.flash?.success" class="rounded-lg border border-green-200 bg-green-50 p-3 text-sm text-green-900">{{ page.props.flash.success }}</div>

            <table v-if="reguli.length" class="w-full text-sm">
                <thead class="text-left text-muted-foreground"><tr><th class="py-1">Activă</th><th>Regula</th><th>Nivel</th><th>Mesaj</th><th>Tip ofertă</th><th></th></tr></thead>
                <tbody>
                    <tr v-for="r in reguli" :key="r.id" class="border-t align-top" :class="r.activ ? '' : 'opacity-50'">
                        <td class="py-2"><input type="checkbox" :checked="r.activ" class="size-4" @change="comuta(r)" /></td>
                        <td class="py-2 font-mono text-xs">{{ descriere(r) }}</td>
                        <td :class="r.nivel === 'blocant' ? 'text-red-700' : 'text-amber-700'">{{ r.nivel }}</td>
                        <td>{{ r.mesaj }}</td>
                        <td>{{ seturi.find((s) => s.id === r.template_set_id)?.nume ?? 'toate' }}</td>
                        <td class="text-right"><Button variant="ghost" size="sm" @click="editeaza(r)"><Pencil class="size-4" /></Button><Button variant="ghost" size="sm" @click="sterge(r)"><Trash2 class="size-4" /></Button></td>
                    </tr>
                </tbody>
            </table>

            <div v-if="editat === null" class="flex flex-wrap items-center gap-2 text-sm">
                <Button size="sm" @click="nou"><Plus class="size-4" /> Verificare nouă</Button>
                <span class="text-muted-foreground">sau pornește de la un exemplu:</span>
                <button v-for="e in exemple" :key="e.mesaj" class="rounded-full border px-3 py-1 hover:bg-muted" @click="dinExemplu(e)">{{ e.mesaj }}</button>
            </div>
            <div v-else class="grid gap-2 rounded-xl border-2 border-primary/30 p-4 text-sm">
                <div class="grid items-end gap-2 md:grid-cols-[1fr_14rem_10rem]">
                    <label class="grid gap-1">Câmpul<select v-model="form.camp" class="h-9 rounded-md border bg-transparent px-2"><option v-for="(d, k) in campuri" :key="k" :value="k">{{ k }} – {{ d.slice(0, 60) }}</option></select></label>
                    <label class="grid gap-1">trebuie să fie<select v-model="form.operator" class="h-9 rounded-md border bg-transparent px-2"><option v-for="(et, k) in operatori" :key="k" :value="k">{{ et }}</option></select></label>
                    <label v-if="!faraValoare.includes(form.operator)" class="grid gap-1">Valoarea<Input v-model="form.valoare" /></label>
                </div>
                <div class="grid items-end gap-2 md:grid-cols-[10rem_1fr_14rem]">
                    <label class="grid gap-1">Nivel<select v-model="form.nivel" class="h-9 rounded-md border bg-transparent px-2"><option value="avertisment">avertisment</option><option value="blocant">blocant</option></select></label>
                    <label class="grid gap-1">Mesajul afișat când regula nu e respectată<Input v-model="form.mesaj" /></label>
                    <label class="grid gap-1">Se aplică la<select v-model="form.template_set_id" class="h-9 rounded-md border bg-transparent px-2"><option :value="null">toate tipurile de ofertă</option><option v-for="s in seturi" :key="s.id" :value="s.id">{{ s.nume }}</option></select></label>
                </div>
                <InputError :message="form.errors.mesaj || form.errors.camp || form.errors.operator" />
                <div class="flex gap-2"><Button :disabled="form.processing || !form.mesaj" @click="salveaza">Salvează</Button><Button variant="ghost" @click="editat = null">Renunță</Button></div>
            </div>
        </div>
    </AppLayout>
</template>
