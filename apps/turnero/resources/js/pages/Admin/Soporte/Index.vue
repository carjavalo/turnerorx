<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import Boton from '@/components/Boton.vue';
import CampoSelect from '@/components/CampoSelect.vue';
import CampoTexto from '@/components/CampoTexto.vue';
import EstadoVacio from '@/components/EstadoVacio.vue';
import Icono from '@/components/Icono.vue';
import Modal from '@/components/Modal.vue';
import Tarjeta from '@/components/Tarjeta.vue';
import AdminLayout from '@/layouts/AdminLayout.vue';
import { fechaCorta } from '@/lib/tiempo';
import type { EstadoSolicitud, PrioridadSolicitud, SolicitudSoporte, TipoSolicitud } from '@/types/administracion';

// Soporte (F4-A03): reportar un error o pedir una mejora, y seguir su estado.
defineOptions({ layout: AdminLayout });

const props = defineProps<{ solicitudes: SolicitudSoporte[]; abiertas: number }>();

const tipos: { valor: TipoSolicitud; texto: string }[] = [
    { valor: 'error', texto: 'Algo no funciona' },
    { valor: 'mejora', texto: 'Mejorar algo que ya existe' },
    { valor: 'nueva_funcionalidad', texto: 'Algo nuevo' },
    { valor: 'otro', texto: 'Otro' },
];
const prioridades: { valor: PrioridadSolicitud; texto: string }[] = [
    { valor: 'baja', texto: 'Baja: puede esperar' },
    { valor: 'media', texto: 'Media' },
    { valor: 'alta', texto: 'Alta: estorba la atención' },
    { valor: 'critica', texto: 'Crítica: no se puede atender' },
];
type OpcionEstado = { valor: EstadoSolicitud; texto: string; simbolo: string; clase: string };
const estados: [OpcionEstado, ...OpcionEstado[]] = [
    { valor: 'abierta', texto: 'Abierta', simbolo: '○', clase: 'bg-white text-tenue ring-1 ring-borde' },
    { valor: 'en_proceso', texto: 'En proceso', simbolo: '◐', clase: 'bg-huv-suave text-huv' },
    { valor: 'resuelta', texto: 'Resuelta', simbolo: '✓', clase: 'bg-exito-suave text-exito' },
];
const textoTipo = (t: TipoSolicitud) => tipos.find((x) => x.valor === t)?.texto ?? t;
const estadoDe = (e: EstadoSolicitud) => estados.find((x) => x.valor === e) ?? estados[0];
const textoPrioridad = { baja: 'Baja', media: 'Media', alta: 'Alta', critica: 'Crítica' } as const;

const vista = ref<'pendientes' | 'resueltas'>('pendientes');
const visibles = computed(() =>
    props.solicitudes.filter((s) => (vista.value === 'resueltas' ? s.estado === 'resuelta' : s.estado !== 'resuelta')),
);

const clasesArea =
    'rounded-xl border border-borde bg-white px-4 py-3 text-[17px] leading-snug font-normal outline-none focus-visible:border-huv focus-visible:ring-4 focus-visible:ring-huv/15';

// Nueva solicitud.
const nuevaAbierta = ref(false);
const nueva = useForm({ tipo: 'error' as TipoSolicitud, prioridad: 'media' as PrioridadSolicitud, asunto: '', descripcion: '', pasos_reproducir: '', comportamiento_esperado: '' });

function abrirNueva(): void {
    nueva.reset();
    nueva.clearErrors();
    nuevaAbierta.value = true;
}

function enviar(): void {
    nueva.post('/admin/soporte', { preserveScroll: true, onSuccess: () => ((nuevaAbierta.value = false), (vista.value = 'pendientes')) });
}

// Seguimiento.
const editando = ref<SolicitudSoporte | null>(null);
const seguimientoAbierto = ref(false);
const seguimiento = useForm({ estado: 'abierta' as EstadoSolicitud, respuesta: '' });

