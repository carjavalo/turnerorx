<script setup lang="ts">
import { Head, router, usePage } from '@inertiajs/vue3';
import { computed, ref, useTemplateRef, watch } from 'vue';
import Boton from '@/components/Boton.vue';
import EstadoVacio from '@/components/EstadoVacio.vue';
import ColaEstacion from '@/components/estacion/ColaEstacion.vue';
import ColaGeneral from '@/components/estacion/ColaGeneral.vue';
import TransferirTurno from '@/components/estacion/TransferirTurno.vue';
import TurnoEnCurso from '@/components/estacion/TurnoEnCurso.vue';
import ActividadEnCurso from '@/components/noPresencial/ActividadEnCurso.vue';
import Icono from '@/components/Icono.vue';
import { useNotificaciones } from '@/composables/useNotificaciones';
import { usePolling } from '@/composables/usePolling';
import AsesorLayout from '@/layouts/AsesorLayout.vue';
import { api } from '@/lib/api';
import type { CajaElegible, CajaPropia, ServicioDelAsesor } from '@/types/catalogo';
import type { DestinoTransferencia, Estacion, GrupoCola, TurnoAplazado } from '@/types/estacion';
import type { ResultadoApi } from '@/types/api';

// Estación del asesor (F4-C04, F4-Q06, F4-Q07). Sin caja se elige una; con caja, la cola en
// vivo a la izquierda y el turno actual en un panel azul a la derecha (DESIGN.md §7). La cola se consulta
// por polling (no renueva la sesión) y las acciones van por JSON (P-05).
defineOptions({ layout: AsesorLayout });

const props = defineProps<{
    caja: CajaPropia | null;
    cajas: CajaElegible[];
    servicios: ServicioDelAsesor[];
    estacion: Estacion | null;
    destinos: DestinoTransferencia[];
}>();

const page = usePage();
const { error, exito } = useNotificaciones();
const cambiando = ref(false);
const enviando = ref<number | 'liberar' | null>(null);
const accion = ref<string | null>(null);
const estado = ref<Estacion | null>(props.estacion);
const cola = useTemplateRef<{ limpiarCodigo: () => void }>('cola');

watch(
    () => props.estacion,
    (nuevo) => (estado.value = nuevo),
);

const eligiendo = computed(() => props.caja === null || cambiando.value);
// La caja propia llega sin ocupante pero no cuenta como libre.
const libres = computed(() => props.cajas.filter((c) => c.ocupada_por === null && c.id !== props.caja?.id).length);
// Con turno en curso o en una actividad no presencial no se llama otro.
const fueraDeVentanilla = computed(() => estado.value?.turno_actual != null || estado.value?.no_presencial != null);
const enEspera = computed(() => estado.value?.cola_general?.total ?? estado.value?.grupos.reduce((total, g) => total + g.pendientes, 0) ?? 0);
// Llamado rápido desde el panel azul cuando hay una sola forma de llamar: la cola general
// (Fisiatría) o un único servicio. Con varios servicios se elige en la lista.
const rapido = computed(() => {
    const e = estado.value;
    if (!e) {
        return null;
    }
    if (e.cola_general) {
        return { clave: 'general', texto: e.cola_general.sugerido ? `Llamar siguiente · ${e.cola_general.sugerido.codigo}` : 'Llamar siguiente', disponible: e.cola_general.sugerido !== null };
    }
    const unico = e.grupos.length === 1 ? e.grupos[0] : undefined;
    return unico ? { clave: `grupo-${unico.clave}`, texto: 'Llamar siguiente', disponible: unico.pendientes > 0 } : null;
});
function llamarRapido(): void {
    const e = estado.value;
    if (e?.cola_general) {
        siguienteGeneral();
    } else if (e?.grupos.length === 1 && e.grupos[0]) {
        llamar(e.grupos[0]);
    }
}

const polling = usePolling<Estacion>((signal) => api.get<Estacion>('/asesor/estado', { signal }), {
    intervaloMs: page.props.polling.asesor * 1000,
    inmediato: false,
});
watch(polling.datos, (datos) => {
    if (datos && accion.value === null) {
        estado.value = datos;
    }
});
watch(
    () => props.caja,
    (caja) => (caja ? polling.iniciar() : polling.detener()),
    { immediate: true },
);

