<script setup lang="ts">
import { computed, onUnmounted, ref } from 'vue';
import Boton from '@/components/Boton.vue';
import Icono from '@/components/Icono.vue';
import { useFeature } from '@/composables/useFeature';
import type { TurnoEnCurso } from '@/types/estacion';

// Panel principal de la estación (DESIGN.md §1 y §7): el turno que se atiende se ve antes que
// todo lo demás. Inspirado en la estación de Fisiatría: panel azul, turno grande al centro,
// cronómetro arriba y los datos de la caja abajo.
//
// Sin turno, el panel dice qué sigue: si hay una sola forma de llamar (un servicio o la cola
// general) ofrece «Llamar siguiente» aquí mismo; si hay varios servicios, indica elegir uno.
const props = withDefaults(
    defineProps<{
        turno: TurnoEnCurso | null;
        enviando: string | null;
        numeroCaja: number;
        puedeTransferir?: boolean;
        atendidosHoy: number;
        enEspera: number;
        // Llamado rápido desde el panel; null si hay que elegir servicio en la lista.
        rapido: { clave: string; texto: string; disponible: boolean } | null;
        bloqueado: boolean;
        liberando: boolean;
    }>(),
    { puedeTransferir: false },
);
defineEmits<{ atender: []; aplazar: []; rellamar: []; transferir: []; rapido: []; cambiar: []; liberar: [] }>();

// Volver a anunciar en la TV (F4-Q10): solo en sedes con la bandera `recall`.
const rellamar = useFeature('recall');

// Reloj desde el llamado, para que el asesor sepa cuánto lleva.
const ahora = ref(Date.now());
const reloj = setInterval(() => (ahora.value = Date.now()), 1000);
onUnmounted(() => clearInterval(reloj));

const transcurrido = computed(() => {
    if (!props.turno?.llamado_en) {
        return '0:00';
    }
    const segundos = Math.max(0, Math.floor((ahora.value - new Date(props.turno.llamado_en).getTime()) / 1000));
    return `${Math.floor(segundos / 60)}:${String(segundos % 60).padStart(2, '0')}`;
});
</script>

