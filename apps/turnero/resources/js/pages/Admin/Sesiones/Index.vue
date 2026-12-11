<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import Boton from '@/components/Boton.vue';
import Modal from '@/components/Modal.vue';
import Tabla from '@/components/Tabla.vue';
import { avisarErroresSueltos } from '@/composables/useEliminar';
import AdminLayout from '@/layouts/AdminLayout.vue';
import { hora } from '@/lib/tiempo';
import type { SesionAbierta } from '@/types/administracion';

// Sesiones abiertas (F4-A01). Cerrar una sesión suelta su caja y su actividad no presencial;
// esa persona sale en su siguiente acción. No se actualiza sola para no mantener viva la
// sesión del administrador: el botón «Actualizar» vuelve a consultar.
defineOptions({ layout: AdminLayout });

const props = defineProps<{ sesiones: SesionAbierta[]; timeoutMinutos: number }>();

const columnas = [
    { clave: 'nombre', titulo: 'Usuario' },
    { clave: 'puesto', titulo: 'Puesto' },
    { clave: 'inicio', titulo: 'Entró' },
    { clave: 'ultima_actividad', titulo: 'Última acción' },
    { clave: 'estado', titulo: 'Estado' },
];

const vigentes = computed(() => props.sesiones.filter((s) => !s.vencida).length);
const vencidas = computed(() => props.sesiones.filter((s) => s.vencida && !s.propia).length);
const otras = computed(() => props.sesiones.filter((s) => !s.propia).length);

type Pedido = { tipo: 'una'; sesion: SesionAbierta } | { tipo: 'vencidas' } | { tipo: 'todas' };
const pedido = ref<Pedido | null>(null);
const abierto = ref(false);
const enviando = ref(false);
const actualizando = ref(false);

function pedir(p: Pedido): void {
    pedido.value = p;
    abierto.value = true;
}

const textoConfirmar = computed(() => {
    const p = pedido.value;
    if (p === null) {
        return { titulo: '', cuerpo: '', boton: '' };
    }
    if (p.tipo === 'una') {
        return {
            titulo: `¿Cerrar la sesión de ${p.sesion.nombre}?`,
            cuerpo: p.sesion.caja
                ? `Se libera ${p.sesion.caja}. Si sigue frente al equipo, tendrá que volver a entrar.`
                : 'Si sigue frente al equipo, tendrá que volver a entrar.',
            boton: 'Cerrar sesión',
        };
    }
    if (p.tipo === 'vencidas') {
        return {
            titulo: `¿Limpiar ${vencidas.value === 1 ? 'la sesión vencida' : `las ${vencidas.value} sesiones vencidas`}?`,
            cuerpo: `Son cuentas sin actividad hace más de ${props.timeoutMinutos} min. Se liberan sus cajas.`,
            boton: 'Limpiar vencidas',
        };
    }
    return {
        titulo: `¿Cerrar ${otras.value === 1 ? 'la otra sesión' : `las otras ${otras.value} sesiones`}?`,
        cuerpo: 'Todos, menos usted, tendrán que volver a entrar. Los asesores pierden la caja que tenían.',
        boton: 'Cerrar todas',
    };
});

function confirmar(): void {
    const p = pedido.value;
    if (p === null) {
        return;
    }
    const opciones = {
        preserveScroll: true,
        onError: (e: Record<string, string>) => avisarErroresSueltos(e, []),
        onStart: () => (enviando.value = true),
        onFinish: () => {
            enviando.value = false;
            abierto.value = false;
        },
    };
    if (p.tipo === 'una') {
        router.delete(`/admin/sesiones/${p.sesion.id}`, opciones);
    } else {
        router.post('/admin/sesiones/cerrar', { alcance: p.tipo }, opciones);
    }
}

function actualizar(): void {
    router.reload({ onStart: () => (actualizando.value = true), onFinish: () => (actualizando.value = false) });
}

