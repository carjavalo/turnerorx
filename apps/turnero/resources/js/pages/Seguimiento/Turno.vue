<script setup lang="ts">
import { Head, usePage } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import { usePolling } from '@/composables/usePolling';
import { api } from '@/lib/api';
import type { TurnoSeguimiento } from '@/types/estacion';

// Seguimiento del turno en el celular (F4-Q04, F4-D05): lo abre el QR del ticket y se
// actualiza solo. Cuando el turno termina deja de consultar. Al ser llamado, vibra.
const props = defineProps<{ turno: TurnoSeguimiento; consulta: string }>();

const page = usePage();
const turno = ref<TurnoSeguimiento>(props.turno);
const terminado = (t: TurnoSeguimiento): boolean => t.estado === 'atendido' || t.estado === 'cancelado';

const polling = usePolling<TurnoSeguimiento>((signal) => api.get<TurnoSeguimiento>(props.consulta, { signal, ignorarSesion: true }), {
    intervaloMs: page.props.polling.movil * 1000,
    inmediato: false,
    maxEsperaMs: 60_000,
});
if (terminado(turno.value)) {
    polling.detener();
}

watch(polling.datos, (datos) => {
    if (!datos) {
        return;
    }
    if (datos.estado === 'llamado' && turno.value.estado !== 'llamado' && 'vibrate' in navigator) {
        navigator.vibrate([300, 150, 300]);
    }
    turno.value = datos;
    if (terminado(datos)) {
        polling.detener();
    }
});

// La firma vence al terminar el día del turno: el servidor responde 403 y se deja de consultar.
const vencido = computed(() => polling.error.value?.code === 'forbidden');
watch(vencido, (si) => si && polling.detener());

const mensaje = computed(() => {
    const t = turno.value;
    switch (t.estado) {
        case 'pendiente':
            return t.delante === 0 ? 'Usted es el siguiente.' : `Hay ${t.delante} turno${t.delante === 1 ? '' : 's'} antes que usted.`;
        case 'llamado':
            return `Lo están llamando: diríjase a la caja ${t.caja ?? ''}.`;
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
        <div
            class="flex w-full max-w-sm flex-col items-center gap-2 rounded-[30px] px-6 pt-8 pb-7 shadow-hundido transition-colors duration-500"
            :class="turno.estado === 'llamado' ? 'bg-naranja-suave' : 'bg-[#dfe6ef]'"
        >
            <span v-if="turno.prioritario" class="rounded-full bg-naranja px-4 py-1 text-sm font-bold text-[#1b0d02] uppercase">Prioritario</span>
            <span class="font-display text-7xl leading-none font-bold text-huv tabular-nums">{{ turno.codigo }}</span>
            <span class="text-lg font-semibold">{{ turno.servicio }}</span>
        </div>
        <p class="max-w-sm text-2xl leading-snug font-semibold" :class="turno.estado === 'llamado' ? 'text-naranja-texto' : 'text-huv'" role="status" aria-live="polite">
            {{ mensaje }}
        </p>
        <p v-if="vencido" class="text-[15px] text-tenue">Este enlace ya venció.</p>
        <p v-else-if="!terminado(turno)" class="text-[15px] text-tenue">Esta página se actualiza sola. Déjela abierta y esté atento.</p>
    </main>
</template>