async function ejecutar(clave: string, peticion: () => Promise<ResultadoApi<Estacion>>, alLograr?: () => void): Promise<void> {
    if (accion.value !== null) {
        return;
    }
    accion.value = clave;
    const resultado = await peticion();
    accion.value = null;

    if (resultado.ok) {
        estado.value = resultado.data;
        exito(resultado.message);
        alLograr?.();
        return;
    }
    error(resultado.message);
    void polling.refrescar();
}

function llamar(grupo: GrupoCola): void {
    void ejecutar(`grupo-${grupo.clave}`, () => api.post<Estacion>('/asesor/turnos/siguiente', { servicios: grupo.servicios }));
}

function atender(): void {
    const turno = estado.value?.turno_actual;
    if (turno) {
        void ejecutar('atender', () => api.post<Estacion>(`/asesor/turnos/${turno.id}/atender`));
    }
}

function aplazar(): void {
    const turno = estado.value?.turno_actual;
    if (turno) {
        void ejecutar('aplazar', () => api.post<Estacion>(`/asesor/turnos/${turno.id}/aplazar`));
    }
}

function especifico(codigo: string): void {
    void ejecutar('especifico', () => api.post<Estacion>('/asesor/turnos/especifico', { codigo }), () => cola.value?.limpiarCodigo());
}

function rellamar(): void {
    const turno = estado.value?.turno_actual;
    if (turno) {
        void ejecutar('rellamar', () => api.post<Estacion>(`/asesor/turnos/${turno.id}/rellamar`));
    }
}

// Volver de una actividad no presencial (F4-N01).
async function volverAVentanilla(): Promise<void> {
    if (accion.value !== null) {
        return;
    }
    accion.value = 'no-presencial';
    const fin = await api.post<unknown>('/asesor/no-presencial/finalizar');
    accion.value = null;
    if (fin.ok) {
        exito(fin.message);
    } else {
        error(fin.message);
    }
    void polling.refrescar();
}

// Cola general (F4-Q09).
function siguienteGeneral(): void {
    void ejecutar('general', () => api.post<Estacion>('/asesor/turnos/siguiente-general'));
}

// Transferir (F4-Q11).
const transfiriendo = ref(false);
function transferir(servicioId: number, posicion: 'primero' | 'ultimo'): void {
    const turno = estado.value?.turno_actual;
    if (turno) {
        void ejecutar(
            'transferir',
            () => api.post<Estacion>(`/asesor/turnos/${turno.id}/transferir`, { servicio_id: servicioId, posicion }),
            () => (transfiriendo.value = false),
        );
    }
}

function volver(turno: TurnoAplazado): void {
    void ejecutar(`volver-${turno.id}`, () => api.post<Estacion>(`/asesor/turnos/${turno.id}/volver-a-llamar`));
}

function elegir(caja: CajaElegible): void {
    router.post(
        '/asesor/caja',
        { caja_id: caja.id },
        {
            preserveScroll: true,
            onStart: () => (enviando.value = caja.id),
            onFinish: () => (enviando.value = null),
            onSuccess: () => (cambiando.value = false),
            // Si otro asesor la tomó un instante antes, se avisa y la lista ya llega actualizada.
            onError: (errores) => error(Object.values(errores)[0] ?? 'No se pudo tomar la caja.'),
        },
    );
}

function liberar(): void {
    router.delete('/asesor/caja', {
        onStart: () => (enviando.value = 'liberar'),
        onFinish: () => (enviando.value = null),
        onError: (errores) => error(Object.values(errores)[0] ?? 'No se pudo liberar la caja.'),
    });
}
</script>

