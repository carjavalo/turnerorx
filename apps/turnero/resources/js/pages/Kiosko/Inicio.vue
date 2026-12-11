<script setup lang="ts">
import { Head, usePage } from '@inertiajs/vue3';
import { computed, nextTick, onUnmounted, ref, watch } from 'vue';
import Aviso from '@/components/Aviso.vue';
import Boton from '@/components/Boton.vue';
import { api } from '@/lib/api';
import type { OpcionKiosko, ServicioKiosko, TurnoEmitido } from '@/types/kiosko';

// Kiosko de turnos (F4-Q03, DESIGN.md §1, §4, §7): una pregunta por paso, una sola columna
// de botones grandes y un «Volver» que dice a dónde lleva. Se reinicia solo si nadie lo usa.
const props = defineProps<{ servicios: ServicioKiosko[]; imprimir: boolean }>();

const page = usePage();

const INACTIVIDAD_MS = 45_000;
const SEGUNDOS_TICKET = 12;

type Paso = 'servicio' | 'opcion' | 'prioridad' | 'turno';

const paso = ref<Paso>('servicio');
const grupo = ref<ServicioKiosko | null>(null);
const elegido = ref<OpcionKiosko | null>(null);
const turno = ref<TurnoEmitido | null>(null);
const emitiendo = ref<'normal' | 'prioritaria' | null>(null);
const error = ref<string | null>(null);
const cuenta = ref(SEGUNDOS_TICKET);

const pasos = [
    { clave: 1, titulo: 'Servicio' },
    { clave: 2, titulo: 'Atención' },
    { clave: 3, titulo: 'Su turno' },
] as const;
const pasoActual = computed(() => (paso.value === 'turno' ? 3 : paso.value === 'prioridad' ? 2 : 1));

const titulo = computed(() => {
    if (paso.value === 'opcion') {
        return grupo.value?.nombre ?? '';
    }
    if (paso.value === 'prioridad') {
        return '¿Qué tipo de atención necesita?';
    }
    return '¿Qué necesita hoy?';
});

function reiniciar(): void {
    paso.value = 'servicio';
    grupo.value = null;
    elegido.value = null;
    turno.value = null;
    error.value = null;
    emitiendo.value = null;
}

function elegirServicio(servicio: ServicioKiosko): void {
    error.value = null;
    if (servicio.subservicios.length > 0) {
        grupo.value = servicio;
        paso.value = 'opcion';
        return;
    }
    elegirOpcion(servicio);
}

function elegirOpcion(opcion: OpcionKiosko): void {
    error.value = null;
    elegido.value = opcion;
    if (opcion.pregunta_prioridad) {
        paso.value = 'prioridad';
        return;
    }
    void emitir('normal');
}

function volver(): void {
    error.value = null;
    if (paso.value === 'prioridad' && grupo.value) {
        paso.value = 'opcion';
        return;
    }
    reiniciar();
}

async function emitir(prioridad: 'normal' | 'prioritaria'): Promise<void> {
    if (!elegido.value || emitiendo.value) {
        return;
    }
    emitiendo.value = prioridad;
    error.value = null;

    const resultado = await api.post<TurnoEmitido>('/kiosko/turnos', { servicio_id: elegido.value.id, prioridad }, { ignorarSesion: true });
    emitiendo.value = null;

    if (resultado.ok) {
        turno.value = resultado.data;
        paso.value = 'turno';
        // Ticket térmico (F4-Q04): se imprime solo el bloque .ticket-impresion (80 mm).
        if (props.imprimir) {
            await nextTick();
            window.print();
        }
        return;
    }
    error.value = resultado.code === 'too_many_requests' ? 'Se pidieron muchos turnos seguidos. Espere un momento.' : resultado.message;
}

// Reinicio por inactividad y cuenta atrás del ticket.
let temporizador: ReturnType<typeof setTimeout> | undefined;
let intervalo: ReturnType<typeof setInterval> | undefined;

function programarReinicio(): void {
    clearTimeout(temporizador);
    if (paso.value !== 'servicio' && paso.value !== 'turno') {
        temporizador = setTimeout(reiniciar, INACTIVIDAD_MS);
    }
}

watch(paso, (nuevo) => {
    programarReinicio();
    clearInterval(intervalo);
    if (nuevo === 'turno') {
        cuenta.value = SEGUNDOS_TICKET;
        intervalo = setInterval(() => {
            cuenta.value -= 1;
            if (cuenta.value <= 0) {
                reiniciar();
            }
        }, 1000);
    }
});

