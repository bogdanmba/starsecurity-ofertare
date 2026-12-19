<script setup lang="ts">
import { incarcare } from '@/lib/incarcare';
import { LoaderCircle } from 'lucide-vue-next';
import { computed, onBeforeUnmount, ref } from 'vue';

// Apare doar dacă lucrul durează peste ~0,4 s, ca acțiunile rapide să nu clipească.
const acum = ref(Date.now());
const t = setInterval(() => (acum.value = Date.now()), 200);
onBeforeUnmount(() => clearInterval(t));
const vizibile = computed(() => incarcare.lucrari.filter((l) => acum.value - l.start > 400));
const secunde = (start: number) => Math.floor((acum.value - start) / 1000);
</script>

<template>
    <div class="pointer-events-none fixed bottom-4 right-4 z-[60] flex w-80 flex-col gap-2" aria-live="polite">
        <div
            v-for="l in vizibile"
            :key="l.id"
            class="pointer-events-auto rounded-xl border border-blue-200 bg-white p-3 text-sm shadow-lg dark:border-blue-900 dark:bg-zinc-900"
            role="status"
        >
            <div class="flex items-center gap-2 font-medium text-blue-900 dark:text-blue-200">
                <LoaderCircle class="size-4 shrink-0 animate-spin" />
                <span class="flex-1">{{ l.mesaj }}</span>
                <span v-if="secunde(l.start) >= 3" class="text-xs tabular-nums text-muted-foreground">{{ secunde(l.start) }} s</span>
            </div>
            <div class="mt-2 h-1.5 overflow-hidden rounded-full bg-blue-100 dark:bg-blue-950">
                <div v-if="l.procent !== null" class="h-full rounded-full bg-blue-600 transition-all" :style="{ width: l.procent + '%' }" />
                <div v-else class="h-full w-1/3 animate-[nedeterminat_1.2s_ease-in-out_infinite] rounded-full bg-blue-600" />
            </div>
        </div>
    </div>
</template>
