<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import Boton from '@/components/Boton.vue';
import CampoSelect from '@/components/CampoSelect.vue';
import CampoTexto from '@/components/CampoTexto.vue';
import ConfirmarEliminacion from '@/components/ConfirmarEliminacion.vue';
import Icono from '@/components/Icono.vue';
import Interruptor from '@/components/Interruptor.vue';
import Modal from '@/components/Modal.vue';
import Tabla from '@/components/Tabla.vue';
import { avisarErroresSueltos, useEliminar } from '@/composables/useEliminar';
import AdminLayout from '@/layouts/AdminLayout.vue';
import type { EstadoServicio, NivelServicio, Servicio, ServicioPrincipal } from '@/types/catalogo';

// Servicios y subservicios (F4-C01). Dos niveles: un servicio puede agrupar subservicios;
// el código es el prefijo del turno (CP-001).
defineOptions({ layout: AdminLayout });

const props = defineProps<{ servicios: ServicioPrincipal[] }>();

type Fila = Servicio & { hijos: number };

// Árbol aplanado: cada servicio seguido de sus subservicios (sangrados).
const filas = computed<Fila[]>(() =>
    props.servicios.flatMap((s) => [{ ...s, hijos: s.subservicios.length }, ...s.subservicios.map((sub) => ({ ...sub, hijos: 0 }))]),
);
const activos = computed(() => filas.value.filter((f) => f.estado === 'activo').length);

const columnas = [
    { clave: 'nombre', titulo: 'Servicio' },
    { clave: 'codigo', titulo: 'Código', ancho: '7rem' },
    { clave: 'opciones', titulo: 'Opciones' },
    { clave: 'estado', titulo: 'Estado', ancho: '8rem' },
];

const niveles: { valor: NivelServicio; texto: string }[] = [
    { valor: 'servicio', texto: 'Servicio principal' },
    { valor: 'subservicio', texto: 'Subservicio de otro servicio' },
];
const estados: { valor: EstadoServicio; texto: string }[] = [
    { valor: 'activo', texto: 'Activo' },
    { valor: 'inactivo', texto: 'Inactivo (no aparece en el kiosko)' },
];

const editando = ref<Fila | null>(null);
const abierto = ref(false);
type DatosForm = {
    nombre: string;
    codigo: string;
    descripcion: string;
    nivel: NivelServicio;
    servicio_padre_id: number | null;
    estado: EstadoServicio;
    orden: string;
    ocultar_turno: boolean;
    requiere_priorizacion: boolean;
};
const form = useForm<DatosForm>({
    nombre: '',
    codigo: '',
    descripcion: '',
    nivel: 'servicio',
    servicio_padre_id: null,
    estado: 'activo',
    orden: '',
    ocultar_turno: false,
    requiere_priorizacion: false,
});
const campos = Object.keys(form.data());

// Padres posibles: servicios principales distintos del que se edita.
const padres = computed(() => props.servicios.filter((s) => s.id !== editando.value?.id).map((s) => ({ valor: s.id, texto: s.nombre })));
const agrupa = computed(() => (editando.value?.hijos ?? 0) > 0);

function abrir(fila: Fila | null, datos: Partial<DatosForm> = {}): void {
    editando.value = fila;
    form.defaults({
        nombre: fila?.nombre ?? '',
        codigo: fila?.codigo ?? '',
        descripcion: fila?.descripcion ?? '',
        nivel: fila?.nivel ?? 'servicio',
        servicio_padre_id: fila?.servicio_padre_id ?? null,
        estado: fila?.estado ?? 'activo',
        orden: fila ? String(fila.orden) : '',
        ocultar_turno: fila?.ocultar_turno ?? false,
        requiere_priorizacion: fila?.requiere_priorizacion ?? false,
        ...datos,
    });
    form.reset();
    form.clearErrors();
    abierto.value = true;
}

function guardar(): void {
    const opciones = {
        preserveScroll: true,
        onSuccess: () => (abierto.value = false),
        onError: (e: Record<string, string>) => avisarErroresSueltos(e, campos),
    };
    if (editando.value) {
        form.put(`/admin/servicios/${editando.value.id}`, opciones);
    } else {
        form.post('/admin/servicios', opciones);
    }
}

const eliminacion = useEliminar('/admin/servicios');
</script>