<template>
    <Head :title="caja ? `Caja ${caja.numero_caja}` : 'Elegir caja'" />

    <div class="mx-auto flex w-full flex-col gap-6" :class="eligiendo ? 'max-w-3xl' : 'max-w-[1400px]'">
        <!-- Elegir caja -->
        <section v-if="eligiendo" class="flex flex-col gap-5" aria-labelledby="t-elegir">
            <header class="flex flex-wrap items-end justify-between gap-3">
                <div class="flex flex-col gap-1">
                    <h1 id="t-elegir" class="font-display text-3xl font-bold text-huv">
                        {{ caja ? 'Cambiar de caja' : `Hola, ${page.props.auth.usuario?.nombre_completo}` }}
                    </h1>
                    <p class="text-[15px] text-tenue">
                        {{ caja ? 'Al elegir otra, la actual queda libre.' : 'Elija la caja donde va a atender. Mientras la use, nadie más podrá tomarla.' }}
                    </p>
                </div>
                <Boton v-if="caja" variante="fantasma" @click="cambiando = false">Cancelar</Boton>
            </header>

            <EstadoVacio
                v-if="cajas.length === 0"
                icono="cajas"
                titulo="No hay cajas activas"
                detalle="Pídale al administrador que cree o active las cajas de la sede."
            />

            <template v-else>
                <p class="text-sm font-semibold text-tenue">{{ libres }} {{ libres === 1 ? 'caja libre' : 'cajas libres' }} de {{ cajas.length }}</p>
                <ul class="grid gap-5 sm:grid-cols-2">
                    <li v-for="c in cajas" :key="c.id">
                        <Boton
                            :variante="caja?.id === c.id ? 'exito' : c.ocupada_por ? 'suave' : 'secundario'"
                            tamano="lg"
                            ancho
                            :deshabilitado="c.ocupada_por !== null || caja?.id === c.id || (enviando !== null && enviando !== c.id)"
                            :cargando="enviando === c.id"
                            :aria-label="c.ocupada_por ? `Caja ${c.numero_caja}, en uso por ${c.ocupada_por}` : `Elegir caja ${c.numero_caja}`"
                            @click="elegir(c)"
                        >
                            <span class="flex w-full items-center justify-between gap-4 py-2 text-left">
                                <span class="flex flex-col">
                                    <span class="font-display text-3xl leading-tight font-bold tabular-nums">Caja {{ c.numero_caja }}</span>
                                    <span class="text-sm font-medium opacity-80">
                                        {{ caja?.id === c.id ? 'Su caja actual' : c.ocupada_por ? `En uso · ${c.ocupada_por}` : (c.ubicacion ?? 'Libre') }}
                                    </span>
                                </span>
                                <Icono v-if="!c.ocupada_por && caja?.id !== c.id" nombre="check" :tamano="26" />
                            </span>
                        </Boton>
                    </li>
                </ul>
            </template>
        </section>

        <ActividadEnCurso
            v-if="caja && !cambiando && estado?.no_presencial"
            :sesion="estado.no_presencial"
            :enviando="accion === 'no-presencial'"
            @finalizar="volverAVentanilla"
        />

        <!-- Estación: la cola a la izquierda y el turno en el panel azul a la derecha (como en Fisiatría) -->
        <div v-if="caja && !cambiando && estado" class="grid gap-6 lg:h-[calc(100dvh-7.75rem)] lg:min-h-[36rem] lg:grid-cols-[minmax(0,7fr)_minmax(0,5fr)]">
            <div class="order-2 flex min-h-0 min-w-0 flex-col gap-6 lg:order-1">
                <ColaGeneral
                    v-if="estado.cola_general"
                    :cola="estado.cola_general"
                    :ocupado="fueraDeVentanilla"
                    :enviando="accion"
                    @siguiente="siguienteGeneral"
                    @llamar="especifico"
                />
                <ColaEstacion
                    ref="cola"
                    :grupos="estado.grupos"
                    :aplazados="estado.aplazados"
                    :ocupado="fueraDeVentanilla"
                    :enviando="accion"
                    @llamar="llamar"
                    @volver="volver"
                    @especifico="especifico"
                />
            </div>
            <div class="order-1 flex min-h-0 flex-col lg:order-2">
                <TurnoEnCurso
                    :turno="estado.turno_actual"
                    :enviando="accion"
                    :numero-caja="caja.numero_caja"
                    :puede-transferir="destinos.length > 0"
                    :atendidos-hoy="estado.atendidos_hoy"
                    :en-espera="enEspera"
                    :rapido="rapido"
                    :bloqueado="estado.no_presencial !== null"
                    :liberando="enviando === 'liberar'"
                    @atender="atender"
                    @aplazar="aplazar"
                    @rellamar="rellamar"
                    @transferir="transfiriendo = true"
                    @rapido="llamarRapido"
                    @cambiar="cambiando = true"
                    @liberar="liberar"
                />
            </div>
        </div>

        <TransferirTurno
            v-if="estado?.turno_actual"
            v-model="transfiriendo"
            :codigo="estado.turno_actual.codigo"
            :servicio-actual="estado.turno_actual.servicio"
            :destinos="destinos"
            :enviando="accion === 'transferir'"
            @transferir="transferir"
        />
    </div>
</template>
