<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import Aviso from '@/components/Aviso.vue';
import Boton from '@/components/Boton.vue';
import CampoSelect from '@/components/CampoSelect.vue';
import CampoTexto from '@/components/CampoTexto.vue';
import EstadoVacio from '@/components/EstadoVacio.vue';
import Icono from '@/components/Icono.vue';
import Modal from '@/components/Modal.vue';
import Tarjeta from '@/components/Tarjeta.vue';
import { avisarErroresSueltos } from '@/composables/useEliminar';
import { useAudioQueue } from '@/composables/useAudioQueue';
import { useNotificaciones } from '@/composables/useNotificaciones';
import AdminLayout from '@/layouts/AdminLayout.vue';
import { api } from '@/lib/api';

// Panel de voz (F4-V03): revisa que estén los audios con que la TV anuncia los turnos,
// deja escuchar un anuncio y subir el .mp3 que falte. La TV usa los mismos audios.
defineOptions({ layout: AdminLayout });

const props = defineProps<{
    hasta: number;
    codigos: string[];
    cajas: number[];
    faltantes: string[];
    conteo: { frases: number; letras: number; numeros: number };
    maxKb: number;
}>();

const { error } = useNotificaciones();

// Revisión.
const hastaTexto = ref(String(props.hasta));
const revisando = ref(false);
function revisar(): void {
    router.get('/admin/voz', { hasta: hastaTexto.value }, {
        preserveScroll: true,
        preserveState: true,
        onStart: () => (revisando.value = true),
        onFinish: () => (revisando.value = false),
    });
}
const MOSTRAR = 60;
const verTodos = ref(false);
const listaFaltantes = computed(() => (verTodos.value ? props.faltantes : props.faltantes.slice(0, MOSTRAR)));

// Prueba.
const cola = useAudioQueue({ pausaMs: 0 });
const prueba = ref({ codigo: props.codigos[0] ?? 'A', numero: '1', caja: String(props.cajas[0] ?? 1) });
const probando = ref(false);
const faltanEnPrueba = ref<string[]>([]);
const opcionesCodigo = computed(() => (props.codigos.length > 0 ? props.codigos : ['A']).map((c) => ({ valor: c, texto: c })));
const opcionesCaja = computed(() => (props.cajas.length > 0 ? props.cajas : [1]).map((c) => ({ valor: String(c), texto: `Caja ${c}` })));

async function escuchar(): Promise<void> {
    cola.detener();
    cola.activar();
    probando.value = true;
    const q = new URLSearchParams({ codigo: prueba.value.codigo, numero: prueba.value.numero, caja: prueba.value.caja });
    const r = await api.get<{ audio: string[]; faltantes: string[] }>(`/admin/voz/anuncio?${q}`);
    probando.value = false;
    if (!r.ok) {
        error(r.message);
        return;
    }
    faltanEnPrueba.value = r.data.faltantes;
    cola.encolar({ id: Date.now(), audio: r.data.audio });
}

// Subida.
const abierto = ref(false);
const subida = useForm<{ ruta: string; archivo: File | null }>({ ruta: '', archivo: null });
const selector = ref<HTMLInputElement | null>(null);

function abrirSubida(ruta = ''): void {
    subida.reset();
    subida.clearErrors();
    subida.ruta = ruta;
    abierto.value = true;
}

function elegir(evento: Event): void {
    subida.archivo = (evento.target as HTMLInputElement).files?.[0] ?? null;
}

function subir(): void {
    subida.post('/admin/voz/audios', {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => (abierto.value = false),
        onError: (e) => avisarErroresSueltos(e, ['ruta', 'archivo']),
    });
}
</script>

