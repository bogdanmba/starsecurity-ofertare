<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue';
import { Head, router, usePage } from '@inertiajs/vue3';
import { Download, Upload } from 'lucide-vue-next';

interface Fisier { id: number; ordine: number; document: string; sectiune_seap: string | null; versiune: number; actualizat: string; nr_campuri: number; necunoscute: string[] }
defineProps<{ seturi: { id: number; nume: string; descriere: string | null; fisiere: Fisier[] }[] }>();
const page = usePage<{ flash: { success?: string } }>();

function incarca(f: Fisier, e: Event) {
    const file = (e.target as HTMLInputElement).files?.[0];
    if (file) router.post(route('sabloane.versiune', f.id), { fisier: file }, { forceFormData: true, preserveScroll: true });
}
</script>

<template>
    <Head title="Șabloane" />
    <AppLayout :breadcrumbs="[{ title: 'Șabloane', href: '/sabloane' }]">
        <div class="flex max-w-5xl flex-col gap-6 p-4">
            <div v-if="page.props.flash?.success" class="rounded-lg border border-green-200 bg-green-50 p-3 text-sm text-green-900">{{ page.props.flash.success }}</div>
            <p class="text-sm text-muted-foreground">
                Șabloanele sunt documente Word cu câmpuri de forma <code>${autoritate}</code>, <code>${pret_unitar}</code>. Descarcă un șablon, modifică-l în Word
                (fără să atingi câmpurile pe care le păstrezi) și încarcă-l înapoi: devine versiunea nouă. Câmpurile necunoscute aplicației sunt semnalate.
            </p>
            <section v-for="s in seturi" :key="s.id" class="flex flex-col gap-2">
                <h2 class="text-lg font-semibold">{{ s.nume }}</h2>
                <p class="text-sm text-muted-foreground">{{ s.descriere }}</p>
                <table class="w-full text-sm">
                    <thead class="text-left text-muted-foreground"><tr><th class="py-1">#</th><th>Document</th><th>Secțiunea SEAP</th><th>Versiune</th><th>Câmpuri</th><th></th></tr></thead>
                    <tbody>
                        <tr v-for="f in s.fisiere" :key="f.id" class="border-t align-top">
                            <td class="py-2">{{ String(f.ordine).padStart(2, '0') }}</td>
                            <td>{{ f.document }}<div v-if="f.necunoscute.length" class="text-xs text-amber-700">Câmpuri necunoscute: {{ f.necunoscute.join(', ') }}</div></td>
                            <td>{{ f.sectiune_seap ?? 'intern' }}</td>
                            <td>v{{ f.versiune }} · {{ f.actualizat }}</td>
                            <td>{{ f.nr_campuri }}</td>
                            <td class="flex justify-end gap-2 py-2">
                                <a :href="route('sabloane.descarca', f.id)" class="inline-flex items-center gap-1 rounded border px-2 py-1"><Download class="size-4" /> Descarcă</a>
                                <label class="inline-flex cursor-pointer items-center gap-1 rounded border px-2 py-1"><Upload class="size-4" /> Versiune nouă
                                    <input type="file" accept=".docx" class="sr-only" @change="incarca(f, $event)" /></label>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </section>
        </div>
    </AppLayout>
</template>
