<script setup lang="ts">
import { computed, onUnmounted, ref, watch } from 'vue';
import type { ArchivoAdmin } from '@/types/tv';

// Miniatura de la TV de la sala (pages/Tv/Pantalla.vue) con la configuración que se está
// editando: así se ve el efecto antes de guardar. Turnos de ejemplo; la multimedia activa
// rota con sus segundos (los videos, 8 s en la miniatura) y la barra corre a su velocidad.
const props = defineProps<{
    aviso: { activo: boolean; mensaje: string; velocidad: number };
    multimedia: ArchivoAdmin[];
    sede: string;
}>();

const activos = computed(() => props.multimedia.filter((m) => m.activo));
const indice = ref(0);
const actual = computed(() => activos.value[indice.value % Math.max(1, activos.value.length)] ?? null);

let temporizador: ReturnType<typeof setTimeout> | undefined;
function programar(): void {
    clearTimeout(temporizador);
    if (activos.value.length < 2 || !actual.value) {
        return;
    }
    const segundos = actual.value.tipo === 'imagen' ? Math.max(2, actual.value.duracion) : 8;
    temporizador = setTimeout(() => {
        indice.value = (indice.value + 1) % activos.value.length;
        programar();
    }, segundos * 1000);
}
watch(activos, () => ((indice.value = 0), programar()), { immediate: true });
onUnmounted(() => clearTimeout(temporizador));

const velocidad = computed(() => Math.max(5, Number(props.aviso.velocidad) || 60));
const conBarra = computed(() => props.aviso.activo && props.aviso.mensaje.trim() !== '');
</script>

<template>
    <figure class="flex flex-col gap-2">
        <div
            class="relative flex aspect-video w-full flex-col overflow-hidden rounded-xl bg-noche text-white shadow-superficie-alta ring-[6px] ring-[#1d2939]"
            role="img"
            :aria-label="`Vista previa de la TV: ${actual ? `muestra ${actual.nombre}` : 'sin multimedia'}${conBarra ? ', con barra de avisos' : ', sin barra de avisos'}.`"
        >
            <div class="flex items-center justify-between px-[4%] pt-[3%] pb-[2%] text-[clamp(7px,1.1vw,11px)]">
                <span class="flex items-baseline gap-2">
                    <span class="font-display font-bold">Hospital Universitario del Valle</span>
                    <span class="rounded-full bg-white/12 px-1.5 font-semibold">{{ sede }}</span>
                </span>
                <span class="font-display font-bold tabular-nums">10:30</span>
            </div>
            <div class="grid min-h-0 flex-1 grid-cols-[2fr_3fr] gap-[3%] px-[4%] pb-[3%]">
                <div class="flex min-h-0 flex-col gap-[6%]">
                    <div class="flex flex-1 flex-col justify-center rounded-[10px] bg-huv px-[8%]">
                        <span class="text-[clamp(6px,0.8vw,9px)] font-semibold tracking-widest text-white/75 uppercase">Turno</span>
                        <span class="font-display text-[clamp(18px,3.4vw,38px)] leading-none font-bold tabular-nums">AC-012</span>
                        <span class="font-display text-[clamp(9px,1.5vw,16px)] font-semibold text-naranja">Caja 2</span>
                    </div>
                    <div class="flex flex-col gap-[4%]">
                        <span v-for="t in ['FP-004', 'CC-007']" :key="t" class="rounded-md bg-white/10 px-[8%] py-[6%] font-display text-[clamp(7px,1.1vw,12px)] font-bold tabular-nums">{{ t }}</span>
                    </div>
                </div>
                <div class="min-h-0 overflow-hidden rounded-[10px] bg-white/6">
                    <Transition name="cambio" mode="out-in">
                        <img v-if="actual?.tipo === 'imagen'" :key="`i${actual.id}`" :src="actual.url" alt="" class="size-full object-cover" />
                        <video v-else-if="actual?.tipo === 'video'" :key="`v${actual.id}`" :src="actual.url" class="size-full object-cover" muted autoplay loop playsinline></video>
                        <div v-else key="vacio" class="flex size-full flex-col justify-center gap-1 px-[10%]">
                            <span class="font-display text-[clamp(8px,1.3vw,14px)] leading-tight font-bold">Siga su turno desde el celular</span>
                            <span class="text-[clamp(6px,0.85vw,10px)] text-white/75">Escanee el código de su ticket.</span>
                        </div>
                    </Transition>
                </div>
            </div>
            <div v-if="conBarra" class="overflow-hidden bg-naranja py-[1.2%] text-[#1b0d02]">
                <p :key="aviso.mensaje" class="barra w-max text-[clamp(7px,1.1vw,12px)] font-semibold whitespace-nowrap" :style="{ animationDuration: `${velocidad}s` }">
                    {{ aviso.mensaje }}
                </p>
            </div>
        </div>
        <figcaption class="text-sm text-tenue">
            Vista previa con turnos de ejemplo.
            <template v-if="activos.length > 1"> Rota {{ activos.length }} archivos; ahora: {{ actual?.nombre }}.</template>
        </figcaption>
    </figure>
</template>

<style scoped>
.barra {
    padding-left: 100%;
    animation: desplazar 60s linear infinite;
}
@keyframes desplazar {
    to {
        transform: translateX(-100%);
    }
}
.cambio-enter-active,
.cambio-leave-active {
    transition: opacity 300ms var(--ease-salida);
}
.cambio-enter-from,
.cambio-leave-to {
    opacity: 0;
}
@media (prefers-reduced-motion: reduce) {
    .barra {
        padding-left: 4%;
        animation: none;
    }
    .cambio-enter-active,
    .cambio-leave-active {
        transition: none;
    }
}
</style>
