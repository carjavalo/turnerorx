<script setup lang="ts">
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import SelectorArchivo from '@/components/adminTv/SelectorArchivo.vue';
import VistaPreviaTv from '@/components/adminTv/VistaPreviaTv.vue';
import Boton from '@/components/Boton.vue';
import CampoArea from '@/components/CampoArea.vue';
import CampoTexto from '@/components/CampoTexto.vue';
import ConfirmarEliminacion from '@/components/ConfirmarEliminacion.vue';
import ConfirmarSalida from '@/components/ConfirmarSalida.vue';
import EstadoVacio from '@/components/EstadoVacio.vue';
import Interruptor from '@/components/Interruptor.vue';
import Tarjeta from '@/components/Tarjeta.vue';
import { useCambiosSinGuardar } from '@/composables/useCambiosSinGuardar';
import { avisarErroresSueltos, useEliminar } from '@/composables/useEliminar';
import AdminLayout from '@/layouts/AdminLayout.vue';
import type { ArchivoAdmin } from '@/types/tv';

// Pantalla TV (F4-D03, F4-D04): barra de avisos y multimedia que rota a la derecha.
// Los cambios llegan solos a las TV encendidas en unos segundos. A la derecha, una vista
// previa muestra cómo queda la TV con lo que se está editando, antes de guardar.
defineOptions({ layout: AdminLayout });

const props = defineProps<{
    barra: { activo: boolean; mensaje: string; velocidad: number };
    multimedia: ArchivoAdmin[];
    limites: { formatos: string; max_mb: number };
}>();
const page = usePage();

// 1. Barra de avisos.
const avisos = useForm({ activo: props.barra.activo, mensaje: props.barra.mensaje, velocidad: String(props.barra.velocidad) });
function guardarAvisos(): void {
    avisos.put('/admin/tv/avisos', {
        preserveScroll: true,
        // Lo guardado pasa a ser la base: el formulario deja de estar «con cambios».
        onSuccess: () => avisos.defaults(),
        onError: (e) => avisarErroresSueltos(e, ['activo', 'mensaje', 'velocidad']),
    });
}
const velocidades = [
    { texto: 'Rápida', segundos: '30' },
    { texto: 'Normal', segundos: '60' },
    { texto: 'Lenta', segundos: '90' },
];

// 2. Multimedia: subir.
const subida = useForm<{ archivo: File | null; nombre: string; duracion: string }>({ archivo: null, nombre: '', duracion: '10' });
const selector = ref<{ limpiar: () => void } | null>(null);
const aceptados = computed(() =>
    props.limites.formatos
        .split(',')
        .map((f) => `.${f}`)
        .join(','),
);
const esVideo = computed(() => subida.archivo?.type.startsWith('video/') ?? false);
function elegirArchivo(archivo: File | null): void {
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
            selector.value?.limpiar();
        },
        onError: (e) => avisarErroresSueltos(e, ['archivo', 'nombre', 'duracion']),
    });
}

// 2. Multimedia: ordenar, pausar, eliminar.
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
const activos = computed(() => props.multimedia.filter((m) => m.activo));
const vueltaImagenes = computed(() => activos.value.filter((m) => m.tipo === 'imagen').reduce((t, m) => t + m.duracion, 0));
const videosActivos = computed(() => activos.value.filter((m) => m.tipo === 'video').length);
const megas = (bytes: number): string => `${(bytes / 1048576).toFixed(1)} MB`;

// Cambios sin guardar: la barra editada o un archivo elegido sin subir.
const sucio = computed(() => avisos.isDirty || subida.archivo !== null);
const formularioPendiente = computed(() => (avisos.isDirty ? 'form-avisos' : 'form-multimedia'));
const { preguntando, descartar, seguir } = useCambiosSinGuardar(sucio);

const vistaAviso = computed(() => ({ activo: avisos.activo, mensaje: avisos.mensaje, velocidad: Number(avisos.velocidad) }));
</script>

