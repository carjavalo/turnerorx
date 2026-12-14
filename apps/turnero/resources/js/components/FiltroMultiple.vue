<script setup lang="ts">
import { computed, nextTick, onUnmounted, ref, useId, watch } from 'vue';
import Icono from '@/components/Icono.vue';

// Filtro de varias opciones en un desplegable (servicios, asesores): el botón dice qué está
// elegido («Todos», «Citas», «3 elegidos»); al abrir hay un buscador y la lista con casillas.
// El panel nace desde el botón (transform-origin arriba) con scale 0.97 → 1 en 160 ms.
const props = defineProps<{ etiqueta: string; opciones: { id: number; nombre: string }[]; todos?: string }>();
const elegidos = defineModel<number[]>({ required: true });

const abierto = ref(false);
const busqueda = ref('');
const raiz = ref<HTMLElement | null>(null);
const buscador = ref<HTMLInputElement | null>(null);
const idPanel = useId();

const resumen = computed(() => {
    if (elegidos.value.length === 0) {
        return props.todos ?? 'Todos';
    }
    if (elegidos.value.length === 1) {
        return props.opciones.find((o) => o.id === elegidos.value[0])?.nombre ?? '1 elegido';
    }
    return `${elegidos.value.length} elegidos`;
});
const visibles = computed(() => {
    const q = busqueda.value.trim().toLocaleLowerCase('es');
    return q === '' ? props.opciones : props.opciones.filter((o) => o.nombre.toLocaleLowerCase('es').includes(q));
});

function alternar(id: number): void {
    elegidos.value = elegidos.value.includes(id) ? elegidos.value.filter((x) => x !== id) : [...elegidos.value, id];
}

function fuera(e: PointerEvent): void {
    if (raiz.value && !raiz.value.contains(e.target as Node)) {
        abierto.value = false;
    }
}
function tecla(e: KeyboardEvent): void {
    if (e.key === 'Escape' && abierto.value) {
        abierto.value = false;
    }
}
watch(abierto, async (v) => {
    if (v) {
        busqueda.value = '';
        document.addEventListener('pointerdown', fuera);
        document.addEventListener('keydown', tecla);
        await nextTick();
        buscador.value?.focus();
    } else {
        document.removeEventListener('pointerdown', fuera);
        document.removeEventListener('keydown', tecla);
    }
});
onUnmounted(() => {
    document.removeEventListener('pointerdown', fuera);
    document.removeEventListener('keydown', tecla);
});
</script>

<template>
    <div ref="raiz" class="relative">
        <button
            type="button"
            class="pulsable flex min-h-12 w-full items-center gap-3 rounded-lg bg-white py-1.5 pr-3 pl-4 text-left shadow-superficie transition-shadow duration-150 hover:shadow-superficie-alta"
            :class="{ 'ring-2 ring-[#9dbde6]': abierto }"
            :aria-expanded="abierto"
            :aria-controls="idPanel"
            @click="abierto = !abierto"
        >
            <span class="flex min-w-0 flex-1 flex-col leading-tight">
                <span class="text-[13px] font-semibold text-huv">{{ etiqueta }}</span>
                <span class="truncate text-[15px]" :class="elegidos.length ? 'font-semibold text-tinta' : 'text-tenue'">{{ resumen }}</span>
            </span>
            <span v-if="elegidos.length" class="rounded-full bg-huv px-2 py-0.5 text-xs font-bold text-white tabular-nums">{{ elegidos.length }}</span>
            <svg aria-hidden="true" class="shrink-0 text-tenue transition-transform duration-150" :class="{ 'rotate-180': abierto }" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <path d="M6 9l6 6 6-6" />
            </svg>
        </button>

        <div v-if="abierto" :id="idPanel" class="panel absolute top-full left-0 z-30 mt-2 flex w-[min(22rem,90vw)] flex-col overflow-hidden rounded-xl bg-white shadow-superficie-alta">
            <div class="flex items-center gap-2 border-b border-[#edf0f4] px-3 py-2">
                <Icono nombre="buscar" :tamano="18" class="text-tenue" />
                <input ref="buscador" v-model="busqueda" type="search" :placeholder="`Buscar en ${etiqueta.toLowerCase()}`" class="min-h-10 w-full bg-transparent text-[15px] outline-none" :aria-label="`Buscar en ${etiqueta.toLowerCase()}`" />
            </div>
            <ul class="flex max-h-64 flex-col overflow-y-auto p-1.5" role="listbox" aria-multiselectable="true" :aria-label="etiqueta">
                <li v-if="visibles.length === 0" class="px-3 py-4 text-center text-sm text-tenue">Nada coincide con «{{ busqueda }}».</li>
                <li v-for="o in visibles" :key="o.id">
                    <label class="flex min-h-10 cursor-pointer items-center gap-3 rounded-lg px-2.5 text-[15px] hover:bg-fondo">
                        <input type="checkbox" class="size-[18px] accent-huv" :checked="elegidos.includes(o.id)" @change="alternar(o.id)" />
                        <span class="truncate">{{ o.nombre }}</span>
                    </label>
                </li>
            </ul>
            <div class="flex items-center justify-between gap-2 border-t border-[#edf0f4] px-3 py-2 text-sm">
                <span class="text-tenue tabular-nums">{{ elegidos.length === 0 ? 'Sin filtro' : `${elegidos.length} de ${opciones.length}` }}</span>
                <span class="flex gap-1">
                    <button v-if="elegidos.length" type="button" class="pulsable rounded-md px-2.5 py-1.5 font-semibold text-tenue hover:bg-fondo hover:text-tinta" @click="elegidos = []">Quitar</button>
                    <button type="button" class="pulsable rounded-md px-2.5 py-1.5 font-semibold text-huv hover:bg-huv-suave" @click="abierto = false">Listo</button>
                </span>
            </div>
        </div>
    </div>
</template>

<style scoped>
.panel {
    transform-origin: top left;
    animation: panel-entra 160ms var(--ease-salida) both;
}
@keyframes panel-entra {
    from {
        opacity: 0;
        transform: scale(0.97) translateY(-4px);
    }
}
@media (prefers-reduced-motion: reduce) {
    .panel {
        animation: none;
    }
}
</style>
