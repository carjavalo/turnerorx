<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import Boton from '@/components/Boton.vue';
import CampoSelect from '@/components/CampoSelect.vue';
import CampoTexto from '@/components/CampoTexto.vue';
import ConfirmarEliminacion from '@/components/ConfirmarEliminacion.vue';
import Icono from '@/components/Icono.vue';
import Modal from '@/components/Modal.vue';
import Tabla from '@/components/Tabla.vue';
import { avisarErroresSueltos, useEliminar } from '@/composables/useEliminar';
import AdminLayout from '@/layouts/AdminLayout.vue';
import type { Caja, EstadoCaja } from '@/types/catalogo';

// Cajas o ventanillas de la sede (F4-C03). El número es el que anuncian la voz y la TV.
defineOptions({ layout: AdminLayout });

const props = defineProps<{ cajas: Caja[] }>();

const columnas = [
    { clave: 'numero_caja', titulo: 'N.º', ancho: '5rem' },
    { clave: 'nombre', titulo: 'Nombre' },
    { clave: 'ubicacion', titulo: 'Ubicación' },
    { clave: 'estado', titulo: 'Estado' },
    { clave: 'ocupada_por', titulo: 'En uso por' },
];

const estados: { valor: EstadoCaja; texto: string }[] = [
    { valor: 'activa', texto: 'Activa' },
    { valor: 'inactiva', texto: 'Inactiva (no se puede seleccionar)' },
];

const editando = ref<Caja | null>(null);
const abierto = ref(false);
const form = useForm({ numero_caja: '', nombre: '', ubicacion: '', descripcion: '', estado: 'activa' as EstadoCaja });
const campos = Object.keys(form.data());

const siguienteNumero = computed(() => Math.max(0, ...props.cajas.map((c) => c.numero_caja)) + 1);
const activas = computed(() => props.cajas.filter((c) => c.estado === 'activa').length);

function nueva(): void {
    editando.value = null;
    form.defaults({ numero_caja: String(siguienteNumero.value), nombre: `Caja ${siguienteNumero.value}`, ubicacion: '', descripcion: '', estado: 'activa' });
    form.reset();
    form.clearErrors();
    abierto.value = true;
}

