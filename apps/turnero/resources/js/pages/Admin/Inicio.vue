<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { computed, onUnmounted, ref, watch } from 'vue';
import Boton from '@/components/Boton.vue';
import EstadoVacio from '@/components/EstadoVacio.vue';
import Cifra from '@/components/graficos/Cifra.vue';
import Dona from '@/components/graficos/Dona.vue';
import Linea from '@/components/graficos/Linea.vue';
import Icono from '@/components/Icono.vue';
import Cronometro from '@/components/noPresencial/Cronometro.vue';
import Tarjeta from '@/components/Tarjeta.vue';
import { usePolling } from '@/composables/usePolling';
import AdminLayout from '@/layouts/AdminLayout.vue';
import { api } from '@/lib/api';
import { duracionEnPalabras, hora } from '@/lib/tiempo';
import type { CajaEnVivo, PanelEnVivo } from '@/types/reportes';

// Tablero en vivo del día (F4-R02). De arriba abajo responde: ¿hay algo que atender ya?
// (alertas), ¿cómo va el día? (cifras y avance), ¿quién atiende? (cajas), ¿dónde se acumula
// la gente? (espera por servicio) y ¿a qué hora llega? (línea por hora). Se actualiza solo
// por polling (no renueva la sesión).
defineOptions({ layout: AdminLayout });

const props = defineProps<{ panel: PanelEnVivo }>();
const page = usePage();
const panel = ref<PanelEnVivo>(props.panel);

const polling = usePolling<PanelEnVivo>((signal) => api.get<PanelEnVivo>('/admin/panel/estado', { signal }), {
    intervaloMs: page.props.polling.asesor * 1000,
    inmediato: false,
});
watch(polling.datos, (datos) => datos && (panel.value = datos));

// Reloj para las esperas ("hace 12 min"), sin pedir nada al servidor.
const ahora = ref(Date.now());
const reloj = window.setInterval(() => (ahora.value = Date.now()), 30000);
onUnmounted(() => window.clearInterval(reloj));
const minutosDesde = (iso: string | null) => (iso ? Math.max(0, Math.round((ahora.value - new Date(iso).getTime()) / 60000)) : 0);
function enPalabras(minutos: number): string {
    return minutos < 60 ? `${minutos} min` : `${Math.floor(minutos / 60)} h ${minutos % 60} min`;
}

const r = computed(() => panel.value.resumen);
const primerNombre = computed(() => (page.props.auth.usuario?.nombre_completo ?? '').split(/\s+/)[0] ?? '');
const saludo = computed(() => {
    const h = new Date(ahora.value).getHours();
    return h < 12 ? 'Buenos días' : h < 19 ? 'Buenas tardes' : 'Buenas noches';
});

type EstadoCaja = 'atendiendo' | 'disponible' | 'fuera' | 'libre' | 'huerfano';
function estadoCaja(c: CajaEnVivo): EstadoCaja {
    if (c.asesor === null) {
        return c.turno ? 'huerfano' : 'libre';
    }
    if (c.no_presencial) {
        return 'fuera';
    }
    return c.turno ? 'atendiendo' : 'disponible';
}
const estilosCaja: Record<EstadoCaja, { texto: string; chip: string; tarjeta: string }> = {
    atendiendo: { texto: 'Atendiendo', chip: 'bg-huv-suave text-huv', tarjeta: 'superficie' },
    disponible: { texto: 'Disponible', chip: 'bg-exito-suave text-exito', tarjeta: 'superficie' },
    fuera: { texto: 'Fuera de la ventanilla', chip: 'bg-pausa-suave text-pausa', tarjeta: 'superficie' },
    libre: { texto: 'Sin asesor', chip: 'bg-white text-tenue', tarjeta: 'bg-fondo' },
    huerfano: { texto: 'Turno sin asesor', chip: 'bg-naranja-suave text-naranja-tinta', tarjeta: 'bg-naranja-suave/40' },
};
const conteoCajas = computed(() => {
    const c: Record<EstadoCaja, number> = { atendiendo: 0, disponible: 0, fuera: 0, libre: 0, huerfano: 0 };
    panel.value.cajas.forEach((caja) => c[estadoCaja(caja)]++);
    return c;
});
const ocupadas = computed(() => panel.value.cajas.length - conteoCajas.value.libre - conteoCajas.value.huerfano);

