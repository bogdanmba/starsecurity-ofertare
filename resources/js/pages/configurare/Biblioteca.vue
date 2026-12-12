<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/AppLayout.vue';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { Pencil, Plus, Trash2 } from 'lucide-vue-next';
import { computed, ref } from 'vue';

interface Text { id: number; categorie: string; titlu: string; continut: string; ordine: number }
const props = defineProps<{ texte: Text[]; categorii: Record<string, string>; campuri: string[] }>();
const page = usePage<{ flash: { success?: string } }>();

const filtru = ref<string>('');
const vizibile = computed(() => props.texte.filter((t) => !filtru.value || t.categorie === filtru.value));

const editat = ref<number | null>(null);
const form = useForm({ categorie: 'consemn', titlu: '', continut: '', ordine: 0 });
function nou(cat?: string) {
    editat.value = 0;
    form.reset();
    form.clearErrors();
    form.categorie = cat || filtru.value || 'consemn';
}
function editeaza(t: Text) {
    editat.value = t.id;
    form.categorie = t.categorie;
    form.titlu = t.titlu;
    form.continut = t.continut;
    form.ordine = t.ordine;
}
function salveaza() {
    const opt = { preserveScroll: true, onSuccess: () => (editat.value = null) };
    if (editat.value) form.put(route('configurare.biblioteca.update', editat.value), opt);
    else form.post(route('configurare.biblioteca.store'), opt);
}
const sterge = (t: Text) => confirm(`Ștergi textul „${t.titlu}”?`) && router.delete(route('configurare.biblioteca.destroy', t.id), { preserveScroll: true });
const insereaza = (c: string) => (form.continut += `{${c}}`);
</script>

<template>
    <Head title="Biblioteca de texte" />
    <AppLayout :breadcrumbs="[{ title: 'Configurare', href: '/configurare/setari' }, { title: 'Biblioteca de texte', href: '/configurare/biblioteca' }]">
        <div class="flex max-w-5xl flex-col gap-4 p-4">
            <div>
                <h1 class="text-xl font-semibold">Biblioteca de texte</h1>
                <p class="text-sm text-muted-foreground">
                    Paragrafele standard ale firmei pentru propunerea tehnică. Pe fiecare licitație, în tabul „3. Texte”, le inserezi cu un click și le ajustezi.
                    <b>{camp}</b> se completează automat din fișa licitației (ex. <code>{obiectiv_denumire}</code>, <code>{interventie_minute}</code>, <code>{firma_denumire}</code>).
                    Textul dintre paranteze drepte, ca <code>[adresa]</code>, e de completat de mână: aplicația nu generează pachetul cât timp rămâne așa.
                </p>
            </div>
            <div v-if="page.props.flash?.success" class="rounded-lg border border-green-200 bg-green-50 p-3 text-sm text-green-900">{{ page.props.flash.success }}</div>

            <div class="flex flex-wrap items-center gap-2 text-sm">
                <button class="rounded-full border px-3 py-1" :class="!filtru ? 'bg-primary text-primary-foreground' : ''" @click="filtru = ''">Toate ({{ texte.length }})</button>
                <button v-for="(et, k) in categorii" :key="k" class="rounded-full border px-3 py-1" :class="filtru === k ? 'bg-primary text-primary-foreground' : ''" @click="filtru = k as string">
                    {{ et }} ({{ texte.filter((t) => t.categorie === k).length }})
                </button>
                <Button size="sm" class="ml-auto" @click="nou()"><Plus class="size-4" /> Text nou</Button>
            </div>

            <div v-if="editat !== null" class="grid gap-2 rounded-xl border-2 border-primary/30 p-4 text-sm">
                <div class="grid gap-2 md:grid-cols-[14rem_1fr_6rem]">
                    <label class="grid gap-1">Categoria<select v-model="form.categorie" class="h-9 rounded-md border bg-transparent px-2"><option v-for="(et, k) in categorii" :key="k" :value="k">{{ et }}</option></select></label>
                    <label class="grid gap-1">Titlu (pentru tine, nu apare în document)<Input v-model="form.titlu" /></label>
                    <label class="grid gap-1">Ordine<Input v-model.number="form.ordine" type="number" min="0" /></label>
                </div>
                <label class="grid gap-1">Textul<textarea v-model="form.continut" rows="6" class="rounded-md border bg-transparent p-2" /></label>
                <InputError :message="form.errors.titlu || form.errors.continut" />
                <details class="text-xs"><summary class="cursor-pointer text-muted-foreground">Inserează un câmp din fișă</summary>
                    <div class="mt-1 flex flex-wrap gap-1"><button v-for="c in campuri" :key="c" type="button" class="rounded border px-1.5 font-mono" @click="insereaza(c)">{{ c }}</button>
                        <button v-for="c in ['firma_denumire', 'firma_acoperire']" :key="c" type="button" class="rounded border px-1.5 font-mono" @click="insereaza(c)">{{ c }}</button></div>
                </details>
                <div class="flex gap-2"><Button :disabled="form.processing" @click="salveaza">Salvează</Button><Button variant="ghost" @click="editat = null">Renunță</Button></div>
            </div>

            <div class="grid gap-2">
                <div v-for="t in vizibile" :key="t.id" class="rounded-lg border p-3 text-sm">
                    <div class="mb-1 flex items-center gap-2">
                        <span class="rounded bg-muted px-2 py-0.5 text-xs">{{ categorii[t.categorie] ?? t.categorie }}</span>
                        <b>{{ t.titlu }}</b>
                        <span class="ml-auto flex gap-1">
                            <Button variant="ghost" size="sm" @click="editeaza(t)"><Pencil class="size-4" /></Button>
                            <Button variant="ghost" size="sm" @click="sterge(t)"><Trash2 class="size-4" /></Button>
                        </span>
                    </div>
                    <p class="whitespace-pre-line text-muted-foreground">{{ t.continut }}</p>
                </div>
                <p v-if="!vizibile.length" class="text-sm text-muted-foreground">Niciun text în această categorie.</p>
            </div>
        </div>
    </AppLayout>
</template>
