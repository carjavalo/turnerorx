<script setup lang="ts">
import { Head, usePage } from '@inertiajs/vue3';
import { computed, onUnmounted, ref, watch } from 'vue';
import Boton from '@/components/Boton.vue';
import PanelLlamado from '@/components/PanelLlamado.vue';
import RotadorMultimedia from '@/components/tv/RotadorMultimedia.vue';
import { useAudioQueue } from '@/composables/useAudioQueue';
import { usePolling } from '@/composables/usePolling';
import { api } from '@/lib/api';
import type { AnuncioTv, EstadoTv, LlamadoTv, PantallaTv } from '@/types/tv';

// TV de la sala de espera (F4-D02, DESIGN.md §7): turno llamado en el panel hundido,
// últimos llamados debajo, multimedia a la derecha (F4-D04) y barra de avisos (F4-D03),
// ambas configurables desde la administración sin recargar la TV. Consulta el estado sin sesión y anuncia por voz cada evento nuevo una sola vez.
const props = defineProps<{ estado: EstadoTv; sede: string }>();

const page = usePage();
const llamados = ref<LlamadoTv[]>(props.estado.llamados);
const pantalla = ref<PantallaTv>(props.estado.pantalla);
let ultimoId = props.estado.ultimo_id;
const anunciados = new Map<number, AnuncioTv>();

const voz = useAudioQueue();
const polling = usePolling<EstadoTv>((signal) => api.get<EstadoTv>(`/tv/estado?desde=${ultimoId}`, { signal, ignorarSesion: true }), {
    intervaloMs: page.props.polling.tv * 1000,
    pausarOculto: false,
    inmediato: false,
    maxEsperaMs: 30_000,
});

// Una TV que no está en pantalla (pestaña oculta, ventana minimizada o cerrada) no habla:
// calla al ocultarse y no acumula anuncios; al volver solo anuncia los nuevos.
const visible = (): boolean => document.visibilityState === 'visible';
const alCambiarVisibilidad = (): void => {
    if (!visible()) {
        voz.detener();
    }
};
document.addEventListener('visibilitychange', alCambiarVisibilidad);
onUnmounted(() => document.removeEventListener('visibilitychange', alCambiarVisibilidad));

watch(polling.datos, (datos) => {
    if (!datos) {
        return;
    }
    llamados.value = datos.llamados;
    pantalla.value = datos.pantalla;
    for (const anuncio of datos.anuncios) {
        anunciados.set(anuncio.id, anuncio);
        if (visible()) {
            voz.encolar(anuncio);
        }
    }
    // El servidor solo manda anuncios posteriores a `desde`; al cambiar el día los ids
    // siguen subiendo, así que basta con continuar desde el último que reporta.
    ultimoId = Math.max(ultimoId, datos.ultimo_id);
});

// Mientras suena un anuncio se muestra ese turno; si no, el último llamado.
const destacado = computed(() => {
    const sonando = voz.actual.value ? anunciados.get(voz.actual.value.id) : undefined;
    if (sonando) {
        return { clave: `a${sonando.id}`, codigo: sonando.codigo, caja: sonando.caja };
    }
    const ultimo = llamados.value[0];
    return ultimo ? { clave: `t${ultimo.id}`, codigo: ultimo.codigo, caja: ultimo.caja } : null;
});
const anteriores = computed(() => llamados.value.filter((l) => l.codigo !== destacado.value?.codigo).slice(0, 4));

const ahora = ref(new Date());
const reloj = setInterval(() => (ahora.value = new Date()), 1000);
onUnmounted(() => clearInterval(reloj));
const hora = computed(() => ahora.value.toLocaleTimeString('es-CO', { hour: '2-digit', minute: '2-digit' }));
const fecha = computed(() => ahora.value.toLocaleDateString('es-CO', { weekday: 'long', day: 'numeric', month: 'long' }));

</script>

