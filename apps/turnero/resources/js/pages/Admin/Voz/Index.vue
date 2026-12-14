<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import SelectorArchivo from '@/components/adminTv/SelectorArchivo.vue';
import ComoSuenaAnuncio from '@/components/adminVoz/ComoSuenaAnuncio.vue';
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
//
// Orden de la pantalla: (1) cómo se arma un anuncio y si se escucha completo, (2) qué
// audios faltan, agrupados por carpeta, con su botón para subirlos, (3) probar un anuncio.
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

// Faltantes por carpeta: frases, letras y números se suben a lugares distintos.
type Carpeta = 'frases' | 'letras' | 'numeros';
const grupos: { clave: Carpeta; titulo: string; explica: string }[] = [
    { clave: 'frases', titulo: 'Frases', explica: '«Turno» y «diríjase a la caja número»' },
    { clave: 'letras', titulo: 'Letras', explica: 'Las letras del código del servicio' },
    { clave: 'numeros', titulo: 'Números', explica: 'El número del turno y el de la caja' },
];
const faltanPor = computed(() => {
    const r: Record<Carpeta, string[]> = { frases: [], letras: [], numeros: [] };
    for (const f of props.faltantes) {
        const carpeta = f.split('/')[0] as Carpeta;
        (r[carpeta] ?? r.numeros).push(f);
    }
    return r;
});
const MOSTRAR = 48;
const verTodos = ref<Record<Carpeta, boolean>>({ frases: false, letras: false, numeros: false });
const visibles = (c: Carpeta): string[] => (verTodos.value[c] ? faltanPor.value[c] : faltanPor.value[c].slice(0, MOSTRAR));
const nombreCorto = (ruta: string): string => ruta.replace(/^[^/]+\//, '').replace(/\.mp3$/, '');
const completo = computed(() => props.faltantes.length === 0);

// Prueba.
const cola = useAudioQueue({ pausaMs: 0 });
const prueba = ref({ codigo: props.codigos[0] ?? 'A', numero: '1', caja: String(props.cajas[0] ?? 1) });
const probando = ref(false);
const faltanEnPrueba = ref<string[]>([]);
const probado = ref(false);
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
    probado.value = true;
    cola.encolar({ id: Date.now(), audio: r.data.audio });
}
function cambiarPrueba(): void {
    probado.value = false;
    faltanEnPrueba.value = [];
}

// Subida.
const abierto = ref(false);
const subida = useForm<{ ruta: string; archivo: File | null }>({ ruta: '', archivo: null });
const sugerida = ref('');

function abrirSubida(ruta = ''): void {
    subida.reset();
    subida.clearErrors();
    subida.ruta = ruta;
    sugerida.value = ruta;
    abierto.value = true;
}

function elegir(archivo: File | null): void {
    subida.archivo = archivo;
}

function subir(): void {
    subida.post('/admin/voz/audios', {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => (abierto.value = false),
        onError: (e) => avisarErroresSueltos(e, ['ruta', 'archivo']),
    });
}
// Con cambios: eligió un archivo o escribió un nombre distinto del sugerido.
const subidaSucia = computed(() => subida.archivo !== null || subida.ruta.trim() !== sugerida.value);
</script>