// Alertas: lo que el administrador debería mirar ya. Solo con datos que el panel ya trae.
const esperaMasLarga = computed(() => {
    const primero = [...panel.value.espera].filter((e) => e.desde).sort((a, b) => minutosDesde(b.desde) - minutosDesde(a.desde))[0];
    return primero ? { servicio: primero.servicio, minutos: minutosDesde(primero.desde) } : null;
});
const alertas = computed(() => {
    const lista: { clave: string; titulo: string; detalle: string; tono: 'naranja' | 'pausa' }[] = [];
    panel.value.cajas
        .filter((c) => estadoCaja(c) === 'huerfano')
        .forEach((c) =>
            lista.push({
                clave: `huerfano-${c.id}`,
                titulo: `${c.turno?.codigo} quedó en atención en la Caja ${c.numero}, que no tiene asesor`,
                detalle: 'Ciérrelo o reasígnelo desde Turnos de hoy.',
                tono: 'naranja',
            }),
        );
    if (r.value.en_espera > 0 && ocupadas.value === 0) {
        lista.push({ clave: 'sin-cajas', titulo: `${r.value.en_espera} personas esperan y no hay ninguna caja abierta`, detalle: 'Ningún asesor ha ocupado una caja.', tono: 'naranja' });
    }
    if (esperaMasLarga.value && esperaMasLarga.value.minutos >= 30) {
        lista.push({
            clave: 'espera-larga',
            titulo: `En ${esperaMasLarga.value.servicio} alguien espera hace ${enPalabras(esperaMasLarga.value.minutos)}`,
            detalle: 'Es la espera más larga en este momento.',
            tono: 'pausa',
        });
    }
    return lista;
});

const avance = computed(() => (r.value.total === 0 ? 0 : Math.round((r.value.atendidos / r.value.total) * 100)));
const estadoHoy = computed(() => [
    { clave: 'atendidos', etiqueta: 'Atendidos', valor: r.value.atendidos },
    { clave: 'espera', etiqueta: 'En espera', valor: r.value.en_espera },
    { clave: 'atencion', etiqueta: 'En atención', valor: r.value.en_atencion },
    { clave: 'cancelados', etiqueta: 'Cancelados', valor: r.value.cancelados },
]);
const maxEspera = computed(() => Math.max(1, ...panel.value.espera.map((e) => e.pendientes)));
// La línea va de las 6 h (o el primer turno, si fue antes) hasta la hora actual, con ceros en
// las horas sin turnos: así una mañana con un solo turno no queda como un punto suelto.
const lineaHoras = computed(() => {
    const conteo = new Map(panel.value.por_hora.map((h) => [h.hora, h.total]));
    const horas = [...conteo.keys()];
    const desde = Math.min(6, ...horas);
    const hasta = Math.max(new Date(ahora.value).getHours(), ...horas, desde + 2);
    const rango = Array.from({ length: hasta - desde + 1 }, (_, i) => desde + i);
    return {
        etiquetas: rango.map((h) => `${h}h`),
        detalles: rango.map((h) => `de ${h}:00 a ${h}:59`),
        series: [{ nombre: 'Turnos', valores: rango.map((h) => conteo.get(h) ?? 0) }],
    };
});
</script>

