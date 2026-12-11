<script setup lang="ts">
import Boton from '@/components/Boton.vue';
import EstadoVacio from '@/components/EstadoVacio.vue';
import Tarjeta from '@/components/Tarjeta.vue';
import type { GrupoCola, TurnoAplazado } from '@/types/estacion';

// Cola en vivo de los servicios del asesor: un «Llamar siguiente» por grupo y los aplazados.
defineProps<{ grupos: GrupoCola[]; aplazados: TurnoAplazado[]; ocupado: boolean; enviando: string | null }>();
defineEmits<{ llamar: [grupo: GrupoCola]; volver: [turno: TurnoAplazado] }>();

function hora(iso: string | null): string {
    return iso ? new Date(iso).toLocaleTimeString('es-CO', { hour: '2-digit', minute: '2-digit' }) : '';
}
</script>

<template>
    <div class="flex flex-col gap-6">
        <Tarjeta titulo="Cola en vivo" :detalle="ocupado ? 'Termine el turno actual para llamar otro.' : 'Se actualiza sola cada pocos segundos.'">
            <EstadoVacio
                v-if="grupos.length === 0"
                compacto
                tono="pausa"
                icono="servicios"
                titulo="Aún no tiene servicios asignados"
                detalle="Pídale al administrador que le asigne los servicios que va a atender."
            />
            <ul v-else class="flex flex-col gap-4">
                <li v-for="g in grupos" :key="g.clave" class="flex flex-wrap items-center justify-between gap-4 rounded-2xl bg-fondo p-4">
                    <div class="flex min-w-0 flex-col gap-1">
                        <span class="text-lg font-semibold">{{ g.nombre }}</span>
                        <span class="text-[15px] text-tenue tabular-nums">
                            <strong class="text-tinta">{{ g.pendientes }}</strong> en espera
                            <template v-if="g.prioritarios > 0">
                                · <strong class="text-naranja-texto">{{ g.prioritarios }}</strong> prioritario{{ g.prioritarios === 1 ? '' : 's' }}
                            </template>
                        </span>
                        <span v-if="g.detalle.length > 1" class="flex flex-wrap gap-1.5 pt-1">
                            <span v-for="d in g.detalle" :key="d.id" class="rounded-md bg-white px-2 py-0.5 text-[13px] text-tenue">
                                <code class="font-mono font-semibold text-huv">{{ d.codigo ?? '—' }}</code> {{ d.pendientes }}
                            </span>
                        </span>
                    </div>
                    <Boton
                        :cargando="enviando === `grupo-${g.clave}`"
                        :deshabilitado="ocupado || g.pendientes === 0 || enviando !== null"
                        @click="$emit('llamar', g)"
                    >
                        Llamar siguiente
                    </Boton>
                </li>
            </ul>
        </Tarjeta>

        <Tarjeta v-if="aplazados.length" titulo="Aplazados" :detalle="`${aplazados.length} de hoy en sus servicios`">
            <ul class="flex flex-col divide-y divide-[#e6ebf1]">
                <li v-for="a in aplazados" :key="a.id" class="flex flex-wrap items-center justify-between gap-3 py-3">
                    <span class="flex flex-col">
                        <span class="font-display text-2xl font-bold text-huv tabular-nums">{{ a.codigo }}</span>
                        <span class="text-sm text-tenue">{{ a.servicio }} · aplazado {{ hora(a.aplazado_en) }}</span>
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