function seguir(s: SolicitudSoporte): void {
    editando.value = s;
    seguimiento.defaults({ estado: s.estado, respuesta: s.respuesta ?? '' });
    seguimiento.reset();
    seguimiento.clearErrors();
    seguimientoAbierto.value = true;
}

function guardarSeguimiento(): void {
    if (editando.value) {
        seguimiento.put(`/admin/soporte/${editando.value.id}`, { preserveScroll: true, onSuccess: () => (seguimientoAbierto.value = false) });
    }
}
</script>

<template>
    <Head title="Soporte" />

    <header class="flex flex-wrap items-end justify-between gap-4">
        <div class="flex flex-col gap-1">
            <h1 class="font-display text-4xl font-bold text-huv">Soporte</h1>
            <p class="text-[15px] text-tenue">Reporte un problema o pida una mejora. Aquí queda el seguimiento de cada solicitud.</p>
        </div>
        <Boton @click="abrirNueva"><Icono nombre="mas" :tamano="18" />Nueva solicitud</Boton>
    </header>

    <nav aria-label="Filtrar solicitudes" class="flex flex-wrap gap-2">
        <Boton :variante="vista === 'pendientes' ? 'primario' : 'suave'" tamano="sm" :aria-pressed="vista === 'pendientes'" @click="vista = 'pendientes'">
            Pendientes <span class="tabular-nums opacity-80">{{ abiertas }}</span>
        </Boton>
        <Boton :variante="vista === 'resueltas' ? 'primario' : 'suave'" tamano="sm" :aria-pressed="vista === 'resueltas'" @click="vista = 'resueltas'">
            Resueltas <span class="tabular-nums opacity-80">{{ solicitudes.length - abiertas }}</span>
        </Boton>
    </nav>

    <Tarjeta v-if="visibles.length === 0">
        <EstadoVacio
            icono="soporte"
            :titulo="vista === 'pendientes' ? 'No hay solicitudes pendientes' : 'Aún no hay solicitudes resueltas'"
            :detalle="vista === 'pendientes' ? 'Si algo no funciona, cree una solicitud.' : undefined"
        />
    </Tarjeta>

    <ul v-else class="flex flex-col gap-4">
        <li v-for="s in visibles" :key="s.id">
            <article class="flex flex-col gap-3 rounded-2xl border border-borde bg-white p-6">
                <header class="flex flex-wrap items-start justify-between gap-3">
                    <div class="flex min-w-0 flex-col gap-1">
                        <h2 class="text-lg font-semibold break-words">
                            <span class="text-tenue tabular-nums">N.º {{ s.id }}</span> · {{ s.asunto }}
                        </h2>
                        <p class="text-sm text-tenue">
                            {{ textoTipo(s.tipo) }} · prioridad {{ textoPrioridad[s.prioridad].toLowerCase() }} ·
                            {{ s.autor ?? 'usuario eliminado' }} · {{ fechaCorta(s.creada) }}
                        </p>
                    </div>
                    <div class="flex items-center gap-2">
                        <span
                            v-if="s.prioridad === 'critica' || s.prioridad === 'alta'"
                            class="inline-flex items-center gap-1 rounded-full bg-naranja-suave px-3 py-1 text-sm font-semibold text-naranja-tinta"
                        >
                            <span aria-hidden="true">!</span>{{ textoPrioridad[s.prioridad] }}
                        </span>
                        <span class="inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-sm font-semibold whitespace-nowrap" :class="estadoDe(s.estado).clase">
                            <span aria-hidden="true">{{ estadoDe(s.estado).simbolo }}</span>{{ estadoDe(s.estado).texto }}
                        </span>
                    </div>
                </header>
                <p class="text-[15px] whitespace-pre-line break-words">{{ s.descripcion }}</p>
                <dl v-if="s.pasos_reproducir || s.comportamiento_esperado" class="grid gap-3 text-[15px] sm:grid-cols-2">
                    <div v-if="s.pasos_reproducir">
                        <dt class="text-sm font-semibold text-tenue">Cómo pasa</dt>
                        <dd class="whitespace-pre-line break-words">{{ s.pasos_reproducir }}</dd>
                    </div>
                    <div v-if="s.comportamiento_esperado">
                        <dt class="text-sm font-semibold text-tenue">Qué debería pasar</dt>
                        <dd class="whitespace-pre-line break-words">{{ s.comportamiento_esperado }}</dd>
                    </div>
                </dl>
                <div v-if="s.respuesta" class="rounded-xl bg-fondo px-4 py-3 text-[15px]">
                    <p class="text-sm font-semibold text-tenue">Respuesta<template v-if="s.resuelta_en"> · resuelta {{ fechaCorta(s.resuelta_en) }}</template></p>
                    <p class="whitespace-pre-line break-words">{{ s.respuesta }}</p>
                </div>
                <div>
                    <Boton variante="secundario" tamano="sm" :aria-label="`Seguimiento de la solicitud ${s.id}`" @click="seguir(s)">Actualizar estado</Boton>
                </div>
            </article>
        </li>
    </ul>

    <Modal v-model="nuevaAbierta" titulo="Nueva solicitud" ancho="lg">
        <form id="form-soporte" class="grid gap-4 sm:grid-cols-2" novalidate @submit.prevent="enviar">
            <CampoSelect v-model="nueva.tipo" etiqueta="¿Qué necesita?" :opciones="tipos" :error="nueva.errors.tipo" />
            <CampoSelect v-model="nueva.prioridad" etiqueta="Prioridad" :opciones="prioridades" :error="nueva.errors.prioridad" />
            <CampoTexto v-model="nueva.asunto" etiqueta="Asunto" maxlength="255" :error="nueva.errors.asunto" class="sm:col-span-2" required />
            <label class="flex flex-col gap-1.5 text-sm font-semibold sm:col-span-2">
                Descripción
                <textarea v-model="nueva.descripcion" rows="4" maxlength="2000" required :class="clasesArea" :aria-invalid="!!nueva.errors.descripcion"></textarea>
                <span v-if="nueva.errors.descripcion" class="font-normal text-naranja-texto">{{ nueva.errors.descripcion }}</span>
            </label>
            <template v-if="nueva.tipo === 'error'">
                <label class="flex flex-col gap-1.5 text-sm font-semibold">
                    Cómo pasa (opcional)
                    <textarea v-model="nueva.pasos_reproducir" rows="3" maxlength="1000" placeholder="1. Entré a… 2. Oprimí…" :class="clasesArea"></textarea>
                </label>
                <label class="flex flex-col gap-1.5 text-sm font-semibold">
                    Qué debería pasar (opcional)
                    <textarea v-model="nueva.comportamiento_esperado" rows="3" maxlength="1000" :class="clasesArea"></textarea>
                </label>
            </template>
        </form>
        <template #acciones>
            <Boton variante="fantasma" @click="nuevaAbierta = false">Cancelar</Boton>
            <Boton tipo="submit" form="form-soporte" :cargando="nueva.processing">Enviar solicitud</Boton>
        </template>
    </Modal>

    <Modal v-model="seguimientoAbierto" :titulo="editando ? `Solicitud n.º ${editando.id}` : ''" :descripcion="editando?.asunto">
        <form id="form-seguimiento" class="flex flex-col gap-4" novalidate @submit.prevent="guardarSeguimiento">
            <CampoSelect v-model="seguimiento.estado" etiqueta="Estado" :opciones="estados" :error="seguimiento.errors.estado" />
            <label class="flex flex-col gap-1.5 text-sm font-semibold">
                Respuesta o nota (opcional)
                <textarea v-model="seguimiento.respuesta" rows="4" maxlength="2000" :class="clasesArea"></textarea>
                <span v-if="seguimiento.errors.respuesta" class="font-normal text-naranja-texto">{{ seguimiento.errors.respuesta }}</span>
            </label>
        </form>
        <template #acciones>
            <Boton variante="fantasma" @click="seguimientoAbierto = false">Cancelar</Boton>
            <Boton tipo="submit" form="form-seguimiento" :cargando="seguimiento.processing">Guardar</Boton>
        </template>
    </Modal>
</template>
