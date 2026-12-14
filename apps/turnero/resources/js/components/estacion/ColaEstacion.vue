<script setup lang="ts">
import { computed, onUnmounted, ref } from 'vue';
import Boton from '@/components/Boton.vue';
import CampoTexto from '@/components/CampoTexto.vue';
import EstadoVacio from '@/components/EstadoVacio.vue';
import Icono from '@/components/Icono.vue';
import Tarjeta from '@/components/Tarjeta.vue';
import type { GrupoCola, TurnoAplazado } from '@/types/estacion';

// Cola en vivo de los servicios del asesor, como una tabla sencilla (igual que la estación de
// Fisiatría): servicio, cuántos esperan y un «Llamar siguiente» por fila. Cada servicio se
// despliega para ver qué turnos exactos esperan (prioritarios arriba) y llamar uno en
// particular. Arriba, llamar por código; abajo, los aplazados para volver a llamarlos.
// En escritorio la tarjeta llena el alto disponible y la lista se desplaza por dentro.
const props = withDefaults(defineProps<{ grupos: GrupoCola[]; aplazados: TurnoAplazado[]; ocupado: boolean; enviando: string | null; conCodigo?: boolean }>(), {
    conCodigo: true,
});
const emit = defineEmits<{ llamar: [grupo: GrupoCola]; volver: [turno: TurnoAplazado]; especifico: [codigo: string] }>();

// Llamar un turno por su código (F4-Q08): el paciente se acerca con su ticket.
const codigo = ref('');
function llamarEspecifico(): void {
    if (codigo.value.trim() !== '') {
        emit('especifico', codigo.value.trim().toUpperCase());
    }
}
defineExpose({ limpiarCodigo: () => (codigo.value = '') });

const total = computed(() => props.grupos.reduce((t, g) => t + g.pendientes, 0));
const aplazadosPor = computed(() => {
    const m = new Map<string, number>();
    props.aplazados.forEach((a) => m.set(a.servicio, (m.get(a.servicio) ?? 0) + 1));
    return m;
});

// Servicios desplegados (se recuerdan mientras el asesor esté en la pantalla).
const abiertos = ref(new Set<number>());
function alternar(clave: number): void {
    const nuevo = new Set(abiertos.value);
    if (nuevo.has(clave)) {
        nuevo.delete(clave);
    } else {
        nuevo.add(clave);
    }
    abiertos.value = nuevo;
}

const ahora = ref(Date.now());
const reloj = window.setInterval(() => (ahora.value = Date.now()), 30000);
onUnmounted(() => window.clearInterval(reloj));
function espera(iso: string): string {
    const minutos = Math.max(0, Math.round((ahora.value - new Date(iso).getTime()) / 60000));
    return minutos < 60 ? `${minutos} min` : `${Math.floor(minutos / 60)} h ${minutos % 60} min`;
}

function hora(iso: string | null): string {
    return iso ? new Date(iso).toLocaleTimeString('es-CO', { hour: '2-digit', minute: '2-digit' }) : '';
}
</script>