<template>
    <Head title="Turnos" />

    <div class="flex h-screen flex-col overflow-hidden bg-noche text-white">
        <header class="flex items-center justify-between px-14 pt-10 pb-6">
            <p class="flex items-baseline gap-5">
                <span class="font-display text-4xl font-bold">Hospital Universitario del Valle</span>
                <span class="rounded-full bg-white/12 px-4 py-1 text-xl font-semibold tracking-wide">{{ sede }}</span>
            </p>
            <p class="flex items-baseline gap-5 tabular-nums">
                <span class="text-2xl text-white/75 first-letter:uppercase">{{ fecha }}</span>
                <span class="font-display text-5xl font-bold">{{ hora }}</span>
            </p>
        </header>

        <!-- Turnos 40 % · fotos y videos 60 % -->
        <main class="grid min-h-0 flex-1 grid-cols-[minmax(0,2fr)_minmax(0,3fr)] gap-10 px-14 pb-8">
            <section class="flex min-h-0 flex-col gap-8" aria-live="polite">
                <PanelLlamado v-if="destacado" :key="destacado.clave" tv :codigo="destacado.codigo" :destino="`Caja ${destacado.caja ?? ''}`" />
                <div v-else class="flex flex-col gap-3 rounded-[44px] bg-white/8 px-16 py-20">
                    <span class="font-display text-6xl font-bold">Aún no hay turnos llamados</span>
                    <span class="text-3xl text-white/75">Cuando llamen su turno aparecerá aquí con la caja a la que debe ir.</span>
                </div>

                <div v-if="anteriores.length" class="flex flex-col gap-4">
                    <h2 class="text-xl font-semibold tracking-widest text-white/70 uppercase">Últimos llamados</h2>
                    <ul class="flex flex-col gap-3">
                        <li v-for="l in anteriores" :key="l.id" class="flex items-baseline justify-between gap-6 rounded-3xl bg-white/10 px-8 py-4">
                            <span class="font-display text-5xl font-bold whitespace-nowrap tabular-nums">{{ l.codigo }}</span>
                            <span class="font-display text-4xl font-semibold whitespace-nowrap text-white/85">Caja {{ l.caja }}</span>
                        </li>
                    </ul>
                </div>
            </section>

            <aside v-if="pantalla.multimedia.length" class="min-h-0" aria-hidden="true">
                <RotadorMultimedia :archivos="pantalla.multimedia" />
            </aside>
            <aside v-else class="flex flex-col justify-center gap-6 rounded-[44px] bg-white/6 px-20 py-12">
                <span class="font-display text-5xl leading-tight font-bold">Siga su turno desde el celular</span>
                <span class="text-3xl leading-snug text-white/80">Escanee el código de su ticket para ver cuántos turnos faltan.</span>
            </aside>
        </main>

        <footer v-if="pantalla.aviso.activo && pantalla.aviso.mensaje" class="overflow-hidden bg-naranja py-4 text-[#1b0d02]">
            <p :key="pantalla.aviso.mensaje" class="aviso-tv w-max text-3xl font-semibold whitespace-nowrap" :style="{ animationDuration: `${pantalla.aviso.velocidad}s` }">
                {{ pantalla.aviso.mensaje }}
            </p>
        </footer>

        <div v-if="voz.bloqueado.value" class="fixed inset-0 z-10 grid place-items-center bg-noche/85">
            <div class="flex flex-col items-center gap-6 text-center">
                <p class="text-4xl font-semibold">El navegador pide un toque para reproducir la voz.</p>
                <Boton tamano="xl" @click="voz.activar()">Activar sonido</Boton>
            </div>
        </div>
    </div>
</template>

<style scoped>
.aviso-tv {
    padding-left: 100%;
    animation: desplazar 60s linear infinite;
}

@keyframes desplazar {
    to {
        transform: translateX(-100%);
    }
}

@media (prefers-reduced-motion: reduce) {
    .aviso-tv {
        padding-left: 3.5rem;
        animation: none;
    }
}
</style>