<template>
    <Head title="Panel" />

    <div class="flex flex-col gap-6">
        <header class="flex flex-wrap items-end justify-between gap-4">
            <div class="flex flex-col gap-1">
                <p class="flex items-center gap-2 text-sm font-semibold tracking-widest text-tenue uppercase">
                    <span class="relative flex size-2.5" aria-hidden="true">
                        <span class="latido absolute inline-flex size-full rounded-full bg-exito opacity-60"></span>
                        <span class="relative inline-flex size-2.5 rounded-full bg-exito"></span>
                    </span>
                    {{ page.props.sede.nombre }} · en vivo
                </p>
                <h1 class="font-display text-4xl font-bold text-huv">{{ saludo }}, {{ primerNombre }}</h1>
                <p class="text-[15px] text-tenue">Así va la atención de hoy · actualizado a las {{ hora(panel.hora) }}</p>
            </div>
            <nav aria-label="Atajos" class="flex flex-wrap gap-3">
                <Boton href="/admin/turnos" variante="secundario"><Icono nombre="ticket" :tamano="18" />Turnos de hoy</Boton>
                <Boton href="/admin/reportes"><Icono nombre="reportes" :tamano="18" />Ver reportes</Boton>
            </nav>
        </header>

        <!-- Alertas -->
        <section v-if="alertas.length" aria-label="Para revisar ya" class="flex flex-col gap-2">
            <div
                v-for="a in alertas"
                :key="a.clave"
                class="flex animate-aparece items-start gap-3 rounded-2xl px-5 py-4"
                :class="a.tono === 'naranja' ? 'bg-naranja-suave text-naranja-tinta' : 'bg-pausa-suave text-pausa'"
                role="status"
            >
                <Icono nombre="alerta" :tamano="22" class="mt-0.5 shrink-0" />
                <p class="flex flex-col">
                    <strong class="text-[15px]">{{ a.titulo }}</strong>
                    <span class="text-sm opacity-90">{{ a.detalle }}</span>
                </p>
            </div>
        </section>

        <!-- Cifras -->
        <dl class="grid gap-4 sm:grid-cols-2 xl:grid-cols-5">
            <Cifra rotulo="En espera" :valor="r.en_espera" :detalle="r.en_atencion === 1 ? '1 en atención ahora' : `${r.en_atencion} en atención ahora`" destacada />
            <Cifra rotulo="Atendidos" :valor="r.atendidos" :detalle="`de ${r.total} turnos de hoy`" />
            <Cifra rotulo="Espera promedio" :valor="duracionEnPalabras(r.espera_promedio)" detalle="hasta que lo llaman" />
            <Cifra rotulo="Atención promedio" :valor="duracionEnPalabras(r.atencion_promedio)" detalle="por turno" />
            <Cifra rotulo="Cajas abiertas" :valor="`${ocupadas} de ${panel.cajas.length}`" detalle="con asesor ahora" />
        </dl>

        <!-- Avance del día y resultado -->
        <div class="grid items-start gap-6 lg:grid-cols-[minmax(0,7fr)_minmax(0,5fr)]">
            <Tarjeta titulo="Turnos sacados por hora" detalle="Hoy, desde el primer turno">
                <Linea titulo="Turnos sacados por hora hoy" :etiquetas="lineaHoras.etiquetas" :detalles="lineaHoras.detalles" :series="lineaHoras.series" vacio="Todavía no se ha sacado ningún turno hoy" />
            </Tarjeta>
            <Tarjeta titulo="Avance del día" :detalle="`${r.atendidos} de ${r.total} turnos atendidos`">
                <div class="flex flex-col gap-2">
                    <div class="flex items-baseline justify-between">
                        <span class="font-display text-[34px] leading-none font-bold text-huv tabular-nums">{{ avance }}%</span>
                        <span class="text-sm text-tenue tabular-nums">{{ r.prioritarios }} prioritarios · {{ r.transferidos }} transferidos</span>
                    </div>
                    <div class="h-2.5 overflow-hidden rounded-full bg-[#edf0f4]" role="progressbar" :aria-valuenow="avance" aria-valuemin="0" aria-valuemax="100" aria-label="Turnos atendidos">
                        <div class="barra-avance h-full rounded-full bg-huv" :style="{ transform: `scaleX(${avance / 100})` }"></div>
                    </div>
                </div>
                <Dona titulo="Turnos de hoy por estado" :datos="estadoHoy" centro="turnos hoy" vacio="Sin turnos todavía" />
            </Tarjeta>
        </div>

        <!-- Cajas -->
        <Tarjeta titulo="Cajas" detalle="Quién atiende y qué turno tiene">
            <template #acciones>
                <ul class="flex flex-wrap gap-2 text-sm" aria-label="Resumen de cajas">
                    <li v-for="(n, estado) in conteoCajas" v-show="n > 0" :key="estado" class="rounded-full px-2.5 py-0.5 font-semibold tabular-nums" :class="estilosCaja[estado].chip" :style="estado === 'libre' ? 'box-shadow: var(--shadow-superficie)' : ''">
                        {{ n }} {{ estilosCaja[estado].texto.toLowerCase() }}
                    </li>
                </ul>
            </template>
            <EstadoVacio v-if="panel.cajas.length === 0" compacto icono="cajas" titulo="No hay cajas activas">
                <Link href="/admin/cajas" class="text-[15px] font-semibold text-huv underline-offset-4 hover:underline">Crear cajas</Link>
            </EstadoVacio>
            <ul v-else class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3 2xl:grid-cols-4">
                <li v-for="c in panel.cajas" :key="c.id" class="flex flex-col gap-2 rounded-xl p-4" :class="estilosCaja[estadoCaja(c)].tarjeta">
                    <span class="flex items-center justify-between gap-2">
                        <strong class="font-display text-xl text-huv">Caja {{ c.numero }}</strong>
                        <span class="rounded-full px-2.5 py-0.5 text-xs font-semibold whitespace-nowrap" :class="estilosCaja[estadoCaja(c)].chip">{{ estilosCaja[estadoCaja(c)].texto }}</span>
                    </span>
                    <span class="flex items-end justify-between gap-2">
                        <span class="flex min-w-0 flex-col">
                            <span class="truncate text-[15px]" :class="c.asesor ? 'font-medium' : 'text-tenue'">{{ c.asesor ?? 'Nadie la ocupa' }}</span>
                            <span v-if="c.no_presencial" class="truncate text-sm text-pausa">{{ c.no_presencial }}</span>
                            <span v-else-if="c.turno?.desde" class="text-sm text-tenue tabular-nums">hace <Cronometro :desde="c.turno.desde" /></span>
                        </span>
                        <span v-if="c.turno" class="font-display text-2xl leading-none font-bold text-naranja-texto tabular-nums">{{ c.turno.codigo }}</span>
                    </span>
                </li>
            </ul>
        </Tarjeta>

        <!-- Espera por servicio -->
        <Tarjeta titulo="Dónde se acumula la espera" detalle="Turnos pendientes por servicio y cuánto lleva esperando el primero">
            <EstadoVacio v-if="panel.espera.length === 0" compacto tono="exito" icono="check" titulo="Nadie esperando" detalle="No hay turnos pendientes en este momento." />
            <ul v-else class="flex flex-col gap-3">
                <li v-for="e in panel.espera" :key="e.servicio" class="grid grid-cols-[minmax(0,14rem)_1fr_auto] items-center gap-4">
                    <span class="flex min-w-0 flex-col">
                        <span class="truncate text-[15px] font-medium" :title="e.servicio">{{ e.servicio }}</span>
                        <span class="text-sm text-tenue">
                            <template v-if="e.desde">
                                <span :class="{ 'font-semibold text-pausa': minutosDesde(e.desde) >= 30 }">espera hace {{ enPalabras(minutosDesde(e.desde)) }}</span>
                            </template>
                            <template v-if="e.aplazados"> · {{ e.aplazados }} aplazado{{ e.aplazados === 1 ? '' : 's' }}</template>
                        </span>
                    </span>
                    <span class="h-3 rounded-full bg-[#edf0f4]" aria-hidden="true">
                        <span class="barra-avance block h-3 rounded-full bg-huv" :style="{ transform: `scaleX(${e.pendientes / maxEspera})` }"></span>
                    </span>
                    <strong class="w-10 text-right font-display text-2xl text-huv tabular-nums">{{ e.pendientes }}</strong>
                </li>
            </ul>
        </Tarjeta>
    </div>
</template>

<style scoped>
.barra-avance {
    transform-origin: left center;
    transition: transform 400ms var(--ease-salida);
}
.latido {
    animation: latido 2s var(--ease-salida) infinite;
}
@keyframes latido {
    75%,
    100% {
        transform: scale(2.2);
        opacity: 0;
    }
}
@media (prefers-reduced-motion: reduce) {
    .barra-avance {
        transition: none;
    }
    .latido {
        animation: none;
    }
}
</style>
