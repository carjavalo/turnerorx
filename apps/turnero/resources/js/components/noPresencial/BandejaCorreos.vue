<script setup lang="ts">
import { onMounted, ref } from 'vue';
import Boton from '@/components/Boton.vue';
import CampoTexto from '@/components/CampoTexto.vue';
import EstadoVacio from '@/components/EstadoVacio.vue';
import Tarjeta from '@/components/Tarjeta.vue';
import VistaCorreo from '@/components/noPresencial/VistaCorreo.vue';
import { useNotificaciones } from '@/composables/useNotificaciones';
import { api } from '@/lib/api';
import { fechaCorta } from '@/lib/tiempo';
import type { CorreoBandeja, CorreoDetalle, EstadoAtencion } from '@/types/noPresencial';

// Bandeja compartida de Gmail (F4-N03, como Fisiatría): los correos recientes con su estado
// de atención; al abrir uno se lee completo y se puede atender (queda tomado por el asesor).
const props = defineProps<{ puedeAtender: boolean; enviando: boolean }>();
const emit = defineEmits<{ atender: [correo: string, nota: string] }>();

const { error } = useNotificaciones();
const correos = ref<CorreoBandeja[]>([]);
const cargando = ref(false);
const buscar = ref('');
const abierto = ref<CorreoDetalle | null>(null);
const abriendo = ref<string | null>(null);

async function cargar(refrescar = false): Promise<void> {
    cargando.value = true;
    const consulta = new URLSearchParams();
    if (buscar.value.trim()) {
        consulta.set('buscar', buscar.value.trim());
    }
    if (refrescar) {
        consulta.set('refrescar', '1');
    }
    const resultado = await api.get<CorreoBandeja[]>(`/asesor/no-presencial/correos?${consulta.toString()}`);
    cargando.value = false;
    if (resultado.ok) {
        correos.value = resultado.data;
    } else {
        error(resultado.message);
    }
}

async function abrir(id: string): Promise<void> {
    abriendo.value = id;
    const resultado = await api.get<CorreoDetalle>(`/asesor/no-presencial/correos/${id}`);
    abriendo.value = null;
    if (resultado.ok) {
        abierto.value = resultado.data;
    } else {
        error(resultado.message);
    }
}

onMounted(() => void cargar());
defineExpose({ recargar: () => cargar(true), cerrar: () => (abierto.value = null) });

const etiquetas: Record<EstadoAtencion, { texto: string; clase: string }> = {
    disponible: { texto: 'Disponible', clase: 'bg-exito-suave text-exito' },
    en_atencion: { texto: 'En atención', clase: 'bg-naranja-suave text-naranja-tinta' },
    atendido: { texto: 'Atendido', clase: 'bg-pausa-suave text-pausa' },
};
</script>

<template>
    <div class="grid items-start gap-6 xl:grid-cols-[minmax(0,5fr)_minmax(0,7fr)]">
        <Tarjeta titulo="Bandeja de entrada" :detalle="`${correos.length} correos recientes`">
            <form class="flex flex-wrap items-end gap-3" role="search" @submit.prevent="cargar()">
                <CampoTexto v-model="buscar" etiqueta="Buscar por remitente o asunto" tipo="search" class="min-w-48 flex-1" />
                <Boton tipo="submit" variante="secundario" :cargando="cargando && buscar !== ''">Buscar</Boton>
                <Boton variante="suave" :cargando="cargando && buscar === ''" @click="cargar(true)">Actualizar</Boton>
            </form>

            <EstadoVacio v-if="!cargando && correos.length === 0" compacto icono="bandeja" titulo="No hay correos" detalle="La bandeja está vacía o la búsqueda no encontró nada." />
            <ul v-else class="flex max-h-[38rem] flex-col divide-y divide-[#e6ebf1] overflow-y-auto" :aria-busy="cargando">
                <li v-for="c in correos" :key="c.id">
                    <button
                        type="button"
                        class="flex w-full flex-col gap-1 rounded-xl px-3 py-3 text-left transition-colors hover:bg-huv-suave focus-visible:outline-2 focus-visible:outline-huv"
                        :class="{ 'bg-huv-suave': abierto?.id === c.id }"
                        :aria-busy="abriendo === c.id || undefined"
                        @click="abrir(c.id)"
                    >
                        <span class="flex items-center justify-between gap-3">
                            <span class="truncate text-[15px]" :class="c.no_leido ? 'font-bold' : 'font-medium'">{{ c.remitente }}</span>
                            <span class="shrink-0 text-sm text-tenue">{{ fechaCorta(c.fecha) }}</span>
                        </span>
                        <span class="truncate text-[15px]" :class="{ 'font-semibold': c.no_leido }">{{ c.asunto }}</span>
                        <span class="flex items-center justify-between gap-3">
                            <span class="truncate text-sm text-tenue">{{ c.extracto }}</span>
                            <span class="shrink-0 rounded-full px-2.5 py-0.5 text-xs font-semibold" :class="etiquetas[c.estado].clase">
                                {{ c.estado === 'en_atencion' && c.asesor ? (c.mio ? 'Usted' : c.asesor) : etiquetas[c.estado].texto }}
                            </span>
                        </span>
                    </button>
                </li>
            </ul>
        </Tarjeta>

        <Tarjeta>
            <VistaCorreo
                v-if="abierto"
                :correo="abierto"
                :puede-atender="props.puedeAtender"
                :enviando="enviando"
                @atender="(nota) => emit('atender', abierto!.id, nota)"
                @cerrar="abierto = null"
            />
            <EstadoVacio v-else compacto icono="bandeja" titulo="Elija un correo" detalle="Ábralo para leerlo completo y atenderlo." />
        </Tarjeta>
    </div>
</template>
