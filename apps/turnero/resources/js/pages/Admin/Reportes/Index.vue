<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { computed, reactive, ref } from 'vue';
import Boton from '@/components/Boton.vue';
import CampoTexto from '@/components/CampoTexto.vue';
import FiltroMultiple from '@/components/FiltroMultiple.vue';
import BarrasHorizontales from '@/components/graficos/BarrasHorizontales.vue';
import BarrasVerticales from '@/components/graficos/BarrasVerticales.vue';
import Cifra from '@/components/graficos/Cifra.vue';
import Dona from '@/components/graficos/Dona.vue';
import Linea from '@/components/graficos/Linea.vue';
import TablaCorreos from '@/components/noPresencial/TablaCorreos.vue';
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
// El atajo que coincide con el rango consultado se marca como elegido.
const atajoActivo = computed(() => atajos.find((a) => iso(a.desde()) === props.filtro.desde && iso(new Date()) === props.filtro.hasta)?.texto ?? null);
// Hay algo editado que todavía no se consultó.
const pendiente = computed(
    () =>
        form.desde !== props.filtro.desde ||
        form.hasta !== props.filtro.hasta ||
        [...form.servicios].sort().join() !== [...props.filtro.servicios].sort().join() ||
        [...form.asesores].sort().join() !== [...props.filtro.asesores].sort().join(),
);
function rango(): string {
    const f = (d: string) => new Date(`${d}T12:00:00`).toLocaleDateString('es-CO', { day: 'numeric', month: 'short', year: 'numeric' });
    return props.filtro.desde === props.filtro.hasta ? f(props.filtro.desde) : `${f(props.filtro.desde)} – ${f(props.filtro.hasta)}`;
}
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
const fechaDia = (d: string) => new Date(`${d}T12:00:00`);
const lineaDias = computed(() => ({
    etiquetas: props.metricas.por_dia.map((d) => `${fechaDia(d.dia).getDate()}`),
    detalles: props.metricas.por_dia.map((d) => fechaDia(d.dia).toLocaleDateString('es-CO', { weekday: 'long', day: 'numeric', month: 'short' })),
    series: [
        { nombre: 'Sacados', valores: props.metricas.por_dia.map((d) => d.total) },
        { nombre: 'Atendidos', valores: props.metricas.por_dia.map((d) => d.atendidos) },
    ],
}));
// Con pocas horas con turnos, se agrega una hora vacía a cada lado para que se lea la forma.
const lineaHoras = computed(() => {
    const conteo = new Map(props.metricas.por_hora.map((h) => [h.hora, h.total]));
    const horas = [...conteo.keys()];
    if (horas.length === 0) {
        return { etiquetas: [], detalles: [], series: [{ nombre: 'Turnos', valores: [] }] };
    }
    const corto = horas.length < 3;
    const desde = Math.max(0, Math.min(...horas) - (corto ? 1 : 0));
    const hasta = Math.min(23, Math.max(...horas) + (corto ? 1 : 0));
    const rango = Array.from({ length: hasta - desde + 1 }, (_, i) => desde + i);
    return {
        etiquetas: rango.map((h) => `${h}h`),
        detalles: rango.map((h) => `de ${h}:00 a ${h}:59`),
        series: [{ nombre: 'Turnos', valores: rango.map((h) => conteo.get(h) ?? 0) }],
    };
});
const horaPico = computed(() => {
    const h = [...props.metricas.por_hora].sort((a, b) => b.total - a.total)[0];
    return h && h.total > 0 ? `La hora con más turnos fue de ${h.hora}:00 a ${h.hora}:59 (${h.total}).` : 'Turnos sacados por hora del día';
});
const resultado = computed(() => {
    const x = props.metricas.resumen;
    const otros = Math.max(0, x.total - x.atendidos - x.cancelados - x.en_espera - x.en_atencion);
    return [
        { clave: 'atendidos', etiqueta: 'Atendidos', valor: x.atendidos },
        { clave: 'cancelados', etiqueta: 'Cancelados', valor: x.cancelados },
        { clave: 'espera', etiqueta: 'Quedaron sin atender', valor: x.en_espera },
        { clave: 'atencion', etiqueta: 'En atención', valor: x.en_atencion },
        { clave: 'otros', etiqueta: 'Aplazados u otros', valor: otros },
    ];
});
const porServicio = computed(() => props.metricas.por_servicio.map((s) => ({ clave: s.id, etiqueta: s.nombre, valor: s.total })));
const nombresDia = ['lun', 'mar', 'mié', 'jue', 'vie', 'sáb', 'dom'];
const semana = computed(() => props.metricas.por_dia_semana.map((d) => ({ etiqueta: nombresDia[d.dia - 1] ?? '', valor: d.total })));
const noPresencial = computed(() =>
    props.metricas.no_presencial.por_asesor.map((a) => ({ clave: a.id, etiqueta: a.nombre, valor: a.total_segundos, texto: `${totalEnPalabras(a.total_segundos)} · ${a.sesiones}` })),
);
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

        <form class="superficie flex flex-col gap-4 rounded-2xl p-5" @submit.prevent="aplicar">
            <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-[repeat(4,minmax(0,1fr))_auto] xl:items-start">
                <CampoTexto v-model="form.desde" etiqueta="Desde" tipo="date" :max="form.hasta" />
                <CampoTexto v-model="form.hasta" etiqueta="Hasta" tipo="date" :min="form.desde" />
                <FiltroMultiple v-model="form.servicios" etiqueta="Servicios" todos="Todos los servicios" :opciones="opciones.servicios" />
                <FiltroMultiple v-model="form.asesores" etiqueta="Asesores" todos="Todos los asesores" :opciones="opciones.asesores" />
                <Boton tipo="submit" :cargando="cargando" :variante="pendiente ? 'primario' : 'secundario'" class="sm:col-span-2 xl:col-span-1">Consultar</Boton>
            </div>
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div class="flex flex-wrap items-center gap-1 rounded-xl bg-fondo p-1" role="group" aria-label="Rangos rápidos">
                    <button
                        v-for="a in atajos"
                        :key="a.texto"
                        type="button"
                        class="pulsable min-h-9 rounded-lg px-3.5 text-sm transition-colors duration-150"
                        :class="atajoActivo === a.texto ? 'bg-white font-semibold text-huv shadow-superficie' : 'font-medium text-tenue hover:text-tinta'"
                        :aria-pressed="atajoActivo === a.texto"
                        @click="atajo(a.desde())"
                    >
                        {{ a.texto }}
                    </button>
                </div>
                <p class="flex flex-wrap items-center gap-2 text-sm text-tenue" aria-live="polite">
                    <span v-if="pendiente" class="rounded-full bg-naranja-suave px-2.5 py-0.5 font-semibold text-naranja-tinta">Cambios sin consultar</span>
                    <span>Mostrando <strong class="text-tinta">{{ rango() }}</strong></span>
                    <template v-if="filtrosActivos">
                        <span>· {{ filtrosActivos }} filtro{{ filtrosActivos === 1 ? '' : 's' }}</span>
                        <button type="button" class="pulsable rounded-md px-2 py-1 font-semibold text-huv hover:bg-huv-suave" @click="limpiarFiltros">Quitar filtros</button>
                    </template>
                </p>
            </div>
        </form>

        <dl class="grid gap-4 sm:grid-cols-2 xl:grid-cols-5">
            <Cifra rotulo="Turnos" :valor="r.total" :detalle="`${r.prioritarios} prioritarios`" destacada />
            <Cifra rotulo="Atendidos" :valor="r.atendidos" :detalle="`${r.porcentaje_atendidos}% del total`" />
            <Cifra rotulo="Espera promedio" :valor="duracionEnPalabras(r.espera_promedio)" detalle="hasta que lo llaman" />
            <Cifra rotulo="Atención promedio" :valor="duracionEnPalabras(r.atencion_promedio)" :detalle="`${totalEnPalabras(r.atencion_total)} en total`" />
            <Cifra rotulo="Transferidos" :valor="r.transferidos" :detalle="`${r.cancelados} cancelados · ${r.en_espera} sin atender`" />
        </dl>

        <Tarjeta titulo="Turnos por día" :detalle="`Sacados frente a atendidos · ${metricas.por_dia.length} días`">
            <Linea titulo="Turnos sacados y atendidos por día" :etiquetas="lineaDias.etiquetas" :detalles="lineaDias.detalles" :series="lineaDias.series" :marcar-maximo="false" />
        </Tarjeta>

        <div class="grid items-start gap-6 lg:grid-cols-2">
            <Tarjeta titulo="¿Qué pasó con los turnos?" detalle="Cómo terminó cada turno del periodo">
                <Dona titulo="Turnos por resultado" :datos="resultado" />
            </Tarjeta>
            <Tarjeta titulo="Turnos por servicio" detalle="Parte de cada servicio en el total">
                <Dona titulo="Turnos por servicio" :datos="porServicio" />
            </Tarjeta>
        </div>

        <div class="grid items-start gap-6 lg:grid-cols-[minmax(0,7fr)_minmax(0,5fr)]">
            <Tarjeta titulo="Horas pico" :detalle="horaPico">
                <Linea titulo="Turnos sacados por hora del día" :etiquetas="lineaHoras.etiquetas" :detalles="lineaHoras.detalles" :series="lineaHoras.series" :cada-etiqueta="2" />
            </Tarjeta>
            <Tarjeta titulo="Por día de la semana" detalle="Turnos sacados">
                <BarrasVerticales titulo="Turnos por día de la semana" :datos="semana" :cada-etiqueta="1" />
            </Tarjeta>
        </div>

        <Tarjeta titulo="Detalle por servicio">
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
            <dl v-if="metricas.no_presencial.correos > 0" class="mb-2 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <Cifra rotulo="Esperó en la bandeja" :valor="duracionEnPalabras(metricas.no_presencial.correo.espera_promedio)" detalle="promedio, de la llegada a que lo tomaron" />
                <Cifra rotulo="Atención" :valor="duracionEnPalabras(metricas.no_presencial.correo.atencion_promedio)" detalle="promedio, desde que lo tomaron" />
                <Cifra rotulo="Llegada a atendido" :valor="duracionEnPalabras(metricas.no_presencial.correo.resolucion_promedio)" detalle="promedio del tiempo total" destacada />
                <Cifra rotulo="El más largo" :valor="duracionEnPalabras(metricas.no_presencial.correo.resolucion_maxima)" detalle="de la llegada a atendido" />
            </dl>
            <BarrasHorizontales :datos="noPresencial" vacio="Nadie registró actividades no presenciales en este periodo." />
        </Tarjeta>

        <Tarjeta v-if="metricas.no_presencial.correos > 0" titulo="Correo por correo" detalle="Quién atendió cada correo, cuándo llegó, cuándo quedó atendido y cuánto tardó.">
            <TablaCorreos :correos="metricas.no_presencial.correos_detalle" :total="metricas.no_presencial.correos" />
        </Tarjeta>
    </div>
</template>
