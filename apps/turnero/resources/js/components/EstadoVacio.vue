<script setup lang="ts">
import Icono, { type NombreIcono } from '@/components/Icono.vue';

// Qué mostrar cuando una lista no tiene datos: una insignia con icono que dice "esto está
// bien, solo no hay nada aún", qué pasa y, si aplica, qué hacer (slot).
withDefaults(
    defineProps<{
        titulo: string;
        detalle?: string;
        icono?: NombreIcono;
        tono?: 'huv' | 'exito' | 'pausa';
        compacto?: boolean;
    }>(),
    { detalle: undefined, icono: 'reloj', tono: 'huv', compacto: false },
);

const tonos = {
    huv: { aro: 'bg-huv-suave/60', insignia: 'bg-huv-suave text-huv' },
    exito: { aro: 'bg-exito-suave/60', insignia: 'bg-exito-suave text-exito' },
    pausa: { aro: 'bg-pausa-suave/60', insignia: 'bg-pausa-suave text-pausa' },
} as const;
</script>

<template>
    <div class="flex animate-aparece flex-col items-center text-center" :class="compacto ? 'gap-2 px-4 py-6' : 'gap-3 px-6 py-10'">
        <span aria-hidden="true" class="flex items-center justify-center rounded-full" :class="[tonos[tono].aro, compacto ? 'size-16' : 'size-20']">
            <span class="flex items-center justify-center rounded-full" :class="[tonos[tono].insignia, compacto ? 'size-11' : 'size-14']">
                <Icono :nombre="icono" :tamano="compacto ? 22 : 28" />
            </span>
        </span>
        <p class="text-base font-semibold">{{ titulo }}</p>
        <p v-if="detalle" class="max-w-sm text-sm leading-relaxed text-tenue">{{ detalle }}</p>
        <div v-if="$slots.default" class="mt-2"><slot /></div>
    </div>
</template>