<template>
    <Head title="Voz" />

    <header class="flex flex-wrap items-end justify-between gap-4">
        <div class="flex flex-col gap-1">
            <h1 class="font-display text-4xl font-bold text-huv">Voz</h1>
            <p class="text-[15px] text-tenue">Audios con que la TV anuncia «Turno A C cinco, diríjase a la caja dos».</p>
        </div>
        <Boton variante="secundario" @click="abrirSubida()"><Icono nombre="mas" :tamano="18" />Subir audio</Boton>
    </header>

    <div class="grid gap-6 xl:grid-cols-[minmax(0,3fr)_minmax(0,2fr)]">
        <Tarjeta
            titulo="Audios del anuncio"
            :detalle="`${conteo.frases} frases · ${conteo.letras} letras · ${conteo.numeros} números · códigos ${codigos.join(', ') || '—'} · ${cajas.length} cajas`"
        >
            <form class="flex flex-wrap items-end gap-3" @submit.prevent="revisar">
                <CampoTexto v-model="hastaTexto" etiqueta="Revisar turnos hasta el número" tipo="number" min="1" max="999" class="w-56" />
                <Boton tipo="submit" variante="suave" :cargando="revisando">Revisar</Boton>
            </form>

            <EstadoVacio
                v-if="faltantes.length === 0"
                compacto
                tono="exito"
                icono="check"
                titulo="Están todos los audios"
                :detalle="`La TV puede anunciar los turnos 1 a ${hasta} de cada servicio en todas las cajas.`"
            />
            <template v-else>
                <Aviso tono="error">
                    <span>
                        Faltan <strong>{{ faltantes.length }}</strong> audios para anunciar los turnos 1 a {{ hasta }}. Sin ellos, la TV se salta esa
                        parte del anuncio.
                    </span>
                </Aviso>
                <ul class="flex flex-col divide-y divide-[#e6ebf1]">
                    <li v-for="f in listaFaltantes" :key="f" class="flex items-center justify-between gap-3 py-2.5">
                        <code class="text-[15px]">{{ f }}</code>
                        <Boton variante="fantasma" tamano="sm" :aria-label="`Subir ${f}`" @click="abrirSubida(f)">Subir</Boton>
                    </li>
                </ul>
                <div v-if="faltantes.length > MOSTRAR && !verTodos">
                    <Boton variante="suave" tamano="sm" @click="verTodos = true">Ver los {{ faltantes.length }}</Boton>
                </div>
            </template>
        </Tarjeta>

        <Tarjeta titulo="Probar un anuncio" detalle="Suena en este equipo, no en la TV.">
            <form class="grid gap-4 sm:grid-cols-3" @submit.prevent="escuchar">
                <CampoSelect v-model="prueba.codigo" etiqueta="Servicio" :opciones="opcionesCodigo" />
                <CampoTexto v-model="prueba.numero" etiqueta="Número" tipo="number" min="1" max="9999" />
                <CampoSelect v-model="prueba.caja" etiqueta="Caja" :opciones="opcionesCaja" />
                <div class="flex flex-wrap gap-3 sm:col-span-3">
                    <Boton tipo="submit" :cargando="probando">Escuchar</Boton>
                    <Boton v-if="cola.actual.value" variante="fantasma" @click="cola.detener()">Detener</Boton>
                </div>
            </form>
            <Aviso v-if="faltanEnPrueba.length > 0" tono="error">
                <span>Este anuncio se escucha incompleto: falta {{ faltanEnPrueba.join(', ') }}.</span>
            </Aviso>
        </Tarjeta>
    </div>

    <Modal v-model="abierto" titulo="Subir audio" descripcion="Si ya existe un audio con ese nombre, se reemplaza.">
        <form id="form-voz" class="flex flex-col gap-4" novalidate @submit.prevent="subir">
            <CampoTexto v-model="subida.ruta" etiqueta="Nombre" placeholder="numeros/125.mp3" :error="subida.errors.ruta" autocompletar="off" />
            <p class="-mt-2 text-sm text-tenue">letras/A.mp3, numeros/125.mp3 o frases/turno.mp3</p>
            <label class="flex flex-col gap-2">
                <span class="text-sm font-semibold">Archivo .mp3 (hasta {{ Math.round(maxKb / 1024) }} MB)</span>
                <input
                    ref="selector"
                    type="file"
                    accept=".mp3,audio/mpeg"
                    class="rounded-xl border border-borde bg-white px-3 py-2.5 text-[15px] file:mr-3 file:rounded-lg file:border-0 file:bg-huv-suave file:px-3 file:py-1.5 file:font-semibold file:text-huv"
                    @change="elegir"
                />
                <span v-if="subida.errors.archivo" class="text-sm text-[#b42318]">{{ subida.errors.archivo }}</span>
            </label>
        </form>
        <template #acciones>
            <Boton variante="fantasma" @click="abierto = false">Cancelar</Boton>
            <Boton tipo="submit" form="form-voz" :cargando="subida.processing" :deshabilitado="!subida.archivo || subida.ruta.trim() === ''">Subir</Boton>
        </template>
    </Modal>
</template>