<template>
    <section class="panel-azul relative flex flex-1 flex-col lg:min-h-0 overflow-hidden rounded-3xl text-white shadow-superficie-alta" aria-labelledby="t-actual">
        <span aria-hidden="true" class="pointer-events-none absolute -top-24 -right-24 size-64 rounded-full bg-white/10"></span>
        <span aria-hidden="true" class="pointer-events-none absolute -bottom-28 -left-24 size-64 rounded-full bg-white/[0.07]"></span>

        <!-- Encabezado: caja y cronómetro -->
        <header class="relative flex items-center justify-between gap-3 px-7 pt-6">
            <h2 id="t-actual" class="text-sm font-semibold tracking-[0.12em] text-white/75 uppercase">{{ turno ? 'Atendiendo' : 'Su ventanilla' }} · Caja {{ numeroCaja }}</h2>
            <span v-if="turno" class="flex items-center gap-1.5 rounded-full bg-white/12 px-3 py-1 text-sm font-semibold tabular-nums" aria-live="off">
                <Icono nombre="reloj" :tamano="16" />{{ transcurrido }}
            </span>
        </header>

        <!-- Centro -->
        <div class="relative flex flex-1 flex-col items-center justify-center gap-3 px-7 py-8 text-center">
            <template v-if="turno">
                <div :key="turno.id" class="flex animate-aparece flex-col items-center gap-3">
                    <span v-if="turno.prioritario" class="rounded-full bg-naranja px-4 py-1 text-sm font-bold tracking-wide text-[#1b0d02] uppercase">Prioritario</span>
                    <span class="text-sm font-semibold tracking-[0.2em] text-white/70 uppercase">Turno</span>
                    <span class="font-display text-[88px] leading-none font-bold tracking-[-0.02em] whitespace-nowrap tabular-nums">{{ turno.codigo }}</span>
                    <span class="text-2xl font-semibold text-white/90">{{ turno.servicio }}</span>
                </div>
            </template>
            <template v-else>
                <span class="grid size-16 place-items-center rounded-2xl bg-white/12" aria-hidden="true"><Icono nombre="ticket" :tamano="30" /></span>
                <p class="font-display text-3xl font-bold">{{ bloqueado ? 'Fuera de la ventanilla' : 'Listo para atender' }}</p>
                <p class="max-w-xs text-[15px] text-white/80">
                    <template v-if="bloqueado">Vuelva a la ventanilla para llamar turnos.</template>
                    <template v-else-if="enEspera === 0">No hay nadie esperando en sus servicios. Apenas llegue alguien lo verá en la lista.</template>
                    <template v-else-if="rapido">Hay {{ enEspera }} {{ enEspera === 1 ? 'persona esperando' : 'personas esperando' }}.</template>
                    <template v-else>Hay {{ enEspera }} en espera. Elija en la lista de qué servicio llamar el siguiente.</template>
                </p>
            </template>
        </div>

        <!-- Acciones -->
        <div class="relative flex flex-col gap-3 px-7 pb-6">
            <template v-if="turno">
                <div class="grid grid-cols-2 gap-3">
                    <Boton variante="exito" tamano="lg" ancho :cargando="enviando === 'atender'" :deshabilitado="enviando !== null" @click="$emit('atender')">
                        <Icono nombre="check" :tamano="22" />Atendido
                    </Boton>
                    <Boton variante="suave" tamano="lg" ancho :cargando="enviando === 'aplazar'" :deshabilitado="enviando !== null" @click="$emit('aplazar')">Aplazar</Boton>
                </div>
                <div v-if="rellamar || puedeTransferir" class="grid gap-3" :class="{ 'grid-cols-2': rellamar && puedeTransferir }">
                    <Boton v-if="rellamar" variante="secundario" ancho :cargando="enviando === 'rellamar'" :deshabilitado="enviando !== null" @click="$emit('rellamar')">
                        <Icono nombre="voz" :tamano="18" />Anunciar otra vez
                    </Boton>
                    <Boton v-if="puedeTransferir" variante="secundario" ancho :deshabilitado="enviando !== null" @click="$emit('transferir')">Transferir</Boton>
                </div>
                <p class="text-center text-sm text-white/70">Cuando termine, marque <strong class="text-white">Atendido</strong>. Si la persona no llegó, <strong class="text-white">Aplazar</strong>.</p>
            </template>
            <Boton
                v-else-if="rapido && !bloqueado"
                variante="secundario"
                tamano="lg"
                ancho
                :cargando="enviando === rapido.clave"
                :deshabilitado="!rapido.disponible || enviando !== null"
                @click="$emit('rapido')"
            >
                {{ rapido.disponible ? rapido.texto : 'Sin turnos en espera' }}
            </Boton>
        </div>

        <!-- Pie: la caja -->
        <footer class="relative flex flex-wrap items-center justify-between gap-3 border-t border-white/12 bg-black/10 px-7 py-4">
            <span class="flex flex-wrap gap-2 text-sm">
                <span class="rounded-full bg-white/12 px-3 py-1 font-semibold tabular-nums">{{ atendidosHoy }} atendidos hoy</span>
                <span class="rounded-full bg-white/12 px-3 py-1 font-semibold tabular-nums">{{ enEspera }} en espera</span>
            </span>
            <span class="flex gap-1">
                <button
                    type="button"
                    class="pulsable rounded-lg px-3 py-2 text-sm font-semibold text-white/85 hover:bg-white/10 hover:text-white disabled:cursor-not-allowed disabled:opacity-50"
                    :disabled="Boolean(turno)"
                    :title="turno ? 'Termine el turno actual para cambiar de caja' : undefined"
                    @click="$emit('cambiar')"
                >
                    Cambiar caja
                </button>
                <button
                    type="button"
                    class="pulsable rounded-lg px-3 py-2 text-sm font-semibold text-white/85 hover:bg-white/10 hover:text-white disabled:cursor-not-allowed disabled:opacity-50"
                    :disabled="Boolean(turno) || liberando"
                    :aria-busy="liberando || undefined"
                    @click="$emit('liberar')"
                >
                    {{ liberando ? 'Liberando…' : 'Liberar caja' }}
                </button>
            </span>
        </footer>
    </section>
</template>

<style scoped>
.panel-azul {
    background: linear-gradient(135deg, var(--color-huv) 0%, #0a5bb8 100%);
}
</style>
