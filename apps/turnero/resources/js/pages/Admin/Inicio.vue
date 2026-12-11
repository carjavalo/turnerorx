<script setup lang="ts">
import { Head, usePage } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import Boton from '@/components/Boton.vue';
import EstadoVacio from '@/components/EstadoVacio.vue';
import BarrasVerticales from '@/components/graficos/BarrasVerticales.vue';
import Cifra from '@/components/graficos/Cifra.vue';
import Cronometro from '@/components/noPresencial/Cronometro.vue';
import Tarjeta from '@/components/Tarjeta.vue';
import { usePolling } from '@/composables/usePolling';
import AdminLayout from '@/layouts/AdminLayout.vue';
import { api } from '@/lib/api';
import { duracionEnPalabras, hora } from '@/lib/tiempo';
import type { PanelEnVivo } from '@/types/reportes';

// Tablero en vivo del día (F4-R02): cifras, cada caja con su asesor y turno, y la espera
// por servicio. Se actualiza solo por polling (no renueva la sesión).
defineOptions({ layout: AdminLayout });

const props = defineProps<{ panel: PanelEnVivo }>();
const page = usePage();
const panel = ref<PanelEnVivo>(props.panel);

const polling = usePolling<PanelEnVivo>((signal) => api.get<PanelEnVivo>('/admin/panel/estado', { signal }), {
    intervaloMs: page.props.polling.asesor * 1000,
    inmediato: false,
});
watch(polling.datos, (datos) => datos && (panel.value = datos));

const r = computed(() => panel.value.resumen);
const ocupadas = computed(() => panel.value.cajas.filter((c) => c.asesor !== null).length);
const horas = computed(() => panel.value.por_hora.map((h) => ({ etiqueta: `${h.hora}`, valor: h.total, detalle: `de ${h.hora}:00 a ${h.hora}:59` })));

function esperaDesde(iso: string | null): string {
    if (!iso) {
        return '';
    }
    const minutos = Math.max(0, Math.round((Date.now() - new Date(iso).getTime()) / 60000));
    return minutos < 60 ? `${minutos} min` : `${Math.floor(minutos / 60)} h ${minutos % 60} min`;
}
</script>

<template>
    <Head title="Panel" />

    <div class="flex flex-col gap-6">
        <header class="flex flex-wrap items-end justify-between gap-4">
            <div class="flex flex-col gap-1">
                <p class="text-sm font-semibold tracking-widest text-tenue uppercase">{{ page.props.sede.nombre }} · hoy en vivo</p>
                <h1 class="font-display text-4xl font-bold text-huv">Hola, {{ page.props.auth.usuario?.nombre_completo }}</h1>
            </div>
            <div class="flex items-center gap-4">
                <span class="text-sm text-tenue">Actualizado a las {{ hora(panel.hora) }}</span>
                <Boton href="/admin/reportes" variante="secundario">Ver reportes</Boton>
            </div>
        </header>

        <dl class="grid gap-4 sm:grid-cols-2 xl:grid-cols-5">
            <Cifra rotulo="En espera" :valor="r.en_espera" :detalle="`${r.en_atencion} en atención ahora`" destacada />
            <Cifra rotulo="Atendidos" :valor="r.atendidos" :detalle="`de ${r.total} turnos de hoy`" />
            <Cifra rotulo="Espera promedio" :valor="duracionEnPalabras(r.espera_promedio)" detalle="hasta que lo llaman" />
            <Cifra rotulo="Atención promedio" :valor="duracionEnPalabras(r.atencion_promedio)" detalle="por turno" />
            <Cifra rotulo="Cajas abiertas" :valor="`${ocupadas} de ${panel.cajas.length}`" detalle="con asesor ahora" />
        </dl>

        <Tarjeta titulo="Cajas" detalle="Quién atiende y qué turno tiene">
            <EstadoVacio v-if="panel.cajas.length === 0" compacto icono="cajas" titulo="No hay cajas activas" />
            <ul v-else class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3 2xl:grid-cols-4">
                <li
                    v-for="c in panel.cajas"
                    :key="c.id"
                    class="flex flex-col gap-1 rounded-2xl border p-4"
                    :class="c.asesor === null ? 'border-dashed border-borde bg-[#f6f8fa]' : c.no_presencial ? 'border-pausa bg-pausa-suave' : 'border-borde bg-white'"
                >
                    <span class="flex items-baseline justify-between gap-2">
                        <strong class="font-display text-2xl text-huv">Caja {{ c.numero }}</strong>
                        <span v-if="c.turno" class="font-display text-2xl font-bold text-naranja-texto tabular-nums">{{ c.turno.codigo }}</span>
                    </span>
                    <span class="truncate text-[15px]">{{ c.asesor ?? 'Libre' }}</span>
                    <span v-if="c.no_presencial" class="truncate text-sm font-semibold text-pausa">Fuera de la ventanilla: {{ c.no_presencial }}</span>
                    <span v-else-if="c.turno?.desde" class="text-sm text-tenue">Atendiendo hace <Cronometro :desde="c.turno.desde" /></span>
                    <span v-else-if="c.asesor" class="text-sm text-tenue">Disponible</span>
                </li>
            </ul>
        </Tarjeta>

        <div class="grid items-start gap-6 lg:grid-cols-[minmax(0,5fr)_minmax(0,7fr)]">
            <Tarjeta titulo="En espera por servicio">
                <EstadoVacio v-if="panel.espera.length === 0" compacto icono="ticket" titulo="Nadie esperando" detalle="No hay turnos pendientes en este momento." />
                <ul v-else class="flex flex-col divide-y divide-[#e6ebf1]">
                    <li v-for="e in panel.espera" :key="e.servicio" class="flex items-center justify-between gap-4 py-3">
                        <span class="flex min-w-0 flex-col">
                            <span class="truncate text-[15px] font-medium">{{ e.servicio }}</span>
                            <span class="text-sm text-tenue">
                                <template v-if="e.desde">El primero espera hace {{ esperaDesde(e.desde) }}</template>
                                <template v-if="e.aplazados"> · {{ e.aplazados }} aplazado{{ e.aplazados === 1 ? '' : 's' }}</template>
                            </span>
                        </span>
                        <strong class="font-display text-3xl text-huv tabular-nums">{{ e.pendientes }}</strong>
                    </li>
                </ul>
            </Tarjeta>
            <Tarjeta titulo="Turnos sacados por hora" detalle="Hoy">
                <BarrasVerticales titulo="Turnos sacados por hora hoy" :datos="horas" />
            </Tarjeta>
        </div>
    </div>
</template>
