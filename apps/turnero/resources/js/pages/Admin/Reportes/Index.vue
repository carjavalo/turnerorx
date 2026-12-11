<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { computed, reactive, ref } from 'vue';
import Boton from '@/components/Boton.vue';
import BarrasHorizontales from '@/components/graficos/BarrasHorizontales.vue';
import BarrasVerticales from '@/components/graficos/BarrasVerticales.vue';
import Cifra from '@/components/graficos/Cifra.vue';
import Tarjeta from '@/components/Tarjeta.vue';
import AdminLayout from '@/layouts/AdminLayout.vue';
import { duracion, duracionEnPalabras, totalEnPalabras } from '@/lib/tiempo';
import type { Metricas } from '@/types/reportes';

// Reportes históricos (F4-R01, F4-R02): un rango de días, filtrable por servicios y asesores.
defineOptions({ layout: AdminLayout });

type Opcion = { id: number; nombre: string };
const props = defineProps<{
    filtro: { desde: string; hasta: string; servicios: number[]; asesores: number[] };
    opciones: { servicios: Opcion[]; asesores: Opcion[] };
    metricas: Metricas;
}>();

const form = reactive({ desde: props.filtro.desde, hasta: props.filtro.hasta, servicios: [...props.filtro.servicios], asesores: [...props.filtro.asesores] });
const cargando = ref(false);

function aplicar(): void {
    router.get('/admin/reportes', { ...form }, { preserveScroll: true, onStart: () => (cargando.value = true), onFinish: () => (cargando.value = false) });
}

function iso(fecha: Date): string {
    return `${fecha.getFullYear()}-${String(fecha.getMonth() + 1).padStart(2, '0')}-${String(fecha.getDate()).padStart(2, '0')}`;
}
const atajos: { texto: string; desde: () => Date }[] = [
    { texto: 'Hoy', desde: () => new Date() },
    { texto: '7 días', desde: () => new Date(Date.now() - 6 * 86400000) },
    { texto: '30 días', desde: () => new Date(Date.now() - 29 * 86400000) },
    { texto: 'Este mes', desde: () => new Date(new Date().getFullYear(), new Date().getMonth(), 1) },
];
function atajo(desde: Date): void {
    form.desde = iso(desde);
    form.hasta = iso(new Date());
    aplicar();
}
function limpiarFiltros(): void {
    form.servicios = [];
    form.asesores = [];
    aplicar();
}

const r = computed(() => props.metricas.resumen);
// Las descargas usan el filtro ya consultado (el de la URL), no lo que esté a medio editar.
const consulta = computed(() => {
    const q = new URLSearchParams({ desde: props.filtro.desde, hasta: props.filtro.hasta });
    props.filtro.servicios.forEach((id) => q.append('servicios[]', String(id)));
    props.filtro.asesores.forEach((id) => q.append('asesores[]', String(id)));
    return q.toString();
});
const filtrosActivos = computed(() => props.filtro.servicios.length + props.filtro.asesores.length);
const dias = computed(() =>
    props.metricas.por_dia.map((d) => {
        const fecha = new Date(`${d.dia}T12:00:00`);
        return { etiqueta: `${fecha.getDate()}`, valor: d.total, detalle: `${fecha.toLocaleDateString('es-CO', { weekday: 'short', day: 'numeric', month: 'short' })} · ${d.atendidos} atendidos` };
    }),
);
const horas = computed(() => props.metricas.por_hora.map((h) => ({ etiqueta: `${h.hora}`, valor: h.total, detalle: `de ${h.hora}:00 a ${h.hora}:59` })));
const nombresDia = ['lun', 'mar', 'mié', 'jue', 'vie', 'sáb', 'dom'];
const semana = computed(() => props.metricas.por_dia_semana.map((d) => ({ etiqueta: nombresDia[d.dia - 1] ?? '', valor: d.total })));
const noPresencial = computed(() =>
    props.metricas.no_presencial.por_asesor.map((a) => ({ clave: a.id, etiqueta: a.nombre, valor: a.total_segundos, texto: `${totalEnPalabras(a.total_segundos)} · ${a.sesiones}` })),
);
const campo = 'min-h-12 rounded-xl border border-borde bg-white px-4 text-[17px] font-normal outline-none focus-visible:border-huv focus-visible:ring-4 focus-visible:ring-huv/15';
</script>