onUnmounted(() => {
    clearTimeout(temporizador);
    clearInterval(intervalo);
});

const hora = computed(() =>
    turno.value ? new Date(turno.value.emitido).toLocaleTimeString('es-CO', { hour: '2-digit', minute: '2-digit' }) : '',
);
const opciones = computed<OpcionKiosko[]>(() => grupo.value?.subservicios ?? []);
</script>

<template>
    <Head title="Pida su turno" />

    <div class="flex min-h-screen flex-col bg-fondo text-tinta" @pointerdown="programarReinicio">
        <header class="flex items-center justify-between gap-6 bg-huv px-10 py-7 text-white">
            <div class="flex flex-col">
                <span class="font-display text-3xl font-bold">Hospital Universitario del Valle</span>
                <span class="text-lg text-white/80">Pida su turno · {{ page.props.sede.nombre }}</span>
            </div>
        </header>

        <!-- Barra de 3 pasos -->
        <ol class="mx-auto flex w-full max-w-4xl items-center gap-3 px-10 pt-10" aria-label="Pasos">
            <li v-for="p in pasos" :key="p.clave" class="flex flex-1 flex-col gap-2" :aria-current="pasoActual === p.clave ? 'step' : undefined">
                <span class="block h-[10px] rounded-full transition-colors duration-300" :class="pasoActual >= p.clave ? 'bg-huv' : 'bg-borde'"></span>
                <span class="text-xl font-semibold" :class="pasoActual >= p.clave ? 'text-huv' : 'text-tenue'">{{ p.clave }}. {{ p.titulo }}</span>
            </li>
        </ol>

        <main class="mx-auto flex w-full max-w-4xl flex-1 flex-col gap-8 px-10 py-10">
            <template v-if="paso !== 'turno'">
                <h1 :key="titulo" class="animate-aparece font-display text-6xl leading-tight font-bold text-huv">{{ titulo }}</h1>

                <Aviso v-if="error" tono="error" class="text-2xl">{{ error }}</Aviso>

                <!-- Paso 1: servicios -->
                <div v-if="paso === 'servicio'" class="flex flex-col gap-6">
                    <p v-if="servicios.length === 0" class="text-3xl text-tenue">No hay servicios disponibles en este momento. Acérquese a ventanilla.</p>
                    <Boton
                        v-for="s in props.servicios"
                        :key="s.id"
                        tamano="kiosko"
                        variante="secundario"
                        ancho
                        :cargando="emitiendo !== null && elegido?.id === s.id"
                        :deshabilitado="emitiendo !== null"
                        @click="elegirServicio(s)"
                    >
                        <span class="flex flex-col items-center py-4 text-center">
                            <span>{{ s.nombre }}</span>
                            <span v-if="s.descripcion" class="text-2xl font-medium opacity-80">{{ s.descripcion }}</span>
                        </span>
                    </Boton>
                </div>

                <!-- Paso 1b: opciones del servicio -->
                <div v-else-if="paso === 'opcion'" class="flex flex-col gap-6">
                    <Boton
                        v-for="o in opciones"
                        :key="o.id"
                        tamano="kiosko"
                        variante="secundario"
                        ancho
                        :cargando="emitiendo !== null && elegido?.id === o.id"
                        :deshabilitado="emitiendo !== null"
                        @click="elegirOpcion(o)"
                    >
                        <span class="flex flex-col items-center py-4 text-center">
                            <span>{{ o.nombre }}</span>
                            <span v-if="o.descripcion" class="text-2xl font-medium opacity-80">{{ o.descripcion }}</span>
                        </span>
                    </Boton>
                </div>

                <!-- Paso 2: tipo de atención -->
                <div v-else class="flex flex-col gap-6">
                    <p class="text-3xl text-tenue">{{ grupo ? `${grupo.nombre} · ` : '' }}{{ elegido?.nombre }}</p>
                    <Boton tamano="kiosko" ancho :cargando="emitiendo === 'normal'" :deshabilitado="emitiendo !== null" @click="emitir('normal')">
                        Atención general
                    </Boton>
                    <Boton tamano="kiosko" variante="peligro" ancho :cargando="emitiendo === 'prioritaria'" :deshabilitado="emitiendo !== null" @click="emitir('prioritaria')">
                        <span class="flex flex-col items-center py-4 text-center">
                            <span>Atención prioritaria</span>
                            <span class="text-2xl font-medium opacity-90">Embarazo, discapacidad, adulto mayor o niño en brazos</span>
                        </span>
                    </Boton>
                </div>

                <Boton v-if="paso !== 'servicio'" tamano="xl" variante="fantasma" ancho class="mt-auto" :deshabilitado="emitiendo !== null" @click="volver">
                    ← {{ paso === 'prioridad' && grupo ? `Volver a ${grupo.nombre}` : 'Volver al inicio' }}
                </Boton>
            </template>

            <!-- Paso 3: el turno -->
            <section v-else-if="turno" class="flex flex-1 flex-col items-center justify-center gap-10 text-center" aria-live="polite">
                <p class="text-4xl font-semibold">Su turno es</p>
                <div class="flex animate-aparece flex-col items-center gap-4 rounded-[40px] bg-[#dfe6ef] px-20 pt-14 pb-12 shadow-hundido">
                    <span v-if="turno.prioritario" class="rounded-full bg-naranja px-6 py-2 text-2xl font-bold tracking-wide text-[#1b0d02] uppercase">Prioritario</span>
                    <span class="font-display text-[160px] leading-none font-bold whitespace-nowrap text-huv tabular-nums">{{ turno.codigo }}</span>
                    <span class="font-display text-4xl font-bold">{{ turno.servicio }}</span>
                    <span class="text-2xl text-tenue">Emitido a las {{ hora }}</span>
                </div>
                <div class="flex items-center gap-6 text-left">
                    <!-- SVG generado en el servidor (CodigoQr), sin datos del usuario. -->
                    <!-- eslint-disable-next-line vue/no-v-html -->
                    <span class="size-40 shrink-0 rounded-2xl bg-white p-2" aria-hidden="true" v-html="turno.qr"></span>
                    <p class="max-w-xl text-3xl leading-snug">
                        Tome asiento y esté atento a la pantalla. Con este código puede ver en su celular cuántos turnos faltan.
                    </p>
                </div>
                <Boton tamano="kiosko" ancho @click="reiniciar">Listo ({{ cuenta }})</Boton>
            </section>
        </main>

        <!-- Ticket térmico de 80 mm: solo existe al imprimir (F4-Q04). -->
        <div v-if="turno" class="ticket-impresion" aria-hidden="true">
            <p class="ti-hospital">Hospital Universitario del Valle</p>
            <p class="ti-etiqueta">Turno</p>
            <p class="ti-codigo">{{ turno.codigo }}</p>
            <p v-if="turno.prioritario" class="ti-prioridad">PRIORITARIO</p>
            <p class="ti-servicio">{{ turno.servicio }}</p>
            <hr />
            <p class="ti-fecha">{{ new Date(turno.emitido).toLocaleString('es-CO') }}</p>
            <!-- eslint-disable-next-line vue/no-v-html -->
            <div class="ti-qr" v-html="turno.qr"></div>
            <p class="ti-nota">Escanee para seguir su turno. Esté atento a la pantalla.</p>
        </div>
    </div>
