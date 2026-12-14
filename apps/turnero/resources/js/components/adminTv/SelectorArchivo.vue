<script setup lang="ts">
import { ref, useId } from 'vue';
import Boton from '@/components/Boton.vue';

// Zona para elegir un archivo: se hace clic o se suelta el archivo encima. Muestra el
// nombre y el tamaño de lo elegido. Usa el <input type="file"> nativo (accesible con teclado).
const props = withDefaults(defineProps<{ etiqueta: string; aceptar: string; ayuda?: string; error?: string; archivo: File | null }>(), {
    ayuda: undefined,
    error: undefined,
});
const emit = defineEmits<{ elegir: [archivo: File | null] }>();

const id = useId();
const entrada = ref<HTMLInputElement | null>(null);
const encima = ref(false);

function alCambiar(evento: Event): void {
    emit('elegir', (evento.target as HTMLInputElement).files?.[0] ?? null);
}
function alSoltar(evento: DragEvent): void {
    encima.value = false;
    const archivo = evento.dataTransfer?.files?.[0] ?? null;
    if (archivo) {
        emit('elegir', archivo);
    }
}
function limpiar(): void {
    if (entrada.value) {
        entrada.value.value = '';
    }
    emit('elegir', null);
}
defineExpose({ limpiar });

const tamano = (bytes: number): string => (bytes >= 1048576 ? `${(bytes / 1048576).toFixed(1)} MB` : `${Math.max(1, Math.round(bytes / 1024))} KB`);
</script>

<template>
    <div class="flex flex-col gap-1.5">
        <label
            :for="id"
            class="flex min-h-24 cursor-pointer flex-col items-center justify-center gap-1 rounded-xl border-2 border-dashed px-4 py-4 text-center transition-colors duration-150 focus-within:ring-2 focus-within:ring-[#9dbde6]"
            :class="[
                encima ? 'border-huv bg-huv-suave' : props.error ? 'border-naranja-texto bg-naranja-suave/40' : 'border-[#c7d0db] bg-white hover:border-huv/60 hover:bg-huv-suave/40',
            ]"
            @dragover.prevent="encima = true"
            @dragleave="encima = false"
            @drop.prevent="alSoltar"
        >
            <input :id="id" ref="entrada" type="file" :accept="aceptar" class="sr-only" :aria-invalid="props.error ? 'true' : undefined" @change="alCambiar" />
            <template v-if="archivo">
                <span class="max-w-full truncate text-[15px] font-semibold text-tinta">{{ archivo.name }}</span>
                <span class="text-sm text-tenue tabular-nums">{{ tamano(archivo.size) }} · clic para cambiarlo</span>
            </template>
            <template v-else>
                <span class="text-[15px] font-semibold text-huv">{{ etiqueta }}</span>
                <span class="text-sm text-tenue">Haga clic o suelte el archivo aquí{{ ayuda ? ` · ${ayuda}` : '' }}</span>
            </template>
        </label>
        <div v-if="archivo" class="flex justify-end">
            <Boton variante="fantasma" tamano="sm" @click="limpiar">Quitar archivo</Boton>
        </div>
        <p v-if="props.error" class="pl-1 text-sm font-medium text-naranja-texto">{{ props.error }}</p>
    </div>
</template>
