<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { computed, ref, useTemplateRef, watch } from 'vue';
import Boton from '@/components/Boton.vue';
import CampoArea from '@/components/CampoArea.vue';
import ConfirmarSalida from '@/components/ConfirmarSalida.vue';
import EstadoVacio from '@/components/EstadoVacio.vue';
import ActividadEnCurso from '@/components/noPresencial/ActividadEnCurso.vue';
import BandejaCorreos from '@/components/noPresencial/BandejaCorreos.vue';
import Tarjeta from '@/components/Tarjeta.vue';
import { useCambiosSinGuardar } from '@/composables/useCambiosSinGuardar';
import { useNotificaciones } from '@/composables/useNotificaciones';
import AsesorLayout from '@/layouts/AsesorLayout.vue';
import { api } from '@/lib/api';
import { duracion, duracionEnPalabras, hora, totalEnPalabras } from '@/lib/tiempo';
import type { EstadoNoPresencial } from '@/types/noPresencial';
import type { ResultadoApi } from '@/types/api';

// Canal no presencial del asesor (F4-N01, F4-N03), como en Fisiatría. Mientras la actividad
// está en curso no recibe turnos. Con el buzón de Gmail conectado, la actividad es un correo
// de la bandeja compartida; si no, el asesor la describe.
defineOptions({ layout: AsesorLayout });

const props = defineProps<{ tieneCaja: boolean; estado: EstadoNoPresencial; bandeja: boolean }>();

const { error, exito } = useNotificaciones();
const estado = ref<EstadoNoPresencial>(props.estado);
const actividad = ref('');
// Si escribió la actividad y se va a otra pantalla sin iniciarla, se le pregunta.
const salida = useCambiosSinGuardar(computed(() => actividad.value.trim() !== ''));
const enviando = ref<'iniciar' | 'finalizar' | null>(null);
const bandejaRef = useTemplateRef<{ recargar: () => void; cerrar: () => void }>('bandejaRef');

watch(
    () => props.estado,
    (nuevo) => (estado.value = nuevo),
);

async function ejecutar(clave: 'iniciar' | 'finalizar', peticion: () => Promise<ResultadoApi<EstadoNoPresencial>>): Promise<boolean> {
    if (enviando.value !== null) {
        return false;
    }
    enviando.value = clave;
    const resultado = await peticion();
    enviando.value = null;
    if (!resultado.ok) {
        error(resultado.message);
        return false;
    }
    estado.value = resultado.data;
    exito(resultado.message);
    return true;
}

async function iniciarManual(): Promise<void> {
    if (await ejecutar('iniciar', () => api.post<EstadoNoPresencial>('/asesor/no-presencial/iniciar', { actividad: actividad.value }))) {
        actividad.value = '';
    }
}

async function atenderCorreo(correo: string, nota: string): Promise<void> {
    await ejecutar('iniciar', () => api.post<EstadoNoPresencial>('/asesor/no-presencial/iniciar', { correo, nota }));
    bandejaRef.value?.recargar();
    bandejaRef.value?.cerrar();
}

async function finalizar(): Promise<void> {
    if (await ejecutar('finalizar', () => api.post<EstadoNoPresencial>('/asesor/no-presencial/finalizar'))) {
        bandejaRef.value?.recargar();
    }
}
</script>

<template>
    <Head title="No presencial" />

    <div class="mx-auto flex w-full max-w-7xl flex-col gap-6">
        <header class="flex flex-col gap-1">
            <h1 class="font-display text-4xl font-bold text-huv">Canal no presencial</h1>
            <p class="text-[15px] text-tenue">
                {{ bandeja ? 'Atienda los correos del buzón de la sede.' : 'Registre lo que atiende fuera de la ventanilla: llamadas, correos, trámites.' }}
                Mientras tanto no recibe turnos.
            </p>
        </header>

        <EstadoVacio v-if="!tieneCaja && !estado.actual" icono="cajas" titulo="Primero elija su caja" detalle="El canal no presencial se usa desde la caja donde atiende.">
            <Boton href="/asesor">Ir a la estación</Boton>
        </EstadoVacio>

        <template v-else>
            <ActividadEnCurso v-if="estado.actual" :sesion="estado.actual" :enviando="enviando === 'finalizar'" @finalizar="finalizar" />

            <BandejaCorreos v-if="bandeja" ref="bandejaRef" :puede-atender="estado.actual === null" :enviando="enviando === 'iniciar'" @atender="atenderCorreo" />

            <Tarjeta v-else-if="!estado.actual" titulo="Nueva actividad">
                <form id="form-actividad" class="flex flex-col gap-4" @submit.prevent="iniciarManual">
                    <CampoArea
                        v-model="actividad"
                        etiqueta="¿Qué va a atender?"
                        :filas="3"
                        maxlength="500"
                        required
                        placeholder="Por ejemplo: llamada de un paciente para reprogramar su cita"
                    />
                    <div>
                        <Boton tipo="submit" tamano="lg" :cargando="enviando === 'iniciar'" :deshabilitado="actividad.trim() === ''">Salir de la ventanilla</Boton>
                    </div>
                </form>
            </Tarjeta>
        </template>

        <Tarjeta titulo="Hoy" :detalle="`${estado.hoy.length} actividad${estado.hoy.length === 1 ? '' : 'es'} · ${totalEnPalabras(estado.total_segundos)} fuera de la ventanilla`">
            <EstadoVacio v-if="estado.hoy.length === 0" compacto icono="reloj" titulo="Sin actividades" detalle="Aquí quedan las actividades que finalice hoy." />
            <ul v-else class="flex flex-col divide-y divide-[#e6ebf1]">
                <li v-for="s in estado.hoy" :key="s.id" class="flex flex-wrap items-center gap-x-4 gap-y-1 py-3">
                    <span class="w-28 text-sm text-tenue tabular-nums">{{ hora(s.inicio) }} – {{ hora(s.fin) }}</span>
                    <span class="flex min-w-0 flex-1 flex-col">
                        <span class="text-[15px] break-words">{{ s.actividad }}</span>
                        <span v-if="s.correo?.recibido" class="text-sm text-tenue">
                            Llegó a las {{ hora(s.correo.recibido) }} · esperó {{ duracionEnPalabras(s.correo.espera) }} · de la llegada a atendido
                            {{ duracionEnPalabras(s.correo.resolucion) }}
                        </span>
                    </span>
                    <span class="text-[15px] tabular-nums" title="Atención">{{ duracion(s.duracion) }}</span>
                </li>
            </ul>
        </Tarjeta>
    </div>

    <ConfirmarSalida v-model="salida.preguntando.value" formulario="form-actividad" @descartar="salida.descartar" @seguir="salida.seguir" />
</template>
