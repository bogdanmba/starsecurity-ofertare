<script setup lang="ts">
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/AppLayout.vue';
import { lei } from '@/lib/http';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { BellRing, FlaskConical, LoaderCircle, Plus } from 'lucide-vue-next';
import { onBeforeUnmount, watch } from 'vue';

interface Licitatie {
    id: number;
    titlu: string;
    status: string;
    status_eticheta: string;
    etapa_lucru: string | null;
    autoritate: string | null;
    termen: string | null;
    pret_unitar: string | null;
    actualizat: string;
    test: { corecte: number; total: number } | null;
}
const props = defineProps<{ licitatii: Licitatie[] }>();

// cât timp o licitație e în lucru (citire/generare), lista se actualizează singură
let timer: ReturnType<typeof setInterval> | null = null;
watch(
    () => props.licitatii.some((l) => l.etapa_lucru),
    (da) => {
        if (da && !timer) timer = setInterval(() => router.reload({ only: ['licitatii'] }), 3000);
        if (!da && timer) {
            clearInterval(timer);
            timer = null;
        }
    },
    { immediate: true },
);
onBeforeUnmount(() => timer && clearInterval(timer));
const page = usePage<{ radar_noi?: number }>();

const culori: Record<string, string> = {
    ciorna: 'bg-gray-100 text-gray-700',
    extragere: 'bg-blue-100 text-blue-800',
    de_aprobat: 'bg-amber-100 text-amber-800',
    validata: 'bg-green-100 text-green-800',
    depusa: 'bg-indigo-100 text-indigo-800',
    castigata: 'bg-emerald-100 text-emerald-800',
    pierduta: 'bg-red-100 text-red-700',
};
</script>

<template>
    <Head title="Licitații" />
    <AppLayout :breadcrumbs="[{ title: 'Licitații', href: '/licitatii' }]">
        <div class="flex flex-col gap-4 p-4">
            <div class="flex items-center justify-between">
                <h1 class="text-xl font-semibold">Licitații</h1>
                <div class="flex gap-2">
                    <Button as-child variant="outline"
                        ><Link :href="route('teste.index')"><FlaskConical class="size-4" /> Licitații de test</Link></Button
                    >
                    <Button as-child
                        ><Link :href="route('licitatii.create')"><Plus class="size-4" /> Licitație nouă</Link></Button
                    >
                </div>
            </div>

            <Link
                v-if="page.props.radar_noi"
                :href="route('radar.index')"
                class="flex items-center gap-3 rounded-xl border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900 hover:bg-amber-100 dark:border-amber-700 dark:bg-amber-950/40 dark:text-amber-200"
            >
                <BellRing class="size-5 shrink-0" />
                <span
                    ><b>{{ page.props.radar_noi === 1 ? 'O licitație nouă' : `${page.props.radar_noi} licitații noi` }}</b> pe Radar, în domeniile
                    urmărite. Vezi lista →</span
                >
            </Link>

            <div v-if="!licitatii.length" class="rounded-xl border p-8 text-center text-muted-foreground">
                Nicio licitație încă. Începe cu „Licitație nouă” și încarcă documentația (caiet de sarcini, fișa de date, anunțul, clarificările).
            </div>

            <div v-else class="overflow-x-auto rounded-xl border">
                <table class="w-full text-sm">
                    <thead class="bg-muted/50 text-left">
                        <tr>
                            <th class="p-3">Licitație</th>
                            <th class="p-3">Autoritate</th>
                            <th class="p-3">Termen depunere</th>
                            <th class="p-3 text-right">Preț lei/oră</th>
                            <th class="p-3">Status</th>
                            <th class="p-3">Actualizat</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="l in licitatii" :key="l.id" class="border-t hover:bg-muted/30">
                            <td class="p-3 font-medium">
                                <Link :href="route('licitatii.show', l.id)" class="hover:underline">{{ l.titlu }}</Link>
                                <span
                                    v-if="l.test"
                                    class="ml-2 rounded-full px-2 py-0.5 text-xs font-medium"
                                    :class="l.test.corecte === l.test.total ? 'bg-green-100 text-green-800' : 'bg-violet-100 text-violet-800'"
                                    :title="'Câmpuri extrase corect din cele verificate de om'"
                                    >test {{ l.test.corecte }}/{{ l.test.total }}</span
                                >
                            </td>
                            <td class="p-3">{{ l.autoritate ?? '—' }}</td>
                            <td class="p-3">{{ l.termen ?? '—' }}</td>
                            <td class="p-3 text-right tabular-nums">{{ lei(l.pret_unitar) }}</td>
                            <td class="p-3">
                                <span class="rounded-full px-2 py-0.5 text-xs font-medium" :class="culori[l.status]">{{ l.status_eticheta }}</span>
                                <span v-if="l.etapa_lucru" class="mt-1 flex max-w-64 items-start gap-1 text-xs text-blue-800 dark:text-blue-300"
                                    ><LoaderCircle class="mt-0.5 size-3 shrink-0 animate-spin" /> {{ l.etapa_lucru }}</span
                                >
                            </td>
                            <td class="p-3 text-muted-foreground">{{ l.actualizat }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </AppLayout>
</template>
