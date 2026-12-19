<script setup lang="ts">
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle, SheetTrigger } from '@/components/ui/sheet';
import { ajutorImplicit, ajutorPagini } from '@/lib/ajutorContext';
import { Link, usePage } from '@inertiajs/vue3';
import { AlertTriangle, BookOpen, CircleHelp } from 'lucide-vue-next';
import { computed } from 'vue';

// Butonul „Ajutor” din bara de sus, pe fiecare pagină: ce e pagina curentă și ce faci pe ea, pas cu pas.
const page = usePage();
const a = computed(() => ajutorPagini[page.component] ?? ajutorImplicit);
const ghid = computed(() => route('ajutor.ghid') + (a.value.ancora ? '#' + a.value.ancora : ''));
</script>

<template>
    <Sheet>
        <SheetTrigger as-child>
            <button
                type="button"
                class="inline-flex items-center gap-1.5 rounded-full border border-blue-300 bg-blue-50 px-3 py-1 text-sm font-medium text-blue-800 hover:bg-blue-100 dark:border-blue-800 dark:bg-blue-950 dark:text-blue-200"
                title="Ce fac pe această pagină?"
            >
                <CircleHelp class="size-4" /> Ajutor
            </button>
        </SheetTrigger>
        <SheetContent side="right" class="w-full overflow-y-auto sm:max-w-md">
            <SheetHeader>
                <SheetTitle class="flex items-center gap-2"><CircleHelp class="size-5 text-blue-700" /> {{ a.titlu }}</SheetTitle>
                <SheetDescription class="text-sm leading-relaxed text-foreground">{{ a.ceEste }}</SheetDescription>
            </SheetHeader>
            <div class="mt-4 flex flex-col gap-4 px-4 text-sm leading-relaxed">
                <div>
                    <h3 class="mb-2 font-semibold">Ce faci aici, pas cu pas</h3>
                    <ol class="flex flex-col gap-2">
                        <li v-for="(p, i) in a.pasi" :key="i" class="flex gap-2">
                            <span
                                class="mt-0.5 flex size-5 shrink-0 items-center justify-center rounded-full bg-blue-100 text-xs font-semibold text-blue-800"
                                >{{ i + 1 }}</span
                            >
                            <span>{{ p.replace(/^\d+\.\s*/, '') }}</span>
                        </li>
                    </ol>
                </div>
                <div v-if="a.atentie?.length" class="rounded-lg border border-amber-300 bg-amber-50 p-3 text-amber-900">
                    <h3 class="mb-1 flex items-center gap-1 font-semibold"><AlertTriangle class="size-4" /> Atenție</h3>
                    <ul class="list-disc space-y-1 pl-5">
                        <li v-for="(x, i) in a.atentie" :key="i">{{ x }}</li>
                    </ul>
                </div>
                <Link :href="ghid" class="inline-flex items-center gap-2 rounded-lg border p-3 font-medium hover:bg-muted">
                    <BookOpen class="size-4" /> Ghidul complet: cum funcționează platforma, pas cu pas
                </Link>
            </div>
        </SheetContent>
    </Sheet>
</template>