<template>
    <div class="flex flex-col gap-6 lg:min-h-0 lg:flex-1">
        <Tarjeta class="lg:min-h-0 lg:flex-1" titulo="Sus servicios" :detalle="ocupado ? 'Termine el turno actual para llamar otro.' : `${total} en espera · se actualiza solo cada pocos segundos`">
            <template v-if="conCodigo" #acciones>
                <form class="flex items-start gap-2" @submit.prevent="llamarEspecifico">
                    <CampoTexto v-model="codigo" etiqueta="Llamar por código" autocomplete="off" class="w-56" />
                    <Boton tipo="submit" variante="secundario" :cargando="enviando === 'especifico'" :deshabilitado="ocupado || enviando !== null || codigo.trim() === ''">
                        Llamar
                    </Boton>
                </form>
            </template>

            <EstadoVacio
                v-if="grupos.length === 0"
                compacto
                tono="pausa"
                icono="servicios"
                titulo="Aún no tiene servicios asignados"
                detalle="Pídale al administrador que le asigne los servicios que va a atender."
            />
            <div v-else class="-mx-2 flex min-h-0 flex-1 flex-col overflow-hidden rounded-xl">
                <div class="grid grid-cols-[minmax(0,1fr)_6.5rem_auto] items-center gap-4 bg-fondo px-4 py-2.5 text-[13px] font-semibold tracking-wide text-tenue uppercase" aria-hidden="true">
                    <span>Servicio</span>
                    <span class="text-center">En espera</span>
                    <span class="w-[11.5rem] text-right">Acción</span>
                </div>
                <ul class="flex min-h-0 flex-1 flex-col divide-y divide-[#edf0f4] overflow-y-auto">
                    <li v-for="g in grupos" :key="g.clave" class="flex flex-col">
                        <div
                            class="grid grid-cols-[minmax(0,1fr)_6.5rem_auto] items-center gap-4 px-4 py-3.5 transition-colors duration-150"
                            :class="{ 'bg-huv-suave/40': g.pendientes > 0 && !ocupado }"
                        >
                            <div class="flex min-w-0 flex-col gap-1">
                                <button
                                    type="button"
                                    class="pulsable group flex min-w-0 items-center gap-2 self-start rounded-lg py-0.5 pr-2 text-left hover:text-huv"
                                    :aria-expanded="abiertos.has(g.clave)"
                                    :aria-controls="`turnos-${g.clave}`"
                                    :title="abiertos.has(g.clave) ? 'Ocultar los turnos' : 'Ver los turnos que esperan'"
                                    @click="alternar(g.clave)"
                                >
                                    <svg
                                        aria-hidden="true"
                                        class="shrink-0 text-huv transition-transform duration-200 ease-(--ease-salida)"
                                        :class="{ 'rotate-90': abiertos.has(g.clave) }"
                                        width="18"
                                        height="18"
                                        viewBox="0 0 24 24"
                                        fill="none"
                                        stroke="currentColor"
                                        stroke-width="2.5"
                                        stroke-linecap="round"
                                        stroke-linejoin="round"
                                    >
                                        <path d="M9 5l7 7-7 7" />
                                    </svg>
                                    <span class="truncate text-[17px] font-semibold">{{ g.nombre }}</span>
                                </button>
                                <span class="flex flex-wrap items-center gap-1.5 text-[13px]">
                                    <span v-if="g.prioritarios > 0" class="rounded-full bg-naranja-suave px-2 py-0.5 font-semibold text-naranja-tinta tabular-nums">
                                        {{ g.prioritarios }} prioritario{{ g.prioritarios === 1 ? '' : 's' }}
                                    </span>
                                    <span v-if="aplazadosPor.get(g.nombre)" class="rounded-full bg-pausa-suave px-2 py-0.5 font-semibold text-pausa tabular-nums">
                                        {{ aplazadosPor.get(g.nombre) }} aplazado{{ aplazadosPor.get(g.nombre) === 1 ? '' : 's' }}
                                    </span>
                                    <template v-if="g.detalle.length > 1">
                                        <span v-for="d in g.detalle" :key="d.id" class="rounded-md bg-white px-2 py-0.5 text-tenue shadow-superficie">
                                            <span class="text-tenue">↳</span> {{ d.nombre }} <strong class="text-tinta tabular-nums">{{ d.pendientes }}</strong>
                                        </span>
                                    </template>
                                </span>
                            </div>
                            <span class="text-center font-display text-3xl font-bold tabular-nums" :class="g.pendientes ? 'text-huv' : 'text-tenue/50'">{{ g.pendientes }}</span>
                            <Boton
                                class="w-[11.5rem]"
                                :variante="g.pendientes ? 'primario' : 'suave'"
                                :cargando="enviando === `grupo-${g.clave}`"
                                :deshabilitado="ocupado || g.pendientes === 0 || enviando !== null"
                                :aria-label="`Llamar siguiente de ${g.nombre}`"
                                ancho
                                @click="$emit('llamar', g)"
                            >
                                {{ g.pendientes ? 'Llamar siguiente' : 'Sin turnos' }}
                            </Boton>
                        </div>

                        <!-- Desplegable: los turnos exactos que esperan en este servicio -->
                        <div :id="`turnos-${g.clave}`" class="desplegable grid" :class="abiertos.has(g.clave) ? 'grid-rows-[1fr]' : 'grid-rows-[0fr]'">
                            <div class="min-h-0 overflow-hidden" :inert="!abiertos.has(g.clave) || undefined">
                                <p v-if="g.turnos.length === 0" class="bg-fondo/60 px-11 py-3 text-sm text-tenue">Nadie espera en este servicio.</p>
                                <ol v-else class="flex flex-col gap-1 bg-fondo/60 py-2 pr-4 pl-11">
                                    <li v-for="(t, i) in g.turnos" :key="t.id" class="flex items-center justify-between gap-3 rounded-lg px-3 py-2 hover:bg-white">
                                        <span class="flex min-w-0 items-center gap-3">
                                            <span class="w-5 text-right text-sm text-tenue tabular-nums">{{ i + 1 }}</span>
                                            <span class="font-display text-xl font-bold text-huv tabular-nums">{{ t.codigo }}</span>
                                            <span v-if="t.prioritario" class="rounded-full bg-naranja px-2 py-0.5 text-[11px] font-bold text-[#1b0d02] uppercase">Prioritario</span>
                                            <span v-if="t.transferido" class="rounded-full bg-huv-suave px-2 py-0.5 text-[11px] font-semibold text-huv">Transferido</span>
                                            <span class="truncate text-sm text-tenue">
                                                <template v-if="g.detalle.length > 1">{{ t.servicio }} · </template>espera {{ espera(t.desde) }}
                                            </span>
                                        </span>
                                        <button
                                            type="button"
                                            class="pulsable shrink-0 rounded-lg px-3 py-1.5 text-sm font-semibold text-huv hover:bg-huv-suave disabled:cursor-not-allowed disabled:opacity-50"
                                            :disabled="ocupado || enviando !== null"
                                            :aria-label="`Llamar el turno ${t.codigo}`"
                                            @click="$emit('especifico', t.codigo)"
                                        >
                                            Llamar
                                        </button>
                                    </li>
                                    <li v-if="g.pendientes > g.turnos.length" class="px-3 py-1.5 text-sm text-tenue">y {{ g.pendientes - g.turnos.length }} más en espera</li>
                                </ol>
                            </div>
                        </div>
                    </li>
                </ul>
            </div>
        </Tarjeta>

        <Tarjeta v-if="aplazados.length" titulo="Aplazados" :detalle="`${aplazados.length} de hoy en sus servicios. Llámelos de nuevo cuando la persona vuelva.`">
            <ul class="flex flex-col divide-y divide-[#edf0f4]">
                <li v-for="a in aplazados" :key="a.id" class="flex flex-wrap items-center justify-between gap-3 py-3">
                    <span class="flex items-center gap-4">
                        <span class="grid size-10 place-items-center rounded-xl bg-pausa-suave text-pausa" aria-hidden="true"><Icono nombre="reloj" :tamano="20" /></span>
                        <span class="flex flex-col">
                            <span class="font-display text-2xl font-bold text-huv tabular-nums">{{ a.codigo }}</span>
                            <span class="text-sm text-tenue">{{ a.servicio }} · aplazado a las {{ hora(a.aplazado_en) }}</span>
                        </span>
                    </span>
                    <Boton
                        variante="secundario"
                        tamano="sm"
                        :cargando="enviando === `volver-${a.id}`"
                        :deshabilitado="ocupado || enviando !== null"
                        @click="$emit('volver', a)"
                    >
                        Volver a llamar
                    </Boton>
                </li>
            </ul>
        </Tarjeta>
    </div>
</template>

<style scoped>
.desplegable {
    transition: grid-template-rows 220ms var(--ease-salida);
}
@media (prefers-reduced-motion: reduce) {
    .desplegable {
        transition: none;
    }
}
</style>
