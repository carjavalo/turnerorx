<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { computed } from 'vue';
import type { TurnoSeguimiento } from '@/types/estacion';

// Página del QR del ticket (F4-Q04), pensada para el celular. El seguimiento en vivo llega
// con F4-D05; por ahora muestra el estado al abrirla.
const props = defineProps<{ turno: TurnoSeguimiento }>();

const mensaje = computed(() => {
    switch (props.turno.estado) {
        case 'pendiente':
            return props.turno.delante === 0 ? 'Usted es el siguiente.' : `Hay ${props.turno.delante} turno${props.turno.delante === 1 ? '' : 's'} antes que usted.`;
        case 'llamado':
            return `Lo están llamando: diríjase a la caja ${props.turno.caja ?? ''}.`;
        case 'atendido':
            return 'Su turno ya fue atendido.';
        case 'aplazado':
            return 'Su turno fue aplazado. Acérquese a la ventanilla.';
        default:
            return 'Este turno fue cancelado.';
    }
});
</script>

<template>
    <Head :title="`Turno ${turno.codigo}`" />

    <main class="flex min-h-screen flex-col items-center gap-6 bg-fondo px-6 py-10 text-center text-tinta">
        <p class="text-sm font-semibold tracking-widest text-tenue uppercase">Hospital Universitario del Valle</p>
        <div class="flex w-full max-w-sm flex-col items-center gap-2 rounded-[30px] bg-[#dfe6ef] px-6 pt-8 pb-7 shadow-hundido">
            <span v-if="turno.prioritario" class="rounded-full bg-naranja px-4 py-1 text-sm font-bold text-[#1b0d02] uppercase">Prioritario</span>
            <span class="font-display text-7xl leading-none font-bold text-huv tabular-nums">{{ turno.codigo }}</span>
            <span class="text-lg font-semibold">{{ turno.servicio }}</span>
        </div>
        <p class="max-w-sm text-2xl leading-snug font-semibold" :class="turno.estado === 'llamado' ? 'text-naranja-texto' : 'text-huv'" role="status">
            {{ mensaje }}
        </p>
        <p class="text-[15px] text-tenue">Actualice la página para ver el estado más reciente.</p>
    </main>
</template>