<template>
    <Head title="Voz" />

    <header class="flex flex-wrap items-end justify-between gap-4">
        <div class="flex max-w-[65ch] flex-col gap-1">
            <h1 class="font-display text-4xl font-bold text-huv">Voz</h1>
            <p class="text-[15px] text-tenue">
                La TV anuncia cada turno juntando audios cortos. Aquí revisa que estén todos, los escucha y sube el que falte.
            </p>
        </div>
        <Boton variante="secundario" @click="abrirSubida()"><Icono nombre="mas" :tamano="18" />Subir audio</Boton>
    </header>

    <!-- Estado general -->
    <section
        class="flex flex-wrap items-center gap-x-6 gap-y-3 rounded-2xl px-6 py-5"
        :class="completo ? 'bg-exito-suave' : 'bg-naranja-suave'"
        aria-live="polite"
    >
        <span class="grid size-11 shrink-0 place-items-center rounded-full bg-white" :class="completo ? 'text-exito' : 'text-naranja-texto'">
            <Icono :nombre="completo ? 'check' : 'alerta'" :tamano="22" />
        </span>
        <div class="flex min-w-0 flex-1 flex-col gap-0.5">
            <p class="text-[17px] font-semibold" :class="completo ? 'text-exito' : 'text-naranja-tinta'">
                <template v-if="completo">Los anuncios se escuchan completos</template>
                <template v-else>Faltan <span class="tabular-nums">{{ faltantes.length }}</span> audios: algunos anuncios se escuchan incompletos</template>
            </p>
            <p class="text-sm text-tinta/75">
                Revisado para los turnos 1 a <span class="tabular-nums">{{ hasta }}</span> de {{ codigos.length }} servicio{{ codigos.length === 1 ? '' : 's' }}
                ({{ codigos.join(', ') || '—' }}) en {{ cajas.length }} caja{{ cajas.length === 1 ? '' : 's' }}.
                <template v-if="!completo">Sin esos audios, la TV se salta esa parte del anuncio.</template>
            </p>
        </div>
        <form class="flex flex-wrap items-end gap-3" @submit.prevent="revisar">
            <CampoTexto v-model="hastaTexto" etiqueta="Revisar hasta el turno" tipo="number" min="1" max="999" class="w-48" />
            <Boton tipo="submit" variante="secundario" tamano="sm" :cargando="revisando">Revisar</Boton>
        </form>
    </section>

    <div class="flex flex-col gap-6">
        <!-- Audios por carpeta -->
        <Tarjeta titulo="Audios por carpeta" detalle="Cada anuncio usa piezas de estas tres carpetas.">
            <ul class="grid gap-3 sm:grid-cols-3">
                <li v-for="g in grupos" :key="g.clave" class="flex flex-col gap-1 rounded-xl p-4" :class="faltanPor[g.clave].length ? 'bg-naranja-suave/60' : 'bg-fondo'">
                    <span class="flex items-center justify-between gap-2">
                        <strong class="text-[15px]">{{ g.titulo }}</strong>
                        <span
                            class="rounded-full px-2 py-0.5 text-[13px] font-semibold tabular-nums"
                            :class="faltanPor[g.clave].length ? 'bg-white text-naranja-texto' : 'bg-white text-exito'"
                        >
                            {{ faltanPor[g.clave].length ? `faltan ${faltanPor[g.clave].length}` : 'completas' }}
                        </span>
                    </span>
                    <span class="font-display text-3xl leading-tight font-bold text-huv tabular-nums">
                        {{ conteo[g.clave] }} <span class="text-base font-semibold text-tenue">cargados</span>
                    </span>
                    <span class="text-sm text-tenue">{{ g.explica }}</span>
                </li>
            </ul>

            <EstadoVacio
                v-if="completo"
                compacto
                tono="exito"
                icono="check"
                titulo="No falta ningún audio"
                :detalle="`La TV puede anunciar los turnos 1 a ${hasta} de cada servicio en todas las cajas.`"
            />
            <div v-else class="flex flex-col gap-5">
                <p class="text-[15px] text-tenue">Toque un audio para subirlo; el nombre ya queda escrito.</p>
                <section v-for="g in grupos.filter((x) => faltanPor[x.clave].length)" :key="g.clave" class="flex flex-col gap-2.5" :aria-labelledby="`falta-${g.clave}`">
                    <h3 :id="`falta-${g.clave}`" class="text-sm font-semibold tracking-wide text-tenue uppercase">
                        Faltan en {{ g.clave }}/ <span class="tabular-nums">· {{ faltanPor[g.clave].length }}</span>
                    </h3>
                    <ul class="flex flex-wrap gap-2">
                        <li v-for="f in visibles(g.clave)" :key="f">
                            <Boton variante="suave" tamano="sm" :aria-label="`Subir ${f}`" :title="f" @click="abrirSubida(f)">
                                <span class="font-display tabular-nums">{{ nombreCorto(f) }}</span>
                            </Boton>
                        </li>
                    </ul>
                    <div v-if="faltanPor[g.clave].length > MOSTRAR && !verTodos[g.clave]">
                        <Boton variante="fantasma" tamano="sm" @click="verTodos[g.clave] = true">Ver los {{ faltanPor[g.clave].length }}</Boton>
                    </div>
                </section>
            </div>
        </Tarjeta>

        <!-- Probar -->
        <Tarjeta titulo="Probar un anuncio" detalle="Suena en este equipo, no en la TV.">
            <form class="grid gap-4 sm:grid-cols-3" @submit.prevent="escuchar">
                <CampoSelect v-model="prueba.codigo" etiqueta="Servicio" :opciones="opcionesCodigo" @change="cambiarPrueba" />
                <CampoTexto v-model="prueba.numero" etiqueta="Número" tipo="number" min="1" max="9999" @input="cambiarPrueba" />
                <CampoSelect v-model="prueba.caja" etiqueta="Caja" :opciones="opcionesCaja" @change="cambiarPrueba" />
                <div class="flex flex-wrap gap-3 sm:col-span-3">
                    <Boton tipo="submit" :cargando="probando"><Icono nombre="voz" :tamano="18" />Escuchar</Boton>
                    <Boton v-if="cola.actual.value" variante="fantasma" @click="cola.detener()">Detener</Boton>
                </div>
            </form>

            <div class="flex flex-col gap-2 rounded-xl bg-fondo p-4">
                <p class="text-sm font-semibold text-tenue">{{ cola.actual.value ? 'Sonando…' : 'Así se arma este anuncio' }}</p>
                <ComoSuenaAnuncio :codigo="prueba.codigo" :numero="prueba.numero" :caja="prueba.caja" :faltantes="faltanEnPrueba" :sonando="Boolean(cola.actual.value)" />
            </div>

            <Aviso v-if="faltanEnPrueba.length > 0" tono="error">
                <span>Este anuncio se escucha incompleto: falta {{ faltanEnPrueba.join(', ') }}.</span>
            </Aviso>
            <p v-else-if="probado" class="flex items-center gap-2 text-[15px] font-semibold text-exito">
                <Icono nombre="check" :tamano="18" />Este anuncio tiene todos sus audios.
            </p>
        </Tarjeta>
    </div>

    <Modal v-model="abierto" titulo="Subir audio" descripcion="Si ya existe un audio con ese nombre, se reemplaza." :sucio="subidaSucia" formulario="form-voz">
        <form id="form-voz" class="flex flex-col gap-4" novalidate @submit.prevent="subir">
            <CampoTexto v-model="subida.ruta" etiqueta="Nombre" placeholder="numeros/125.mp3" :error="subida.errors.ruta" autocompletar="off" />
            <p class="-mt-2 pl-6 text-sm text-tenue">Carpeta y nombre: letras/A.mp3, numeros/125.mp3 o frases/turno.mp3</p>
            <SelectorArchivo
                :etiqueta="`Elegir el .mp3 (hasta ${Math.round(maxKb / 1024)} MB)`"
                aceptar=".mp3,audio/mpeg"
                :error="subida.errors.archivo"
                :archivo="subida.archivo"
                @elegir="elegir"
            />
        </form>
        <template #acciones="{ cerrar }">
            <Boton variante="fantasma" @click="cerrar">Cancelar</Boton>
            <Boton tipo="submit" form="form-voz" :cargando="subida.processing" :deshabilitado="!subida.archivo || subida.ruta.trim() === ''">Subir</Boton>
        </template>
    </Modal>
</template>
