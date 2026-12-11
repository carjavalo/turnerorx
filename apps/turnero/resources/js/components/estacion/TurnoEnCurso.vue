<script setup lang="ts">
import { computed, onUnmounted, ref } from 'vue';
import Boton from '@/components/Boton.vue';
import EstadoVacio from '@/components/EstadoVacio.vue';
import { useFeature } from '@/composables/useFeature';
import type { TurnoEnCurso } from '@/types/estacion';

// Turno que el asesor está atendiendo (DESIGN.md §1: se ve antes que todo lo demás).
const props = withDefaults(defineProps<{ turno: TurnoEnCurso | null; enviando: string | null; numeroCaja: number; puedeTransferir?: boolean }>(), { puedeTransferir: false });
defineEmits<{ atender: []; aplazar: []; rellamar: []; transferir: [] }>();

// Volver a anunciar en la TV (F4-Q10): solo en sedes con la bandera `recall`.
const rellamar = useFeature('recall');

// Reloj desde el llamado, para que el asesor sepa cuánto lleva.
const ahora = ref(Date.now());
const reloj = setInterval(() => (ahora.value = Date.now()), 1000);
onUnmounted(() => clearInterval(reloj));

const transcurrido = computed(() => {
    if (!props.turno?.llamado_en) {
        return '';
    }
    const segundos = Math.max(0, Math.floor((ahora.value - new Date(props.turno.llamado_en).getTime()) / 1000));
    return `${Math.floor(segundos / 60)}:${String(segundos % 60).padStart(2, '0')}`;
});
</script>

<template>
    <section class="flex flex-col gap-5 rounded-3xl bg-white p-7 shadow-sm ring-1 ring-borde" aria-labelledby="t-actual">
        <h2 id="t-actual" class="text-sm font-semibold tracking-widest text-tenue uppercase">Turno actual · Caja {{ numeroCaja }}</h2>

        <template v-if="turno">
            <div :key="turno.id" class="flex animate-aparece flex-col gap-2 rounded-[26px] bg-[#dfe6ef] px-8 pt-8 pb-7 shadow-hundido">
                <span v-if="turno.prioritario" class="self-start rounded-full bg-naranja px-4 py-1 text-sm font-bold tracking-wide text-[#1b0d02] uppercase">Prioritario</span>
                <span class="font-display text-7xl leading-none font-bold whitespace-nowrap text-huv tabular-nums">{{ turno.codigo }}</span>
                <span class="text-lg font-semibold">{{ turno.servicio }}</span>
                <span class="text-[15px] text-tenue tabular-nums" aria-live="off">Llamado hace {{ transcurrido }}</span>
            </div>
            <div class="grid gap-4 sm:grid-cols-2">
                <Boton variante="exito" tamano="lg" ancho :cargando="enviando === 'atender'" :deshabilitado="enviando !== null" @click="$emit('atender')">
                    Atendido
                </Boton>
                <Boton variante="suave" tamano="lg" ancho :cargando="enviando === 'aplazar'" :deshabilitado="enviando !== null" @click="$emit('aplazar')">
                    Aplazar
                </Boton>
                <Boton
                    v-if="rellamar"
                    variante="secundario"
                    ancho
                    class="sm:col-span-2"
                    :cargando="enviando === 'rellamar'"
                    :deshabilitado="enviando !== null"
                    @click="$emit('rellamar')"
                >
                    Anunciar otra vez en la TV
                </Boton>
                <Boton v-if="puedeTransferir" variante="secundario" ancho class="sm:col-span-2" :deshabilitado="enviando !== null" @click="$emit('transferir')">
                    Transferir a otro servicio
                </Boton>
            </div>
        </template>

        <EstadoVacio
            v-else
            compacto
            icono="ticket"
            titulo="Sin turno en atención"
            detalle="Llame el siguiente desde la cola de la derecha."
        />
    </section>
</template>