function haceCuanto(iso: string | null): string {
    if (!iso) {
        return '—';
    }
    const min = Math.max(0, Math.round((Date.now() - new Date(iso).getTime()) / 60000));
    if (min < 1) {
        return 'hace un momento';
    }
    return min < 60 ? `hace ${min} min` : `hace ${Math.floor(min / 60)} h ${min % 60} min`;
}
</script>

<template>
    <Head title="Sesiones" />

    <header class="flex flex-wrap items-end justify-between gap-4">
        <div class="flex flex-col gap-1">
            <h1 class="font-display text-4xl font-bold text-huv">Sesiones</h1>
            <p class="text-[15px] text-tenue">
                Quién tiene la sesión abierta. Una cuenta sin actividad en {{ timeoutMinutos }} min queda vencida y suelta su caja.
            </p>
        </div>
        <Boton variante="secundario" :cargando="actualizando" @click="actualizar">Actualizar</Boton>
    </header>

    <Tabla
        :columnas="columnas"
        :filas="sesiones"
        clave-fila="id"
        titulo="Sesiones abiertas"
        :detalle="`${vigentes} activas${vencidas > 0 ? ` · ${vencidas} vencidas` : ''}`"
        descripcion="Usuarios con sesión abierta"
        texto-vacio="Nadie tiene la sesión abierta"
        icono-vacio="llave"
    >
        <template #acciones>
            <Boton v-if="vencidas > 0" variante="suave" tamano="sm" @click="pedir({ tipo: 'vencidas' })">Limpiar vencidas</Boton>
            <Boton v-if="otras > 0" variante="peligro" tamano="sm" @click="pedir({ tipo: 'todas' })">Cerrar todas las demás</Boton>
        </template>
        <template #celda-nombre="{ fila }">
            <span class="font-medium">{{ fila.nombre }}</span>
            <span v-if="fila.propia" class="ml-2 rounded-full bg-huv-suave px-2 py-0.5 text-xs font-semibold text-huv">Usted</span>
            <span class="block text-sm text-tenue" :title="fila.ip ? `IP ${fila.ip}` : undefined">{{ fila.usuario }} · {{ fila.rol.toLowerCase() }}</span>
        </template>
        <template #celda-puesto="{ fila }">
            <span v-if="fila.no_presencial" class="inline-flex flex-col">
                <span class="font-medium">No presencial</span>
                <span class="text-sm text-tenue">{{ fila.no_presencial }}</span>
            </span>
            <span v-else-if="fila.caja" class="font-medium">{{ fila.caja }}</span>
            <span v-else class="text-tenue">—</span>
        </template>
        <template #celda-inicio="{ fila }"><span class="whitespace-nowrap">{{ fila.inicio ? hora(fila.inicio) : '—' }}</span></template>
        <template #celda-ultima_actividad="{ fila }"><span class="whitespace-nowrap">{{ haceCuanto(fila.ultima_actividad) }}</span></template>
        <template #celda-estado="{ fila }">
            <span
                class="inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-sm font-semibold whitespace-nowrap"
                :class="fila.vencida ? 'bg-pausa-suave text-pausa' : 'bg-exito-suave text-exito'"
            >
                <span aria-hidden="true">{{ fila.vencida ? '‖' : '●' }}</span>{{ fila.vencida ? 'Vencida' : 'Activa' }}
            </span>
        </template>
        <template #fila-acciones="{ fila }">
            <Boton
                v-if="!fila.propia"
                variante="fantasma"
                tamano="sm"
                :aria-label="`Cerrar la sesión de ${fila.nombre}`"
                @click="pedir({ tipo: 'una', sesion: fila })"
            >
                Cerrar sesión
            </Boton>
        </template>
    </Tabla>

    <Modal v-model="abierto" :titulo="textoConfirmar.titulo">
        <p class="text-[15px]">{{ textoConfirmar.cuerpo }}</p>
        <template #acciones>
            <Boton variante="fantasma" @click="abierto = false">Cancelar</Boton>
            <Boton variante="peligro" :cargando="enviando" @click="confirmar">{{ textoConfirmar.boton }}</Boton>
        </template>
    </Modal>
</template>
