<script setup lang="ts">
// Cifra destacada de un tablero: rótulo, número y una línea de contexto.
withDefaults(defineProps<{ rotulo: string; valor: string | number; detalle?: string; destacada?: boolean }>(), { detalle: undefined, destacada: false });
</script>

<template>
    <div class="flex flex-col gap-1 rounded-2xl px-6 py-5" :class="destacada ? 'bg-huv text-white' : 'border border-borde bg-white'">
        <dt class="text-sm font-semibold tracking-wide uppercase" :class="destacada ? 'text-white/80' : 'text-tenue'">{{ rotulo }}</dt>
        <dd class="font-display text-4xl leading-tight font-bold whitespace-nowrap tabular-nums" :class="destacada ? '' : 'text-huv'">{{ valor }}</dd>
        <dd v-if="detalle" class="text-sm" :class="destacada ? 'text-white/80' : 'text-tenue'">{{ detalle }}</dd>
    </div>
</template>