function editar(caja: Caja): void {
    editando.value = caja;
    form.defaults({
        numero_caja: String(caja.numero_caja),
        nombre: caja.nombre,
        ubicacion: caja.ubicacion ?? '',
        descripcion: caja.descripcion ?? '',
        estado: caja.estado,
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
        form.put(`/admin/cajas/${editando.value.id}`, opciones);
    } else {
        form.post('/admin/cajas', opciones);
    }
}

const eliminacion = useEliminar('/admin/cajas');
const enUso = computed(() => props.cajas.filter((c) => c.ocupada_por !== null).length);
const liberando = ref<number | null>(null);

function liberar(caja: Caja): void {
    router.post(`/admin/cajas/${caja.id}/liberar`, {}, {
        preserveScroll: true,
        onStart: () => (liberando.value = caja.id),
        onFinish: () => (liberando.value = null),
    });
}

function hora(iso: string | null): string {
    return iso ? new Date(iso).toLocaleTimeString('es-CO', { hour: '2-digit', minute: '2-digit' }) : '';
}
</script>

<template>
    <Head title="Cajas" />

    <header class="flex flex-wrap items-end justify-between gap-4">
        <div class="flex flex-col gap-1">
            <h1 class="font-display text-4xl font-bold text-huv">Cajas</h1>
            <p class="text-[15px] text-tenue">Ventanillas donde los asesores atienden. El número es el que se anuncia en la TV.</p>
        </div>
        <Boton @click="nueva"><Icono nombre="mas" :tamano="18" />Nueva caja</Boton>
    </header>

    <Tabla
        :columnas="columnas"
        :filas="cajas"
        clave-fila="id"
        titulo="Todas las cajas"
        :detalle="`${activas} activas de ${cajas.length} · ${enUso} en uso`"
        descripcion="Cajas de la sede"
        texto-vacio="Aún no hay cajas"
        detalle-vacio="Cree la primera para que los asesores puedan atender."
        icono-vacio="cajas"
    >
        <template #celda-numero_caja="{ valor }"><strong class="font-display text-lg">{{ valor }}</strong></template>
        <template #celda-nombre="{ fila }">
            <span class="font-medium">{{ fila.nombre }}</span>
            <span v-if="fila.descripcion" class="block text-sm text-tenue">{{ fila.descripcion }}</span>
        </template>
        <template #celda-ubicacion="{ valor }"><span :class="{ 'text-tenue': !valor }">{{ valor ?? '—' }}</span></template>
        <template #celda-estado="{ fila }">
            <span
                class="inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-sm font-semibold"
                :class="fila.estado === 'activa' ? 'bg-exito-suave text-exito' : 'bg-pausa-suave text-pausa'"
            >
                <span aria-hidden="true">{{ fila.estado === 'activa' ? '●' : '‖' }}</span>{{ fila.estado === 'activa' ? 'Activa' : 'Inactiva' }}
            </span>
        </template>
        <template #celda-ocupada_por="{ fila }">
            <span v-if="fila.ocupada_por" class="inline-flex flex-col">
                <span class="font-medium">{{ fila.ocupada_por }}</span>
                <span class="text-sm text-tenue">desde las {{ hora(fila.ocupada_desde) }}</span>
            </span>
            <span v-else class="text-tenue">Libre</span>
        </template>
        <template #fila-acciones="{ fila }">
            <Boton
                v-if="fila.ocupada_por"
                variante="suave"
                tamano="sm"
                :cargando="liberando === fila.id"
                :aria-label="`Liberar ${fila.nombre}`"
                @click="liberar(fila)"
            >
                Liberar
            </Boton>
            <Boton variante="fantasma" tamano="sm" :aria-label="`Editar ${fila.nombre}`" @click="editar(fila)">Editar</Boton>
            <Boton variante="fantasma" tamano="sm" :aria-label="`Eliminar ${fila.nombre}`" @click="eliminacion.pedir(fila.id, fila.nombre)">Eliminar</Boton>
        </template>
        <template #vacio>
            <div class="flex flex-col items-center gap-3 py-8 text-center">
                <p class="font-semibold">Aún no hay cajas</p>
                <Boton variante="secundario" @click="nueva">Crear la primera</Boton>
            </div>
        </template>
    </Tabla>

    <Modal v-model="abierto" :titulo="editando ? `Editar ${editando.nombre}` : 'Nueva caja'" :sucio="form.isDirty" formulario="form-caja">
        <form id="form-caja" class="grid gap-4 sm:grid-cols-[8rem_1fr]" novalidate @submit.prevent="guardar">
            <CampoTexto v-model="form.numero_caja" etiqueta="Número" tipo="number" inputmode="numeric" min="1" :error="form.errors.numero_caja" required />
            <CampoTexto v-model="form.nombre" etiqueta="Nombre" :error="form.errors.nombre" required />
            <CampoTexto v-model="form.ubicacion" etiqueta="Ubicación (opcional)" :error="form.errors.ubicacion" class="sm:col-span-2" />
            <CampoTexto v-model="form.descripcion" etiqueta="Descripción (opcional)" :error="form.errors.descripcion" class="sm:col-span-2" />
            <CampoSelect v-model="form.estado" etiqueta="Estado" :opciones="estados" :error="form.errors.estado" class="sm:col-span-2" />
        </form>
        <template #acciones="{ cerrar }">
            <Boton variante="fantasma" @click="cerrar">Cancelar</Boton>
            <Boton tipo="submit" form="form-caja" :cargando="form.processing">{{ editando ? 'Guardar cambios' : 'Crear caja' }}</Boton>
        </template>
    </Modal>

    <ConfirmarEliminacion
        v-model="eliminacion.abierto.value"
        :nombre="eliminacion.objetivo.value?.nombre ?? ''"
        :enviando="eliminacion.enviando.value"
        @confirmar="eliminacion.confirmar"
    />
</template>
