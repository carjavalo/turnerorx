<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import Boton from '@/components/Boton.vue';
import CampoSelect from '@/components/CampoSelect.vue';
import CampoTexto from '@/components/CampoTexto.vue';
import EstadoTurno from '@/components/EstadoTurno.vue';
import Modal from '@/components/Modal.vue';
import Tabla from '@/components/Tabla.vue';
import AdminLayout from '@/layouts/AdminLayout.vue';
import { hora } from '@/lib/tiempo';
import type { EstadoTurnoDia, Paginado, TurnoDelDia } from '@/types/administracion';

// Turnos de hoy (F4-A02): filtros por estado, servicio y código, y el reinicio de
// emergencia, que borra turnos de hoy y deja constancia en el historial.
defineOptions({ layout: AdminLayout });

type Alcance = 'pendientes' | 'todos' | 'servicio';

const props = defineProps<{
    turnos: Paginado<TurnoDelDia>;
    filtro: { estado: EstadoTurnoDia | null; servicio: number | null; buscar: string };
    conteo: Record<EstadoTurnoDia, number>;
    servicios: { id: number; nombre: string; turnos_hoy: number }[];
    reinicio: { pendientes: number; todos: number };
}>();

const estados: { valor: EstadoTurnoDia | null; texto: string }[] = [
    { valor: null, texto: 'Todos' },
    { valor: 'pendiente', texto: 'En espera' },
    { valor: 'llamado', texto: 'En atención' },
    { valor: 'atendido', texto: 'Atendidos' },
    { valor: 'aplazado', texto: 'Aplazados' },
    { valor: 'cancelado', texto: 'Cancelados' },
];
const total = computed(() => Object.values(props.conteo).reduce((a, b) => a + b, 0));

const columnas = [
    { clave: 'codigo', titulo: 'Turno', ancho: '7rem' },
    { clave: 'servicio', titulo: 'Servicio' },
    { clave: 'estado', titulo: 'Estado' },
    { clave: 'asesor', titulo: 'Atendió' },
    { clave: 'sacado', titulo: 'Sacado', alinear: 'derecha' as const },
    { clave: 'llamado', titulo: 'Llamado', alinear: 'derecha' as const },
];

// Filtros en la URL: se pueden compartir y sobreviven a recargar.
const buscar = ref(props.filtro.buscar);
const servicio = ref<number | ''>(props.filtro.servicio ?? '');

function filtrar(cambios: Partial<{ estado: EstadoTurnoDia | null; servicio: number | ''; buscar: string }>): void {
    const q = { estado: props.filtro.estado, servicio: servicio.value, buscar: buscar.value, ...cambios };
    router.get(
        '/admin/turnos',
        Object.fromEntries(Object.entries(q).filter(([, v]) => v !== null && v !== '')),
        { preserveState: true, preserveScroll: true, replace: true },
    );
}

watch(servicio, (s) => filtrar({ servicio: s }));
let espera: ReturnType<typeof setTimeout> | undefined;
watch(buscar, (b) => {
    clearTimeout(espera);
    espera = setTimeout(() => filtrar({ buscar: b }), 350);
});

const opcionesServicio = computed(() => [
    { valor: '' as const, texto: 'Todos los servicios' },
    ...props.servicios.map((s) => ({ valor: s.id, texto: s.nombre })),
]);

// Reinicio de emergencia.
const abierto = ref(false);
const form = useForm({ alcance: 'pendientes' as Alcance, servicio_id: '' as number | '', confirmacion: '' });
const alcances = computed(() => [
    { valor: 'pendientes' as const, titulo: 'Solo los que esperan', detalle: 'Borra los turnos en espera y aplazados. Los atendidos se quedan.', cuantos: props.reinicio.pendientes },
    { valor: 'servicio' as const, titulo: 'Todos los de un servicio', detalle: 'Borra todos los turnos de hoy del servicio que elija. Su numeración vuelve a empezar en 1.', cuantos: null },
    { valor: 'todos' as const, titulo: 'Todos los de hoy', detalle: 'Borra todos los turnos de hoy, también los atendidos. La numeración vuelve a empezar en 1.', cuantos: props.reinicio.todos },
]);
const cuantos = computed(() => {
    if (form.alcance === 'servicio') {
        return props.servicios.find((s) => s.id === form.servicio_id)?.turnos_hoy ?? 0;
    }
    return props.reinicio[form.alcance];
});

function abrirReinicio(): void {
    form.reset();
    form.clearErrors();
    abierto.value = true;
}

function reiniciar(): void {
    form.post('/admin/turnos/reiniciar', { preserveScroll: true, onSuccess: () => (abierto.value = false) });
}
</script>

