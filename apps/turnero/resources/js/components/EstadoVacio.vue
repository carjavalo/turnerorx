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

// La insignia es un hueco incrustado en la superficie (sombra hundida, como el panel del
// llamado en la TV) con el ícono adentro, del color del tono.
const tonos = {
    huv: 'bg-huv-suave text-huv',
    exito: 'bg-exito-suave text-exito',
    pausa: 'bg-pausa-suave text-pausa',
} as const;
</script>

<template>
    <div class="flex animate-aparece flex-col items-center text-center" :class="compacto ? 'gap-2 px-4 py-6' : 'gap-3 px-6 py-10'">
        <span
            aria-hidden="true"
            class="flex items-center justify-center rounded-full shadow-hundido-chico"
            :class="[tonos[tono], compacto ? 'size-16' : 'size-20']"
        >
            <Icono :nombre="icono" :tamano="compacto ? 24 : 30" class="translate-y-px drop-shadow-[0_1px_0_rgb(255_255_255/0.8)]" />
        </span>
        <p class="text-base font-semibold">{{ titulo }}</p>
        <p v-if="detalle" class="max-w-sm text-sm leading-relaxed text-tenue">{{ detalle }}</p>
        <div v-if="$slots.default" class="mt-2"><slot /></div>
    </div>
</template>