<template>
    <Head title="Pantalla TV" />

    <header class="flex flex-wrap items-end justify-between gap-4">
        <div class="flex max-w-[65ch] flex-col gap-1">
            <h1 class="font-display text-4xl font-bold text-huv">Pantalla TV</h1>
            <p class="text-[15px] text-tenue">
                Lo que ve la sala de espera además de los turnos: una barra de avisos abajo y fotos o videos a la derecha. Las TV encendidas se
                actualizan solas en unos segundos.
            </p>
        </div>
        <Boton variante="secundario" @click="abrirTv">Abrir la TV en otra pestaña</Boton>
    </header>

    <div class="grid items-start gap-6 xl:grid-cols-[minmax(0,7fr)_minmax(0,5fr)]">
        <div class="flex min-w-0 flex-col gap-6">
            <!-- 1. Barra de avisos -->
            <Tarjeta>
                <header class="flex flex-wrap items-start justify-between gap-3">
                    <div class="flex items-start gap-3">
                        <span aria-hidden="true" class="grid size-8 shrink-0 place-items-center rounded-full bg-huv-suave font-display text-[15px] font-bold text-huv">1</span>
                        <div class="flex flex-col gap-0.5">
                            <h2 class="text-[17px] font-semibold">Barra de avisos</h2>
                            <p class="text-sm text-tenue">Texto que corre en la franja naranja de abajo de la TV.</p>
                        </div>
                    </div>
                    <span
                        class="rounded-full px-2.5 py-0.5 text-sm font-semibold"
                        :class="avisos.isDirty ? 'bg-pausa-suave text-pausa' : barra.activo ? 'bg-exito-suave text-exito' : 'bg-fondo text-tenue'"
                    >
                        {{ avisos.isDirty ? 'Cambios sin guardar' : barra.activo ? 'Visible en la TV' : 'Apagada' }}
                    </span>
                </header>

                <form id="form-avisos" class="flex flex-col gap-5" novalidate @submit.prevent="guardarAvisos">
                    <Interruptor v-model="avisos.activo" etiqueta="Mostrar la barra de avisos" detalle="Si la apaga, la franja desaparece de la TV." />
                    <CampoArea
                        v-model="avisos.mensaje"
                        etiqueta="Mensaje"
                        :filas="3"
                        maxlength="2000"
                        :error="avisos.errors.mensaje"
                        :ayuda="`Separe las ideas con «•». ${avisos.mensaje.length} de 2000 caracteres.`"
                        :class="{ 'opacity-60': !avisos.activo }"
                    />
                    <div class="flex flex-wrap items-end gap-3">
                        <CampoTexto v-model="avisos.velocidad" etiqueta="Segundos por vuelta" tipo="number" min="5" :error="avisos.errors.velocidad" class="w-48" />
                        <div class="flex flex-wrap gap-2 pb-1" role="group" aria-label="Velocidades sugeridas">
                            <Boton
                                v-for="v in velocidades"
                                :key="v.segundos"
                                :variante="avisos.velocidad === v.segundos ? 'primario' : 'suave'"
                                tamano="sm"
                                :aria-pressed="avisos.velocidad === v.segundos"
                                @click="avisos.velocidad = v.segundos"
                            >
                                {{ v.texto }} <span class="tabular-nums opacity-75">{{ v.segundos }} s</span>
                            </Boton>
                        </div>
                    </div>
                    <p class="-mt-2 text-sm text-tenue">Más segundos, más despacio corre el texto.</p>
                    <div class="flex flex-wrap items-center gap-3">
                        <Boton tipo="submit" :cargando="avisos.processing" :deshabilitado="!avisos.isDirty">Guardar avisos</Boton>
                        <Boton v-if="avisos.isDirty" variante="fantasma" @click="avisos.reset()">Deshacer cambios</Boton>
                    </div>
                </form>
            </Tarjeta>

            <!-- 2. Multimedia -->
            <Tarjeta>
                <header class="flex flex-wrap items-start justify-between gap-3">
                    <div class="flex items-start gap-3">
                        <span aria-hidden="true" class="grid size-8 shrink-0 place-items-center rounded-full bg-huv-suave font-display text-[15px] font-bold text-huv">2</span>
                        <div class="flex flex-col gap-0.5">
                            <h2 class="text-[17px] font-semibold">Fotos y videos</h2>
                            <p class="text-sm text-tenue">Rotan en el lado derecho de la TV, en este orden. Los videos se ven sin sonido.</p>
                        </div>
                    </div>
                    <span class="rounded-full bg-fondo px-2.5 py-0.5 text-sm font-semibold text-tenue tabular-nums">{{ activos.length }} de {{ multimedia.length }} en rotación</span>
                </header>

                <form id="form-multimedia" class="grid items-start gap-4 rounded-2xl bg-fondo p-5 md:grid-cols-[minmax(0,1fr)_minmax(0,1fr)]" novalidate @submit.prevent="subir">
                    <SelectorArchivo
                        ref="selector"
                        class="md:row-span-2"
                        etiqueta="Elegir foto o video"
                        :aceptar="aceptados"
                        :ayuda="`${limites.formatos.replaceAll(',', ', ')} · hasta ${limites.max_mb} MB`"
                        :error="subida.errors.archivo"
                        :archivo="subida.archivo"
                        @elegir="elegirArchivo"
                    />
                    <CampoTexto v-model="subida.nombre" etiqueta="Nombre (para reconocerlo aquí)" :error="subida.errors.nombre" />
                    <CampoTexto
                        v-model="subida.duracion"
                        :etiqueta="esVideo ? 'Segundos (los videos duran lo que duran)' : 'Segundos en pantalla'"
                        tipo="number"
                        min="1"
                        :error="subida.errors.duracion"
                        :disabled="esVideo"
                    />
                    <div class="flex flex-wrap items-center gap-3 md:col-span-2">
                        <Boton tipo="submit" :cargando="subida.processing" :deshabilitado="!subida.archivo">Subir a la TV</Boton>
                        <progress v-if="subida.progress" :value="subida.progress.percentage" max="100" class="h-2 min-w-40 flex-1 accent-huv">{{ subida.progress.percentage }}%</progress>
                    </div>
                </form>

                <EstadoVacio
                    v-if="multimedia.length === 0"
                    compacto
                    icono="tv"
                    titulo="Todavía no hay fotos ni videos"
                    detalle="Mientras no haya, la TV muestra cómo seguir el turno desde el celular."
                />
                <template v-else>
                    <p class="text-sm text-tenue tabular-nums">
                        Una vuelta completa:
                        <template v-if="vueltaImagenes">{{ vueltaImagenes }} s de fotos</template>
                        <template v-if="vueltaImagenes && videosActivos"> + </template>
                        <template v-if="videosActivos">{{ videosActivos }} video{{ videosActivos === 1 ? '' : 's' }}</template>
                        <template v-if="!vueltaImagenes && !videosActivos">nada en rotación (todo está pausado)</template>.
                    </p>
                    <ol class="flex flex-col gap-2">
                        <li
                            v-for="(m, i) in multimedia"
                            :key="m.id"
                            class="flex flex-wrap items-center gap-4 rounded-xl p-2.5 transition-colors"
                            :class="m.activo ? 'superficie' : 'bg-fondo'"
                        >
                            <span class="w-6 text-center font-display text-lg font-bold text-tenue tabular-nums" aria-hidden="true">{{ i + 1 }}</span>
                            <span class="relative grid h-16 w-28 shrink-0 place-items-center overflow-hidden rounded-lg bg-noche" :class="{ 'opacity-50 grayscale': !m.activo }">
                                <img v-if="m.tipo === 'imagen'" :src="m.url" alt="" class="size-full object-cover" loading="lazy" />
                                <video v-else :src="m.url" class="size-full object-cover" muted preload="metadata"></video>
                                <span class="absolute bottom-1 left-1 rounded bg-noche/75 px-1.5 text-[11px] font-semibold text-white">{{ m.tipo === 'imagen' ? 'Foto' : 'Video' }}</span>
                            </span>
                            <span class="flex min-w-0 flex-1 flex-col">
                                <span class="truncate font-semibold" :class="{ 'text-tenue': !m.activo }">{{ m.nombre }}</span>
                                <span class="text-sm text-tenue tabular-nums">
                                    {{ m.tipo === 'imagen' ? `${m.duracion} s en pantalla` : 'Hasta que termina' }} · {{ megas(m.tamano) }}
                                    <template v-if="!m.activo"> · <strong class="font-semibold text-pausa">Pausado</strong></template>
                                </span>
                            </span>
                            <span class="flex flex-wrap items-center gap-2">
                                <Boton variante="fantasma" tamano="sm" :deshabilitado="i === 0 || trabajando !== null" :aria-label="`Subir «${m.nombre}» en el orden`" @click="mover(m, 'arriba')">↑</Boton>
                                <Boton
                                    variante="fantasma"
                                    tamano="sm"
                                    :deshabilitado="i === multimedia.length - 1 || trabajando !== null"
                                    :aria-label="`Bajar «${m.nombre}» en el orden`"
                                    @click="mover(m, 'abajo')"
                                >
                                    ↓
                                </Boton>
                                <Boton
                                    :variante="m.activo ? 'secundario' : 'exito'"
                                    tamano="sm"
                                    :cargando="trabajando === `a${m.id}`"
                                    :deshabilitado="trabajando !== null"
                                    @click="actualizar(m, { activo: !m.activo })"
                                >
                                    {{ m.activo ? 'Pausar' : 'Activar' }}
                                </Boton>
                                <Boton variante="peligro" tamano="sm" :deshabilitado="trabajando !== null" @click="eliminacion.pedir(m.id, `«${m.nombre}»`)">Eliminar</Boton>
                            </span>
                        </li>
                    </ol>
                </template>
            </Tarjeta>
        </div>

        <!-- Vista previa -->
        <aside class="xl:sticky xl:top-6">
            <Tarjeta titulo="Así se ve en la TV" detalle="Se actualiza mientras edita, antes de guardar.">
                <VistaPreviaTv :aviso="vistaAviso" :multimedia="multimedia" :sede="page.props.sede.nombre" />
            </Tarjeta>
        </aside>
    </div>

    <ConfirmarEliminacion
        v-model="eliminacion.abierto.value"
        :nombre="eliminacion.objetivo.value?.nombre ?? ''"
        detalle="Deja de verse en la TV. Queda en la Papelera, desde donde se puede restaurar."
        :enviando="eliminacion.enviando.value"
        @confirmar="eliminacion.confirmar"
    />

    <ConfirmarSalida v-model="preguntando" :formulario="formularioPendiente" @descartar="descartar" @seguir="seguir" />
</template>