<template>
    <Head title="Turnos de hoy" />

    <header class="flex flex-wrap items-end justify-between gap-4">
        <div class="flex flex-col gap-1">
            <h1 class="font-display text-4xl font-bold text-huv">Turnos de hoy</h1>
            <p class="text-[15px] text-tenue">Todos los turnos sacados hoy, del más reciente al más antiguo.</p>
        </div>
        <Boton variante="peligro" :deshabilitado="reinicio.todos === 0" @click="abrirReinicio">Reinicio de emergencia</Boton>
    </header>

    <div class="flex flex-col gap-4">
        <nav aria-label="Filtrar por estado" class="flex flex-wrap gap-2">
            <Boton
                v-for="e in estados"
                :key="e.valor ?? 'todos'"
                :variante="filtro.estado === e.valor ? 'primario' : 'suave'"
                tamano="sm"
                :aria-pressed="filtro.estado === e.valor"
                @click="filtrar({ estado: e.valor })"
            >
                {{ e.texto }}
                <span class="tabular-nums opacity-80">{{ e.valor === null ? total : conteo[e.valor] }}</span>
            </Boton>
        </nav>
        <div class="grid gap-4 sm:grid-cols-[1fr_16rem]">
            <CampoSelect v-model="servicio" etiqueta="Servicio" :opciones="opcionesServicio" />
            <CampoTexto v-model="buscar" etiqueta="Buscar turno" tipo="search" placeholder="AC-12" />
        </div>
    </div>

    <Tabla
        :columnas="columnas"
        :filas="turnos.data"
        clave-fila="id"
        titulo="Turnos"
        :detalle="turnos.total === 0 ? undefined : `${turnos.from}–${turnos.to} de ${turnos.total}`"
        descripcion="Turnos de hoy"
        :texto-vacio="total === 0 ? 'Hoy todavía no se ha sacado ningún turno' : 'Ningún turno coincide con el filtro'"
        icono-vacio="ticket"
    >
        <template #celda-codigo="{ fila }">
            <span class="whitespace-nowrap">
                <strong class="font-display text-lg">{{ fila.codigo }}</strong>
                <span v-if="fila.prioritario" class="ml-1 text-naranja-texto" title="Prioritario" aria-label="prioritario">★</span>
            </span>
        </template>
        <template #celda-servicio="{ fila }">
            {{ fila.servicio }}
            <span v-if="fila.transferido_desde" class="block text-sm text-tenue">Transferido desde {{ fila.transferido_desde }}</span>
        </template>
        <template #celda-estado="{ fila }"><EstadoTurno :estado="fila.estado === 'llamado' ? 'atendiendo' : fila.estado" /></template>
        <template #celda-asesor="{ fila }">
            <span v-if="fila.asesor">{{ fila.asesor }}<span v-if="fila.caja" class="block text-sm text-tenue">Caja {{ fila.caja }}</span></span>
            <span v-else class="text-tenue">—</span>
        </template>
        <template #celda-sacado="{ fila }"><span class="whitespace-nowrap">{{ hora(fila.sacado) }}</span></template>
        <template #celda-llamado="{ fila }"><span class="whitespace-nowrap">{{ fila.llamado ? hora(fila.llamado) : '—' }}</span></template>
        <template v-if="turnos.last_page > 1" #pie>
            <nav aria-label="Páginas" class="flex items-center justify-between gap-3 px-6 py-4">
                <span class="text-sm text-tenue">Página {{ turnos.current_page }} de {{ turnos.last_page }}</span>
                <div class="flex gap-2">
                    <Link v-if="turnos.prev_page_url" :href="turnos.prev_page_url" preserve-scroll class="contents">
                        <Boton variante="suave" tamano="sm">Anterior</Boton>
                    </Link>
                    <Link v-if="turnos.next_page_url" :href="turnos.next_page_url" preserve-scroll class="contents">
                        <Boton variante="suave" tamano="sm">Siguiente</Boton>
                    </Link>
                </div>
            </nav>
        </template>
    </Tabla>

    <Modal v-model="abierto" titulo="Reinicio de emergencia" descripcion="Borra turnos de hoy: dejan de verse en la cola, la TV y los reportes. El historial guarda una copia de cada uno y quién lo borró." ancho="lg">
        <form id="form-reinicio" class="flex flex-col gap-5" novalidate @submit.prevent="reiniciar">
            <fieldset class="flex flex-col gap-2">
                <legend class="mb-2 font-semibold">¿Qué turnos borrar?</legend>
                <label
                    v-for="a in alcances"
                    :key="a.valor"
                    class="flex cursor-pointer items-start gap-3 rounded-xl border p-4"
                    :class="form.alcance === a.valor ? 'border-huv bg-huv-suave/50' : 'border-borde'"
                >
                    <input v-model="form.alcance" type="radio" name="alcance" :value="a.valor" class="mt-1 size-4 accent-huv" />
                    <span class="flex flex-col">
                        <span class="font-semibold">{{ a.titulo }}<span v-if="a.cuantos !== null" class="font-normal text-tenue"> · {{ a.cuantos }} turnos</span></span>
                        <span class="text-sm text-tenue">{{ a.detalle }}</span>
                    </span>
                </label>
            </fieldset>
            <CampoSelect
                v-if="form.alcance === 'servicio'"
                v-model="form.servicio_id"
                etiqueta="Servicio"
                vacio="Elija el servicio"
                :opciones="servicios.map((s) => ({ valor: s.id, texto: `${s.nombre} · ${s.turnos_hoy} turnos` }))"
                :error="form.errors.servicio_id"
            />
            <CampoTexto
                v-model="form.confirmacion"
                etiqueta="Para confirmar, escriba REINICIAR"
                autocompletar="off"
                :error="form.errors.confirmacion ?? form.errors.alcance"
            />
        </form>
        <template #acciones>
            <Boton variante="fantasma" @click="abierto = false">Cancelar</Boton>
            <Boton
                tipo="submit"
                form="form-reinicio"
                variante="peligro"
                :cargando="form.processing"
                :deshabilitado="form.confirmacion !== 'REINICIAR' || cuantos === 0"
            >
                Borrar {{ cuantos === 1 ? '1 turno' : `${cuantos} turnos` }}
            </Boton>
        </template>
    </Modal>
</template>
