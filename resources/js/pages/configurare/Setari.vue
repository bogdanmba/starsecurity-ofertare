<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/AppLayout.vue';
import { Head, useForm, usePage } from '@inertiajs/vue3';
import { RotateCcw } from 'lucide-vue-next';

interface Setare {
    cheie: string;
    eticheta: string;
    unitate: string;
    tip: 'numar' | 'text' | 'lista' | 'lista_text';
    valoare: any;
    implicit: any;
}
const props = defineProps<{ grupuri: Record<string, Setare[]>; campuri: Record<string, string> }>();
const page = usePage<{ flash: { success?: string } }>();

const initial: Record<string, any> = {};
for (const g of Object.values(props.grupuri))
    for (const s of g)
        initial[s.cheie] = s.tip === 'lista' ? [...(s.valoare ?? [])] : s.tip === 'lista_text' ? (s.valoare ?? []).join('\n') : s.valoare;
const form = useForm<{ valori: Record<string, any> }>({ valori: initial });

const salveaza = () => form.put(route('configurare.setari.update'), { preserveScroll: true });
const implicit = (s: Setare) =>
    (form.valori[s.cheie] = s.tip === 'lista' ? [...(s.implicit ?? [])] : s.tip === 'lista_text' ? (s.implicit ?? []).join('\n') : s.implicit);
const modificat = (s: Setare) => JSON.stringify(form.valori[s.cheie]) !== JSON.stringify(s.implicit);
function comuta(cheie: string, camp: string) {
    const l: string[] = form.valori[cheie];
    const i = l.indexOf(camp);
    if (i >= 0) l.splice(i, 1);
    else l.push(camp);
}
</script>

<template>
    <Head title="Setări" />
    <AppLayout
        :breadcrumbs="[
            { title: 'Configurare', href: '/configurare/setari' },
            { title: 'Setări', href: '/configurare/setari' },
        ]"
    >
        <div class="flex max-w-4xl flex-col gap-6 p-4">
            <div>
                <h1 class="text-xl font-semibold">Setări</h1>
                <p class="text-sm text-muted-foreground">
                    Valorile folosite la calcule și verificări. Se aplică imediat la toate licitațiile noi și la următoarea generare a celor
                    existente. Butonul <RotateCcw class="inline size-3" /> revine la valoarea implicită.
                </p>
            </div>
            <div v-if="page.props.flash?.success" class="rounded-lg border border-green-200 bg-green-50 p-3 text-sm text-green-900">
                {{ page.props.flash.success }}
            </div>

            <section v-for="(setari, grup) in grupuri" :key="grup" class="flex flex-col gap-2">
                <h2 class="text-lg font-semibold">{{ grup }}</h2>
                <div v-for="s in setari" :key="s.cheie" class="grid items-start gap-2 border-b py-2 text-sm md:grid-cols-[1fr_16rem_2rem]">
                    <div>
                        <div class="font-medium">{{ s.eticheta }}</div>
                        <div v-if="s.tip !== 'lista' && s.tip !== 'lista_text'" class="text-xs text-muted-foreground">
                            implicit: {{ s.implicit }} {{ s.unitate }}<span v-if="modificat(s)" class="ml-1 text-blue-700">· modificat</span>
                        </div>
                    </div>
                    <div v-if="s.tip === 'numar'" class="flex items-center gap-2">
                        <Input v-model="form.valori[s.cheie]" type="number" step="0.01" min="0" class="text-right" /><span
                            class="w-28 text-xs text-muted-foreground"
                            >{{ s.unitate }}</span
                        >
                    </div>
                    <Input v-else-if="s.tip === 'text'" v-model="form.valori[s.cheie]" />
                    <textarea
                        v-else-if="s.tip === 'lista_text'"
                        v-model="form.valori[s.cheie]"
                        rows="4"
                        class="rounded-md border bg-transparent px-3 py-2 text-sm"
                    ></textarea>
                    <div v-else class="flex flex-wrap gap-1 md:col-span-1">
                        <button
                            v-for="(d, k) in campuri"
                            :key="k"
                            type="button"
                            :title="d"
                            class="rounded border px-1.5 py-0.5 font-mono text-xs"
                            :class="form.valori[s.cheie].includes(k) ? 'border-amber-400 bg-amber-100' : 'text-muted-foreground'"
                            @click="comuta(s.cheie, k as string)"
                        >
                            {{ k }}
                        </button>
                    </div>
                    <Button variant="ghost" size="sm" title="Revino la implicit" @click="implicit(s)"><RotateCcw class="size-4" /></Button>
                    <InputError class="md:col-span-3" :message="(form.errors as any)[`valori.${s.cheie}`]" />
                </div>
                <p v-if="grup === 'Fișa procedurii'" class="text-xs text-muted-foreground">
                    Câmpurile marcate (galben) trebuie bifate „Verificat” de om înainte de generare. Click pe un câmp ca să-l adaugi sau să-l scoți.
                </p>
            </section>

            <div class="sticky bottom-0 flex gap-2 border-t bg-background py-3">
                <Button :disabled="form.processing || !form.isDirty" @click="salveaza">Salvează setările</Button>
                <Button variant="ghost" :disabled="!form.isDirty" @click="form.reset()">Renunță la modificări</Button>
            </div>
        </div>
    </AppLayout>
</template>
