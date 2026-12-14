<script setup lang="ts">
import { computed } from 'vue';

// Ranking de una sola serie (por servicio, por asesor). Etiqueta a la izquierda, barra y
// cifra escrita a la derecha: se lee sin pasar el puntero.
const props = defineProps<{
    datos: { clave: string | number; etiqueta: string; valor: number; texto?: string }[];
    vacio?: string;
}>();

const maximo = computed(() => Math.max(1, ...props.datos.map((d) => d.valor)));
</script>

<template>
    <p v-if="datos.length === 0" class="text-[15px] text-tenue">{{ vacio ?? 'Sin datos en este periodo.' }}</p>
    <ul v-else class="flex flex-col gap-3">
        <li v-for="d in datos" :key="d.clave" class="grid grid-cols-[minmax(0,12rem)_1fr_auto] items-center gap-3">
            <span class="truncate text-[15px]" :title="d.etiqueta">{{ d.etiqueta }}</span>
            <span class="h-3 rounded-r-[4px] bg-huv-suave" aria-hidden="true">
                <span class="block h-3 rounded-r-[4px] bg-huv" :style="{ width: d.valor === 0 ? '0' : `max(3px, ${(d.valor / maximo) * 100}%)` }"></span>
            </span>
            <strong class="text-[15px] tabular-nums">{{ d.texto ?? d.valor }}</strong>
        </li>
    </ul>
</template>
