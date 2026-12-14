<script setup lang="ts">
import { computed } from 'vue';

// Insignia de estado del turno. Cada estado lleva símbolo además de color (DESIGN.md §2).
export type Estado = 'pendiente' | 'llamado' | 'atendiendo' | 'atendido' | 'aplazado' | 'transferido' | 'prioritario' | 'cancelado';

const props = defineProps<{ estado: Estado }>();

const estilos: Record<Estado, { texto: string; simbolo: string; clase: string }> = {
    pendiente: { texto: 'En espera', simbolo: '○', clase: 'bg-white text-tenue ring-1 ring-borde' },
    llamado: { texto: 'Llamado', simbolo: '●', clase: 'bg-naranja-suave text-naranja-tinta' },
    atendiendo: { texto: 'En atención', simbolo: '◐', clase: 'bg-huv-suave text-huv' },
    atendido: { texto: 'Atendido', simbolo: '✓', clase: 'bg-exito-suave text-exito' },
    aplazado: { texto: 'Aplazado', simbolo: '‖', clase: 'bg-pausa-suave text-pausa' },
    transferido: { texto: 'Transferido', simbolo: '→', clase: 'bg-huv-suave text-huv-oscuro' },
    cancelado: { texto: 'Cancelado', simbolo: '✕', clase: 'bg-fondo text-tenue ring-1 ring-borde' },
    prioritario: { texto: 'Prioritario', simbolo: '★', clase: 'bg-naranja font-bold text-[#1b0d02]' },
};

const estilo = computed(() => estilos[props.estado]);
</script>

<template>
    <span class="inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-sm font-semibold whitespace-nowrap" :class="estilo.clase">
        <span aria-hidden="true">{{ estilo.simbolo }}</span>
        {{ estilo.texto }}
    </span>
</template>