<template>
    <Head title="Reportes" />

    <div class="flex flex-col gap-6">
        <header class="flex flex-wrap items-end justify-between gap-4">
            <div class="flex flex-col gap-1">
                <h1 class="font-display text-4xl font-bold text-huv">Reportes</h1>
                <p class="text-[15px] text-tenue">Turnos y canal no presencial en el periodo que elija. Hasta un año por consulta.</p>
            </div>
            <div class="flex flex-wrap gap-3">
                <Boton variante="exito" :href="`/admin/reportes/exportar/excel?${consulta}`" descarga>Descargar Excel</Boton>
                <Boton variante="secundario" :href="`/admin/reportes/exportar/pdf?${consulta}`" descarga>Descargar PDF</Boton>
            </div>
        </header>

        <form class="flex flex-col gap-4 rounded-2xl border border-borde bg-white p-5" @submit.prevent="aplicar">
            <div class="flex flex-wrap items-end gap-3">
                <label class="flex flex-col gap-1.5 text-sm font-semibold">Desde <input v-model="form.desde" type="date" :max="form.hasta" :class="campo" /></label>
                <label class="flex flex-col gap-1.5 text-sm font-semibold">Hasta <input v-model="form.hasta" type="date" :min="form.desde" :class="campo" /></label>
                <Boton tipo="submit" :cargando="cargando">Consultar</Boton>
                <span class="mx-1 hidden h-8 w-px bg-borde sm:block" aria-hidden="true"></span>
                <Boton v-for="a in atajos" :key="a.texto" variante="suave" tamano="sm" @click="atajo(a.desde())">{{ a.texto }}</Boton>
            </div>
            <details class="group" :open="filtrosActivos > 0">
                <summary class="cursor-pointer text-[15px] font-semibold text-huv select-none">
                    Filtrar por servicio o asesor<span v-if="filtrosActivos"> · {{ filtrosActivos }} elegido{{ filtrosActivos === 1 ? '' : 's' }}</span>
                </summary>
                <div class="mt-4 grid gap-6 md:grid-cols-2">
                    <fieldset class="flex flex-col gap-2">
                        <legend class="pb-2 text-sm font-semibold">Servicios</legend>
                        <div class="flex max-h-56 flex-col gap-1 overflow-y-auto">
                            <label v-for="s in opciones.servicios" :key="s.id" class="flex items-center gap-3 rounded-lg px-2 py-1.5 text-[15px] hover:bg-huv-suave">
                                <input v-model="form.servicios" type="checkbox" :value="s.id" class="size-5 accent-huv" />{{ s.nombre }}
                            </label>
                        </div>
                    </fieldset>
                    <fieldset class="flex flex-col gap-2">
                        <legend class="pb-2 text-sm font-semibold">Asesores</legend>
                        <div class="flex max-h-56 flex-col gap-1 overflow-y-auto">
                            <label v-for="a in opciones.asesores" :key="a.id" class="flex items-center gap-3 rounded-lg px-2 py-1.5 text-[15px] hover:bg-huv-suave">
                                <input v-model="form.asesores" type="checkbox" :value="a.id" class="size-5 accent-huv" />{{ a.nombre }}
                            </label>
                        </div>
                    </fieldset>
                </div>
                <div class="mt-4 flex gap-3">
                    <Boton tipo="submit" variante="secundario" :cargando="cargando">Aplicar filtros</Boton>
                    <Boton v-if="filtrosActivos" variante="fantasma" @click="limpiarFiltros">Quitar filtros</Boton>
                </div>
            </details>
        </form>

        <dl class="grid gap-4 sm:grid-cols-2 xl:grid-cols-5">
            <Cifra rotulo="Turnos" :valor="r.total" :detalle="`${r.prioritarios} prioritarios`" destacada />
            <Cifra rotulo="Atendidos" :valor="r.atendidos" :detalle="`${r.porcentaje_atendidos}% del total`" />
            <Cifra rotulo="Espera promedio" :valor="duracionEnPalabras(r.espera_promedio)" detalle="hasta que lo llaman" />
            <Cifra rotulo="Atención promedio" :valor="duracionEnPalabras(r.atencion_promedio)" :detalle="`${totalEnPalabras(r.atencion_total)} en total`" />
            <Cifra rotulo="Transferidos" :valor="r.transferidos" :detalle="`${r.cancelados} cancelados · ${r.en_espera} sin atender`" />
        </dl>

        <Tarjeta titulo="Turnos por día" :detalle="`${metricas.por_dia.length} días`">
            <BarrasVerticales titulo="Turnos sacados por día" :datos="dias" />
        </Tarjeta>

        <div class="grid items-start gap-6 lg:grid-cols-2">
            <Tarjeta titulo="Horas pico" detalle="Turnos sacados por hora del día">
                <BarrasVerticales titulo="Turnos por hora del día" :datos="horas" :cada-etiqueta="1" />
            </Tarjeta>
            <Tarjeta titulo="Por día de la semana" detalle="Turnos sacados">
                <BarrasVerticales titulo="Turnos por día de la semana" :datos="semana" :cada-etiqueta="1" />
            </Tarjeta>
        </div>

        <Tarjeta titulo="Por servicio">
            <p v-if="metricas.por_servicio.length === 0" class="text-[15px] text-tenue">Sin turnos en este periodo.</p>
            <div v-else class="overflow-x-auto">
                <table class="w-full text-left text-[15px]">
                    <thead class="text-sm text-tenue">
                        <tr>
                            <th class="py-2 pr-4 font-semibold">Servicio</th>
                            <th class="py-2 pr-4 text-right font-semibold">Turnos</th>
                            <th class="py-2 pr-4 text-right font-semibold">Atendidos</th>
                            <th class="py-2 pr-4 text-right font-semibold">Espera prom. (min)</th>
                            <th class="py-2 text-right font-semibold">Atención prom. (min)</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[#e6ebf1] tabular-nums">
                        <tr v-for="s in metricas.por_servicio" :key="s.id">
                            <td class="py-3 pr-4">{{ s.nombre }}</td>
                            <td class="py-3 pr-4 text-right font-semibold">{{ s.total }}</td>
                            <td class="py-3 pr-4 text-right">{{ s.atendidos }}</td>
                            <td class="py-3 pr-4 text-right">{{ duracion(s.espera_promedio) }}</td>
                            <td class="py-3 text-right">{{ duracion(s.atencion_promedio) }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </Tarjeta>

        <Tarjeta titulo="Por asesor">
            <p v-if="metricas.por_asesor.length === 0" class="text-[15px] text-tenue">Ningún asesor atendió en este periodo.</p>
            <div v-else class="overflow-x-auto">
                <table class="w-full text-left text-[15px]">
                    <thead class="text-sm text-tenue">
                        <tr>
                            <th class="py-2 pr-4 font-semibold">Asesor</th>
                            <th class="py-2 pr-4 text-right font-semibold">Atendidos</th>
                            <th class="py-2 pr-4 text-right font-semibold">Aplazados</th>
                            <th class="py-2 pr-4 text-right font-semibold">Transferidos</th>
                            <th class="py-2 pr-4 text-right font-semibold">Atención prom. (min)</th>
                            <th class="py-2 text-right font-semibold">Tiempo atendiendo</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[#e6ebf1] tabular-nums">
                        <tr v-for="a in metricas.por_asesor" :key="a.id">
                            <td class="py-3 pr-4">{{ a.nombre }}</td>
                            <td class="py-3 pr-4 text-right font-semibold">{{ a.atendidos }}</td>
                            <td class="py-3 pr-4 text-right">{{ a.aplazados }}</td>
                            <td class="py-3 pr-4 text-right">{{ a.transferidos }}</td>
                            <td class="py-3 pr-4 text-right">{{ duracion(a.atencion_promedio) }}</td>
                            <td class="py-3 text-right">{{ totalEnPalabras(a.atencion_total) }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </Tarjeta>

        <Tarjeta
            titulo="Canal no presencial"
            :detalle="`${metricas.no_presencial.sesiones} actividades · ${metricas.no_presencial.correos} por correo · ${totalEnPalabras(metricas.no_presencial.total_segundos)} fuera de la ventanilla`"
        >
            <BarrasHorizontales :datos="noPresencial" vacio="Nadie registró actividades no presenciales en este periodo." />
        </Tarjeta>
    </div>
</template>
