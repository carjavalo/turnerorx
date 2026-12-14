<script setup lang="ts">
import { computed } from 'vue';

// Cifra destacada de un tablero: rótulo, número y una línea de contexto.
// Los números van grandes y las palabras («min», «s», «de») pequeñas, para que «12 min 21 s»
// quepa en la tarjeta y se lea primero la cantidad.
const props = withDefaults(defineProps<{ rotulo: string; valor: string | number; detalle?: string; destacada?: boolean }>(), {
    detalle: undefined,
    destacada: false,
});

const partes = computed(() =>
    String(props.valor)
        .split(/\s+/)
        .filter(Boolean)
        .map((texto) => ({ texto, numero: /^[\d.,:%−-]+$/.test(texto) })),
);
</script>

<template>
    <div class="flex min-w-0 flex-col gap-1.5 rounded-2xl px-5 py-4" :class="destacada ? 'bg-huv text-white shadow-superficie-alta' : 'superficie'">
        <dt class="text-[13px] font-semibold tracking-wide uppercase" :class="destacada ? 'text-white/80' : 'text-tenue'">{{ rotulo }}</dt>
        <dd class="flex flex-wrap items-baseline gap-x-1 font-display leading-none tabular-nums" :class="destacada ? '' : 'text-huv'">
            <span v-for="(p, i) in partes" :key="i" :class="p.numero ? 'text-[34px] font-bold tracking-[-0.02em]' : 'text-base font-semibold opacity-75'">{{ p.texto }}</span>
        </dd>
        <dd v-if="detalle" class="text-sm" :class="destacada ? 'text-white/80' : 'text-tenue'">{{ detalle }}</dd>
    </div>
</template>
