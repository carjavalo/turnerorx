<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import Boton from '@/components/Boton.vue';
import CampoTexto from '@/components/CampoTexto.vue';
import ConfirmarEliminacion from '@/components/ConfirmarEliminacion.vue';
import EstadoVacio from '@/components/EstadoVacio.vue';
import Interruptor from '@/components/Interruptor.vue';
import Tarjeta from '@/components/Tarjeta.vue';
import { avisarErroresSueltos, useEliminar } from '@/composables/useEliminar';
import AdminLayout from '@/layouts/AdminLayout.vue';
import type { ArchivoAdmin } from '@/types/tv';

// Pantalla TV (F4-D03, F4-D04): barra de avisos y multimedia que rota a la derecha.
// Los cambios llegan solos a las TV encendidas en unos segundos.
defineOptions({ layout: AdminLayout });

const props = defineProps<{
    barra: { activo: boolean; mensaje: string; velocidad: number };
    multimedia: ArchivoAdmin[];
    limites: { formatos: string; max_mb: number };
}>();

const avisos = useForm({ activo: props.barra.activo, mensaje: props.barra.mensaje, velocidad: String(props.barra.velocidad) });
function guardarAvisos(): void {
    avisos.put('/admin/tv/avisos', { preserveScroll: true, onError: (e) => avisarErroresSueltos(e, ['activo', 'mensaje', 'velocidad']) });
}

const subida = useForm<{ archivo: File | null; nombre: string; duracion: string }>({ archivo: null, nombre: '', duracion: '10' });
const selector = ref<HTMLInputElement | null>(null);
const aceptados = computed(() =>
    props.limites.formatos
        .split(',')
        .map((f) => `.${f}`)
        .join(','),
);
function elegirArchivo(evento: Event): void {
    const archivo = (evento.target as HTMLInputElement).files?.[0] ?? null;
    subida.archivo = archivo;
    if (archivo && subida.nombre.trim() === '') {
        subida.nombre = archivo.name.replace(/\.[^.]+$/, '');
    }
}
function subir(): void {
    subida.post('/admin/tv/multimedia', {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            subida.reset();
            if (selector.value) {
                selector.value.value = '';
            }
        },
        onError: (e) => avisarErroresSueltos(e, ['archivo', 'nombre', 'duracion']),
    });
}

const trabajando = ref<string | null>(null);
function actualizar(m: ArchivoAdmin, cambios: Partial<Pick<ArchivoAdmin, 'activo' | 'duracion' | 'nombre'>>): void {
    router.put(`/admin/tv/multimedia/${m.id}`, { nombre: m.nombre, duracion: m.duracion, activo: m.activo, ...cambios }, {
        preserveScroll: true,
        onStart: () => (trabajando.value = `a${m.id}`),
        onFinish: () => (trabajando.value = null),
        onError: (e) => avisarErroresSueltos(e, []),
    });
}
function mover(m: ArchivoAdmin, direccion: 'arriba' | 'abajo'): void {
    router.post(`/admin/tv/multimedia/${m.id}/orden`, { direccion }, {
        preserveScroll: true,
        onStart: () => (trabajando.value = `o${m.id}`),
        onFinish: () => (trabajando.value = null),
    });
}

const eliminacion = useEliminar('/admin/tv/multimedia');
// La TV se abre en otra pestaña para revisar cómo queda.
function abrirTv(): void {
    window.open('/tv', '_blank', 'noopener');
}
const activos = computed(() => props.multimedia.filter((m) => m.activo).length);
const megas = (bytes: number): string => `${(bytes / 1048576).toFixed(1)} MB`;
</script>