</template>

<style scoped>
.ticket-impresion {
    display: none;
}

@media print {
    @page {
        size: 80mm auto;
        margin: 0;
    }

    /* Al imprimir solo sale el ticket. */
    :global(body *) {
        visibility: hidden;
    }

    .ticket-impresion,
    .ticket-impresion * {
        visibility: visible;
    }

    .ticket-impresion {
        display: block;
        position: absolute;
        inset: 0 auto auto 0;
        width: 76mm;
        padding: 3mm 2mm;
        color: #000;
        font-family: Inter, sans-serif;
        text-align: center;
    }

    .ticket-impresion p {
        margin: 0 0 1.5mm;
    }

    .ti-hospital {
        font-size: 11pt;
        font-weight: 700;
    }

    .ti-etiqueta {
        font-size: 9pt;
        letter-spacing: 0.2em;
        text-transform: uppercase;
    }

    .ti-codigo {
        font-family: 'Atkinson Hyperlegible', sans-serif;
        font-size: 34pt;
        font-weight: 700;
        line-height: 1;
    }

    .ti-prioridad {
        display: inline-block;
        border: 1.5pt solid #000;
        padding: 0.5mm 3mm;
        font-size: 10pt;
        font-weight: 700;
    }

    .ti-servicio {
        font-size: 12pt;
        font-weight: 700;
    }

    .ti-fecha,
    .ti-nota {
        font-size: 8.5pt;
    }

    .ticket-impresion hr {
        border: 0;
        border-top: 1pt dashed #000;
        margin: 2mm 0;
    }

    .ti-qr {
        width: 30mm;
        margin: 1mm auto 2mm;
    }

    .ti-qr :deep(svg) {
        width: 100%;
        height: auto;
    }
}
</style>
