<script setup lang="ts">
import { Button } from '@/components/ui/button';
import { ArrowDown, ArrowUp, ArrowUpDown, Filter } from 'lucide-vue-next';
import { onBeforeUnmount, onMounted, ref } from 'vue';

/** Antet de coloană: clic pe titlu sortează (crescător → descrescător), pâlnia deschide filtrul coloanei. */
const props = defineProps<{
    titlu: string;
    camp: string;
    sortare: string;
    dir: 'asc' | 'desc';
    activ: boolean; // filtrul coloanei e aplicat
    deschis: boolean;
    dreapta?: boolean;
}>();
const emit = defineEmits<{ sorteaza: [camp: string]; comuta: [camp: string | null]; aplica: []; sterge: [] }>();

const radacina = ref<HTMLElement | null>(null);
function laClicInAfara(e: MouseEvent) {
    if (props.deschis && radacina.value && !radacina.value.contains(e.target as Node)) emit('comuta', null);
}
onMounted(() => document.addEventListener('mousedown', laClicInAfara));
onBeforeUnmount(() => document.removeEventListener('mousedown', laClicInAfara));

const titluSortare = () =>
    props.sortare !== props.camp
        ? `Sortează după ${props.titlu.toLowerCase()}`
        : props.dir === 'asc'
          ? 'Sortat crescător – clic pentru descrescător'
          : 'Sortat descrescător – clic pentru crescător';
</script>

<template>
    <th ref="radacina" class="relative p-3" :class="dreapta ? 'text-right' : 'text-left'">
        <div class="flex items-center gap-1" :class="dreapta ? 'justify-end' : ''">
            <button
                type="button"
                class="inline-flex items-center gap-1 rounded px-1 text-left hover:bg-muted"
                :title="titluSortare()"
                @click="emit('sorteaza', camp)"
            >
                {{ titlu }}
                <ArrowUp v-if="sortare === camp && dir === 'asc'" class="size-4 shrink-0 text-primary" />
                <ArrowDown v-else-if="sortare === camp && dir === 'desc'" class="size-4 shrink-0 text-primary" />
                <ArrowUpDown v-else class="size-4 shrink-0 text-muted-foreground/60" />
            </button>
            <button
                type="button"
                class="rounded p-1 hover:bg-muted"
                :class="activ ? 'text-primary' : 'text-muted-foreground/60'"
                :title="`Filtrează după ${titlu.toLowerCase()}`"
                :aria-label="`Filtru ${titlu}`"
                @click="emit('comuta', deschis ? null : camp)"
            >
                <Filter class="size-4" :class="{ 'fill-current': activ }" />
            </button>
        </div>
        <form
            v-if="deschis"
            class="absolute top-full z-20 mt-1 flex w-64 flex-col gap-2 rounded-lg border bg-background p-3 text-left text-sm font-normal shadow-lg"
            :class="dreapta ? 'right-0' : 'left-0'"
            @submit.prevent="emit('aplica')"
        >
            <slot />
            <div class="mt-1 flex items-center justify-between">
                <button type="button" class="text-muted-foreground underline" @click="emit('sterge')">Șterge filtrul</button>
                <Button type="submit" size="sm">Aplică</Button>
            </div>
        </form>
    </th>
</template>