<template>
    <Head title="Pantalla TV" />

    <header class="flex flex-wrap items-end justify-between gap-4">
        <div class="flex flex-col gap-1">
            <h1 class="font-display text-4xl font-bold text-huv">Pantalla TV</h1>
            <p class="text-[15px] text-tenue">Lo que ve la sala de espera además de los turnos. Las TV encendidas se actualizan solas en unos segundos.</p>
        </div>
        <Boton variante="secundario" @click="abrirTv">Abrir la TV</Boton>
    </header>

    <Tarjeta titulo="Barra de avisos" detalle="Texto que corre en la franja naranja de abajo.">
        <form class="flex flex-col gap-5" @submit.prevent="guardarAvisos">
            <Interruptor v-model="avisos.activo" etiqueta="Mostrar la barra de avisos" detalle="Si la apaga, la franja desaparece de la TV." />
            <label class="flex flex-col gap-2">
                <span class="text-sm font-semibold">Mensaje</span>
                <textarea
                    v-model="avisos.mensaje"
                    rows="3"
                    maxlength="2000"
                    class="rounded-xl border border-borde bg-white px-4 py-3 text-[17px] leading-snug outline-none focus-visible:border-huv focus-visible:ring-4 focus-visible:ring-huv/15"
                    :aria-invalid="Boolean(avisos.errors.mensaje)"
                ></textarea>
                <span v-if="avisos.errors.mensaje" class="text-sm text-[#b42318]">{{ avisos.errors.mensaje }}</span>
                <span class="text-sm text-tenue">Separe las ideas con «•». {{ avisos.mensaje.length }} de 2000 caracteres.</span>
            </label>
            <CampoTexto v-model="avisos.velocidad" etiqueta="Segundos por vuelta (más = más lento)" tipo="number" :error="avisos.errors.velocidad" class="max-w-xs" />
            <div>
                <Boton tipo="submit" :cargando="avisos.processing" :deshabilitado="!avisos.isDirty">Guardar avisos</Boton>
            </div>
        </form>
    </Tarjeta>

    <Tarjeta titulo="Multimedia" :detalle="`${activos} de ${multimedia.length} en rotación · imágenes y videos sin sonido`">
        <form class="grid items-start gap-4 rounded-2xl bg-fondo p-5 sm:grid-cols-2 xl:grid-cols-[minmax(0,2fr)_minmax(0,2fr)_9rem_auto]" @submit.prevent="subir">
            <label class="flex flex-col gap-2">
                <span class="text-sm font-semibold">Archivo (hasta {{ limites.max_mb }} MB)</span>
                <input
                    ref="selector"
                    type="file"
                    :accept="aceptados"
                    class="rounded-xl border border-borde bg-white px-3 py-2.5 text-[15px] file:mr-3 file:rounded-lg file:border-0 file:bg-huv-suave file:px-3 file:py-1.5 file:font-semibold file:text-huv"
                    @change="elegirArchivo"
                />
                <span v-if="subida.errors.archivo" class="text-sm text-[#b42318]">{{ subida.errors.archivo }}</span>
                <progress v-if="subida.progress" :value="subida.progress.percentage" max="100" class="w-full accent-huv">{{ subida.progress.percentage }}%</progress>
            </label>
            <CampoTexto v-model="subida.nombre" etiqueta="Nombre" :error="subida.errors.nombre" />
            <CampoTexto v-model="subida.duracion" etiqueta="Segundos" tipo="number" :error="subida.errors.duracion" />
            <Boton tipo="submit" class="xl:mt-7" :cargando="subida.processing" :deshabilitado="!subida.archivo">Subir</Boton>
        </form>

        <EstadoVacio v-if="multimedia.length === 0" compacto icono="tv" titulo="Sin multimedia" detalle="Mientras no haya archivos, la TV muestra cómo seguir el turno desde el celular." />
        <ul v-else class="flex flex-col divide-y divide-[#e6ebf1]">
            <li v-for="(m, i) in multimedia" :key="m.id" class="flex flex-wrap items-center gap-4 py-4" :class="{ 'opacity-60': !m.activo }">
                <span class="grid size-20 shrink-0 place-items-center overflow-hidden rounded-xl bg-noche">
                    <img v-if="m.tipo === 'imagen'" :src="m.url" alt="" class="size-full object-cover" loading="lazy" />
                    <video v-else :src="m.url" class="size-full object-cover" muted preload="metadata"></video>
                </span>
                <span class="flex min-w-0 flex-1 flex-col">
                    <span class="font-semibold">{{ m.nombre }}</span>
                    <span class="text-sm text-tenue">
                        {{ m.tipo === 'imagen' ? `Imagen · ${m.duracion} s` : 'Video · hasta que termina' }} · {{ megas(m.tamano) }}
                    </span>
                </span>
                <span class="flex flex-wrap items-center gap-2">
                    <Boton variante="fantasma" tamano="sm" :deshabilitado="i === 0 || trabajando !== null" aria-label="Subir en el orden" @click="mover(m, 'arriba')">↑</Boton>
                    <Boton variante="fantasma" tamano="sm" :deshabilitado="i === multimedia.length - 1 || trabajando !== null" aria-label="Bajar en el orden" @click="mover(m, 'abajo')">↓</Boton>
                    <Boton variante="secundario" tamano="sm" :cargando="trabajando === `a${m.id}`" :deshabilitado="trabajando !== null" @click="actualizar(m, { activo: !m.activo })">
                        {{ m.activo ? 'Pausar' : 'Activar' }}
                    </Boton>
                    <Boton variante="peligro" tamano="sm" :deshabilitado="trabajando !== null" @click="eliminacion.pedir(m.id, `«${m.nombre}»`)">Eliminar</Boton>
                </span>
            </li>
        </ul>
    </Tarjeta>

    <ConfirmarEliminacion
        v-model="eliminacion.abierto.value"
        :nombre="eliminacion.objetivo.value?.nombre ?? ''"
        detalle="Se borra el archivo y deja de verse en la TV. No se puede deshacer."
        :enviando="eliminacion.enviando.value"
        @confirmar="eliminacion.confirmar"
    />
</template>
