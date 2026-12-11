<script setup lang="ts">
import { computed } from 'vue';

// Botón base (DESIGN.md §2, §4, §5). Se hunde al pulsar; mientras `cargando` queda
// deshabilitado y lo anuncia con aria-busy. Para navegar, usar <Link> de Inertia.
const props = withDefaults(
    defineProps<{
        variante?: 'primario' | 'secundario' | 'exito' | 'suave' | 'fantasma' | 'peligro';
        tamano?: 'md' | 'lg' | 'xl';
        tipo?: 'button' | 'submit';
        cargando?: boolean;
        deshabilitado?: boolean;
        ancho?: boolean;
    }>(),
    { variante: 'primario', tamano: 'md', tipo: 'button', cargando: false, deshabilitado: false, ancho: false },
);

const variantes = {
    primario: 'bg-huv text-white hover:bg-huv-oscuro',
    secundario: 'border border-huv bg-white text-huv hover:bg-huv-suave',
    exito: 'bg-exito text-white hover:brightness-110',
    suave: 'bg-pausa-suave text-pausa hover:brightness-95',
    fantasma: 'bg-transparent text-tinta underline-offset-4 hover:underline',
    peligro: 'border border-naranja-texto bg-white text-naranja-texto hover:bg-naranja-suave',
} as const;

const tamanos = {
    md: 'min-h-12 rounded-[10px] px-5 text-base',
    lg: 'min-h-16 rounded-xl px-6 text-lg',
    xl: 'min-h-[120px] rounded-3xl px-10 text-3xl',
} as const;

const clases = computed(() => [variantes[props.variante], tamanos[props.tamano], props.ancho ? 'w-full' : '']);
</script>

<template>
    <button
        :type="tipo"
        :disabled="deshabilitado || cargando"
        :aria-busy="cargando || undefined"
        class="pulsable inline-flex items-center justify-center gap-2.5 font-semibold transition-colors focus-visible:ring-2 focus-visible:ring-huv/40 focus-visible:ring-offset-2 focus-visible:outline-none disabled:cursor-not-allowed disabled:opacity-60"
        :class="clases"
    >
        <span v-if="cargando" aria-hidden="true" class="size-5 animate-spin rounded-full border-2 border-current/30 border-t-current"></span>
        <slot />
    </button>
</template>
