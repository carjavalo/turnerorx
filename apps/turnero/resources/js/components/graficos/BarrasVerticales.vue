<script setup lang="ts">
import { computed, ref } from 'vue';

// Barras verticales de una sola serie (magnitud en el tiempo: por día, por hora). Un solo
// tono HUV, sin leyenda; la cifra aparece al pasar el puntero o enfocar la barra, y una
// tabla oculta la da a los lectores de pantalla.
const props = withDefaults(
    defineProps<{
        titulo: string;
        datos: { etiqueta: string; valor: number; detalle?: string }[];
        unidad?: string;
        alto?: number;
        // Cada cuántas barras se escribe la etiqueta del eje (para rangos largos).
        cadaEtiqueta?: number;
    }>(),
    { unidad: 'turnos', alto: 180, cadaEtiqueta: 0 },
);

const maximo = computed(() => Math.max(1, ...props.datos.map((d) => d.valor)));
const salto = computed(() => props.cadaEtiqueta || Math.max(1, Math.ceil(props.datos.length / 12)));
const activa = ref<number | null>(null);
// El aviso se alinea hacia dentro para no salirse por los bordes.
function lado(i: number): string {
    const n = props.datos.length;
    if (i < n / 3) {
        return 'left-0';
    }
    return i >= (n * 2) / 3 ? 'right-0' : 'left-1/2 -translate-x-1/2';
}
const vacio = computed(() => props.datos.every((d) => d.valor === 0));
</script>

<template>
    <figure class="flex flex-col gap-2">
        <figcaption class="sr-only">{{ titulo }}</figcaption>
        <div v-if="vacio" class="grid place-items-center rounded-xl bg-[#f6f8fa] text-[15px] text-tenue" :style="{ height: `${alto}px` }">Sin turnos en este periodo</div>
        <div v-else class="relative" aria-hidden="true">
            <span class="absolute -top-1 left-0 text-xs text-tenue tabular-nums">{{ maximo }}</span>
            <div class="flex items-end gap-0.5 border-b border-[#c7d0db] pt-4" :style="{ height: `${alto}px` }">
                <div
                    v-for="(d, i) in datos"
                    :key="d.etiqueta"
                    class="group relative flex h-full flex-1 cursor-default items-end justify-center"
                    @mouseenter="activa = i"
                    @mouseleave="activa = null"
                >
                    <div
                        class="w-full max-w-10 rounded-t-[4px] transition-colors"
                        :class="activa === i ? 'bg-huv-oscuro' : 'bg-huv'"
                        :style="{ height: d.valor === 0 ? '0' : `max(2px, ${(d.valor / maximo) * 100}%)` }"
                    ></div>
                    <div
                        v-if="activa === i"
                        class="pointer-events-none absolute bottom-full z-10 mb-1 rounded-lg bg-[#1d2939] px-3 py-1.5 text-sm whitespace-nowrap text-white shadow-lg"
                        :class="lado(i)"
                    >
                        <strong class="tabular-nums">{{ d.valor }}</strong> {{ unidad }} · {{ d.detalle ?? d.etiqueta }}
                    </div>
                </div>
            </div>
            <div class="flex gap-0.5 pt-1.5">
                <span v-for="(d, i) in datos" :key="d.etiqueta" class="flex-1 text-center text-xs text-tenue tabular-nums">
                    {{ i % salto === 0 ? d.etiqueta : '' }}
                </span>
            </div>
        </div>
        <table class="sr-only">
            <caption>{{ titulo }}</caption>
            <tbody>
                <tr v-for="d in datos" :key="d.etiqueta">
                    <th scope="row">{{ d.detalle ?? d.etiqueta }}</th>
                    <td>{{ d.valor }} {{ unidad }}</td>
                </tr>
            </tbody>
        </table>
    </figure>
</template>
