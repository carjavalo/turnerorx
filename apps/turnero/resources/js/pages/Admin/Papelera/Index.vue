<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import Boton from '@/components/Boton.vue';
import Tabla from '@/components/Tabla.vue';
import { avisarErroresSueltos } from '@/composables/useEliminar';
import AdminLayout from '@/layouts/AdminLayout.vue';
import { hora } from '@/lib/tiempo';

// Papelera (ADR-13): nada se borra de la base. Lo eliminado queda aquí con quién y cuándo,
// y se restaura con un clic. Los turnos solo vuelven a la cola si son de hoy.
defineOptions({ layout: AdminLayout });

interface Eliminado {
    [clave: string]: unknown;
    id: number;
    nombre: string;
    detalle: string | null;
    eliminado_en: string | null;
    eliminado_por: string | null;
    restaurable?: boolean;
}

type Tipo = 'usuarios' | 'servicios' | 'cajas' | 'multimedia' | 'turnos';

const props = defineProps<{
    usuarios: Eliminado[];
    servicios: Eliminado[];
    cajas: Eliminado[];
    multimedia: Eliminado[];
    turnos: Eliminado[];
    totalTurnos: number;
    maxTurnos: number;
}>();

type Pestana = { tipo: Tipo; texto: string; singular: string };
const USUARIOS: Pestana = { tipo: 'usuarios', texto: 'Usuarios', singular: 'usuario' };
const pestanas: Pestana[] = [
    USUARIOS,
    { tipo: 'servicios', texto: 'Servicios', singular: 'servicio' },
    { tipo: 'cajas', texto: 'Cajas', singular: 'caja' },
    { tipo: 'multimedia', texto: 'Pantalla TV', singular: 'archivo' },
    { tipo: 'turnos', texto: 'Turnos', singular: 'turno' },
];

// Abre en la primera pestaña que tenga algo.
const activa = ref<Tipo>(pestanas.find((p) => props[p.tipo].length > 0)?.tipo ?? 'usuarios');
const pestana = computed<Pestana>(() => pestanas.find((p) => p.tipo === activa.value) ?? USUARIOS);
const filas = computed(() => props[activa.value]);
const total = (tipo: Tipo): number => (tipo === 'turnos' ? props.totalTurnos : props[tipo].length);

const columnas = [
    { clave: 'nombre', titulo: 'Qué' },
    { clave: 'eliminado_en', titulo: 'Eliminado' },
    { clave: 'eliminado_por', titulo: 'Por' },
];

const restaurando = ref<number | null>(null);

function restaurar(fila: Eliminado): void {
    router.post(`/admin/papelera/${activa.value}/${fila.id}/restaurar`, {}, {
        preserveScroll: true,
        onStart: () => (restaurando.value = fila.id),
        onFinish: () => (restaurando.value = null),
        onError: (e: Record<string, string>) => avisarErroresSueltos(e, []),
    });
}

function cuando(iso: string | null): string {
    if (!iso) {
        return '—';
    }
    // Hoy solo la hora; otro día, «12 dic · 09:50».
    const dia = new Date(iso).toDateString() === new Date().toDateString() ? 'Hoy' : new Date(iso).toLocaleDateString('es-CO', { day: 'numeric', month: 'short' });

    return `${dia} · ${hora(iso)}`;
}
</script>

<template>
    <Head title="Papelera" />

    <header class="flex flex-col gap-1">
        <h1 class="font-display text-4xl font-bold text-huv">Papelera</h1>
        <p class="max-w-3xl text-[15px] text-tenue">
            Lo que se elimina no se borra: queda aquí con quién y cuándo, y se puede restaurar. Los reportes y el historial lo siguen contando.
        </p>
    </header>

    <div class="flex flex-wrap gap-1 self-start rounded-xl bg-white p-1 shadow-superficie" role="group" aria-label="Qué ver">
        <button
            v-for="p in pestanas"
            :key="p.tipo"
            type="button"
            class="pulsable inline-flex min-h-9 items-center gap-2 rounded-lg px-3.5 text-sm transition-colors duration-150"
            :class="activa === p.tipo ? 'bg-huv-suave font-semibold text-huv' : 'font-medium text-tenue hover:text-tinta'"
            :aria-pressed="activa === p.tipo"
            @click="activa = p.tipo"
        >
            {{ p.texto }}
            <span class="rounded-full px-2 text-xs font-semibold tabular-nums" :class="total(p.tipo) > 0 ? 'bg-naranja-suave text-naranja-tinta' : 'bg-fondo text-tenue'">
                {{ total(p.tipo) }}
            </span>
        </button>
    </div>

    <Tabla
        :columnas="columnas"
        :filas="filas"
        clave-fila="id"
        :titulo="pestana.texto"
        :detalle="filas.length === 1 ? `1 ${pestana.singular} eliminado` : `${filas.length} eliminados`"
        :descripcion="`${pestana.texto} en la papelera`"
        :texto-vacio="`No hay ${pestana.texto.toLowerCase()} en la papelera`"
        detalle-vacio="Lo que se elimine aparecerá aquí."
        icono-vacio="papelera"
    >
        <template #celda-nombre="{ fila }">
            <span class="font-medium">{{ fila.nombre }}</span>
            <span v-if="fila.detalle" class="block text-sm text-tenue">{{ fila.detalle }}</span>
        </template>
        <template #celda-eliminado_en="{ fila }"><span class="whitespace-nowrap">{{ cuando(fila.eliminado_en) }}</span></template>
        <template #celda-eliminado_por="{ fila }">
            <span :class="fila.eliminado_por ? '' : 'text-tenue'">{{ fila.eliminado_por ?? 'El sistema' }}</span>
        </template>
        <template #fila-acciones="{ fila }">
            <Boton
                v-if="fila.restaurable !== false"
                variante="secundario"
                tamano="sm"
                :cargando="restaurando === fila.id"
                :aria-label="`Restaurar ${fila.nombre}`"
                @click="restaurar(fila)"
            >
                Restaurar
            </Boton>
            <span v-else class="text-sm whitespace-nowrap text-tenue" title="Solo los turnos de hoy vuelven a la cola">Solo consulta</span>
        </template>
        <template v-if="activa === 'turnos'" #pie>
            <p class="text-sm text-tenue">
                Solo los turnos de hoy vuelven a la cola.
                <template v-if="totalTurnos > maxTurnos">Se muestran los {{ maxTurnos }} eliminados más recientes de {{ totalTurnos }}.</template>
            </p>
        </template>
    </Tabla>
</template>