<template>
    <Head title="Servicios" />

    <header class="flex flex-wrap items-end justify-between gap-4">
        <div class="flex flex-col gap-1">
            <h1 class="font-display text-4xl font-bold text-huv">Servicios</h1>
            <p class="text-[15px] text-tenue">Lo que el paciente elige en el kiosko. El código es el prefijo del turno (p. ej. CP-001).</p>
        </div>
        <Boton @click="abrir(null)"><Icono nombre="mas" :tamano="18" />Nuevo servicio</Boton>
    </header>

    <Tabla
        :columnas="columnas"
        :filas="filas"
        clave-fila="id"
        titulo="Catálogo"
        :detalle="`${activos} activos de ${filas.length}`"
        descripcion="Servicios y subservicios de la sede"
        texto-vacio="Aún no hay servicios"
        detalle-vacio="Cree el primero para que el kiosko pueda emitir turnos."
        icono-vacio="servicios"
    >
        <template #celda-nombre="{ fila }">
            <div :class="{ 'border-l-2 border-borde pl-4': fila.nivel === 'subservicio' }">
                <span :class="fila.nivel === 'subservicio' ? 'font-medium' : 'font-semibold'">{{ fila.nombre }}</span>
                <span v-if="fila.hijos" class="ml-2 text-sm text-tenue">{{ fila.hijos }} {{ fila.hijos === 1 ? 'subservicio' : 'subservicios' }}</span>
                <span v-if="fila.descripcion" class="block text-sm text-tenue">{{ fila.descripcion }}</span>
            </div>
        </template>
        <template #celda-codigo="{ fila }">
            <code v-if="fila.codigo" class="rounded-md bg-fondo px-2 py-1 font-mono text-sm font-semibold text-huv">{{ fila.codigo }}</code>
            <span v-else class="text-tenue">—</span>
        </template>
        <template #celda-opciones="{ fila }">
            <div class="flex flex-wrap gap-1.5 text-[13px]">
                <span v-if="fila.requiere_priorizacion" class="rounded-full bg-naranja-suave px-2.5 py-0.5 font-semibold text-naranja-tinta">Pregunta prioridad</span>
                <span v-if="fila.ocultar_turno" class="rounded-full bg-pausa-suave px-2.5 py-0.5 font-semibold text-pausa">Oculto en TV</span>
                <span v-if="!fila.requiere_priorizacion && !fila.ocultar_turno" class="text-tenue">—</span>
            </div>
        </template>
        <template #celda-estado="{ fila }">
            <span
                class="inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-sm font-semibold"
                :class="fila.estado === 'activo' ? 'bg-exito-suave text-exito' : 'bg-pausa-suave text-pausa'"
            >
                <span aria-hidden="true">{{ fila.estado === 'activo' ? '●' : '‖' }}</span>{{ fila.estado === 'activo' ? 'Activo' : 'Inactivo' }}
            </span>
        </template>
        <template #fila-acciones="{ fila }">
            <Boton
                v-if="fila.nivel === 'servicio'"
                variante="fantasma" tamano="sm"
                :aria-label="`Agregar subservicio a ${fila.nombre}`"
                @click="abrir(null, { nivel: 'subservicio', servicio_padre_id: fila.id })"
            >
                + Sub
            </Boton>
            <Boton variante="fantasma" tamano="sm" :aria-label="`Editar ${fila.nombre}`" @click="abrir(fila)">Editar</Boton>
            <Boton variante="fantasma" tamano="sm" :aria-label="`Eliminar ${fila.nombre}`" @click="eliminacion.pedir(fila.id, fila.nombre)">Eliminar</Boton>
        </template>
    </Tabla>

    <Modal v-model="abierto" ancho="lg" :sucio="form.isDirty" formulario="form-servicio" :titulo="editando ? `Editar ${editando.nombre}` : form.nivel === 'subservicio' ? 'Nuevo subservicio' : 'Nuevo servicio'">
        <form id="form-servicio" class="grid gap-4 sm:grid-cols-[1fr_9rem]" novalidate @submit.prevent="guardar">
            <CampoTexto v-model="form.nombre" etiqueta="Nombre" :error="form.errors.nombre" required />
            <CampoTexto v-model="form.codigo" etiqueta="Código" :error="form.errors.codigo" maxlength="10" autocapitalize="characters" class="uppercase" />
            <CampoSelect v-model="form.nivel" etiqueta="Tipo" :opciones="niveles" :error="form.errors.nivel" :disabled="agrupa" class="sm:col-span-2" />
            <CampoSelect
                v-if="form.nivel === 'subservicio'"
                v-model="form.servicio_padre_id"
                etiqueta="Servicio principal"
                :opciones="padres"
                vacio="Elija un servicio"
                :error="form.errors.servicio_padre_id"
                class="sm:col-span-2"
            />
            <CampoTexto v-model="form.descripcion" etiqueta="Descripción (opcional)" :error="form.errors.descripcion" class="sm:col-span-2" />
            <CampoSelect v-model="form.estado" etiqueta="Estado" :opciones="estados" :error="form.errors.estado" />
            <CampoTexto v-model="form.orden" etiqueta="Orden" tipo="number" inputmode="numeric" min="0" :error="form.errors.orden" />
            <div class="flex flex-col gap-4 rounded-xl bg-fondo p-4 sm:col-span-2">
                <Interruptor
                    v-model="form.requiere_priorizacion"
                    etiqueta="Preguntar prioridad en el kiosko"
                    :detalle="agrupa ? 'La preguntan sus subservicios.' : 'El paciente indica si es prioritario (adulto mayor, embarazo, discapacidad).'"
                    :deshabilitado="agrupa"
                />
                <Interruptor v-model="form.ocultar_turno" etiqueta="Ocultar turnos en la TV" detalle="Sus turnos no se anuncian ni se muestran en la pantalla." />
            </div>
        </form>
        <p v-if="agrupa" class="text-sm text-tenue">Este servicio agrupa subservicios: no puede convertirse en subservicio.</p>
        <template #acciones="{ cerrar }">
            <Boton variante="fantasma" @click="cerrar">Cancelar</Boton>
            <Boton tipo="submit" form="form-servicio" :cargando="form.processing">{{ editando ? 'Guardar cambios' : 'Crear' }}</Boton>
        </template>
    </Modal>

    <ConfirmarEliminacion
        v-model="eliminacion.abierto.value"
        :nombre="eliminacion.objetivo.value?.nombre ?? ''"
        :enviando="eliminacion.enviando.value"
        @confirmar="eliminacion.confirmar"
    />
</template>
