<script setup lang="ts">
import { computed, onUnmounted, ref, watch } from 'vue';
import type { ArchivoTv } from '@/types/tv';

// Multimedia de la TV (F4-D04): las imágenes duran lo configurado y los videos hasta que
// terminan (sin sonido, para no tapar la voz de los llamados). Un archivo que no carga se
// salta. Si la lista cambia, sigue con el archivo actual si todavía está.
const props = defineProps<{ archivos: ArchivoTv[] }>();

const indice = ref(0);
let temporizador: ReturnType<typeof setTimeout> | undefined;

const actual = computed<ArchivoTv | undefined>(() => props.archivos[indice.value % Math.max(props.archivos.length, 1)]);

function siguiente(): void {
    clearTimeout(temporizador);
    indice.value = props.archivos.length === 0 ? 0 : (indice.value + 1) % props.archivos.length;
}

function programar(): void {
    clearTimeout(temporizador);
    const archivo = actual.value;
    if (archivo?.tipo === 'imagen' && props.archivos.length > 1) {
        temporizador = setTimeout(siguiente, archivo.duracion * 1000);
    }
}

watch(
    () => props.archivos.map((a) => a.id).join(','),
    (_, antes) => {
        const id = antes === undefined ? undefined : actual.value?.id;
        const posicion = props.archivos.findIndex((a) => a.id === id);
        indice.value = posicion >= 0 ? posicion : 0;
        programar();
    },
    { immediate: true },
);
watch(actual, programar);
onUnmounted(() => clearTimeout(temporizador));
</script>

<template>
    <div class="relative size-full overflow-hidden rounded-[44px] bg-black/30">
        <Transition enter-active-class="transition-opacity duration-700" enter-from-class="opacity-0" leave-active-class="transition-opacity duration-700 absolute inset-0" leave-to-class="opacity-0">
            <img v-if="actual?.tipo === 'imagen'" :key="`i${actual.id}`" :src="actual.url" :alt="actual.nombre" class="size-full object-cover" @error="siguiente" />
            <video
                v-else-if="actual?.tipo === 'video'"
                :key="`v${actual.id}`"
                :src="actual.url"
                class="size-full object-cover"
                autoplay
                muted
                playsinline
                :loop="archivos.length === 1"
                @ended="siguiente"
                @error="siguiente"
            ></video>
        </Transition>
    </div>
</template>
