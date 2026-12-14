<script setup lang="ts">
import Boton from '@/components/Boton.vue';
import EstadoVacio from '@/components/EstadoVacio.vue';
import Tarjeta from '@/components/Tarjeta.vue';
import type { ColaGeneral } from '@/types/estacion';

// Cola general (F4-Q09, sedes con `general_queue`, como Fisiatría): un solo «Llamar siguiente»
// para todos los servicios del asesor, con la vista previa del que sigue, y la lista de
// turnos en espera (prioritarios arriba) para llamar uno en particular.
defineProps<{ cola: ColaGeneral; ocupado: boolean; enviando: string | null }>();
defineEmits<{ siguiente: []; llamar: [codigo: string] }>();

function espera(iso: string): string {
    const minutos = Math.max(0, Math.round((Date.now() - new Date(iso).getTime()) / 60000));
    return minutos < 60 ? `${minutos} min` : `${Math.floor(minutos / 60)} h ${minutos % 60} min`;
}
</script>

<template>
    <Tarjeta titulo="Cola general" :detalle="`${cola.total} en espera en todos sus servicios`">
        <div class="flex flex-wrap items-center justify-between gap-4 rounded-2xl bg-huv-suave p-5">
            <p class="flex flex-col">
                <span class="text-sm font-semibold tracking-wide text-tenue uppercase">Sigue</span>
                <span class="font-display text-4xl font-bold text-huv tabular-nums">{{ cola.sugerido?.codigo ?? '—' }}</span>
            </p>
            <Boton tamano="lg" :cargando="enviando === 'general'" :deshabilitado="ocupado || !cola.sugerido || enviando !== null" @click="$emit('siguiente')">
                Llamar siguiente
            </Boton>
        </div>

        <EstadoVacio v-if="cola.turnos.length === 0" compacto icono="ticket" titulo="No hay turnos en espera" detalle="Cuando alguien saque turno en sus servicios aparecerá aquí." />
        <ul v-else class="flex max-h-[28rem] flex-col divide-y divide-[#e6ebf1] overflow-y-auto">
            <li v-for="t in cola.turnos" :key="t.id" class="flex items-center justify-between gap-3 py-3">
                <span class="flex min-w-0 flex-col">
                    <span class="flex items-center gap-2">
                        <span class="font-display text-2xl font-bold text-huv tabular-nums">{{ t.codigo }}</span>
                        <span v-if="t.prioritario" class="rounded-full bg-naranja px-2.5 py-0.5 text-xs font-bold text-[#1b0d02] uppercase">Prioritario</span>
                        <span v-if="t.transferido" class="rounded-full bg-huv-suave px-2.5 py-0.5 text-xs font-semibold text-huv">Transferido</span>
                    </span>
                    <span class="truncate text-sm text-tenue">{{ t.servicio }} · espera {{ espera(t.desde) }}</span>
                </span>
                <Boton variante="secundario" tamano="sm" :cargando="enviando === 'especifico'" :deshabilitado="ocupado || enviando !== null" @click="$emit('llamar', t.codigo)">
                    Llamar
                </Boton>
            </li>
        </ul>
    </Tarjeta>
</template>
