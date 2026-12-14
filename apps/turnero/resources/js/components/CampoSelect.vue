<script setup lang="ts" generic="V extends string | number | null">
import { computed, useAttrs, useId } from 'vue';

// Lista desplegable con el mismo aspecto que CampoTexto (barra lateral, etiqueta arriba).
// Usa el <select> nativo: en celulares y tabletas abre el selector del sistema.
defineOptions({ inheritAttrs: false });

// `class` y `style` van al contenedor (ancho, columnas de la grilla); el resto, al control.
const attrs = useAttrs();
const attrsControl = computed(() => Object.fromEntries(Object.entries(attrs).filter(([clave]) => clave !== 'class' && clave !== 'style')));

const props = withDefaults(
    defineProps<{
        etiqueta: string;
        opciones: { valor: V; texto: string }[];
        error?: string;
        vacio?: string;
    }>(),
    { error: undefined, vacio: undefined },
);

const valor = defineModel<V>({ required: true });
const id = useId();
const idError = `${id}-error`;
</script>

<template>
    <div :class="attrs.class" :style="attrs.style">
        <div class="group relative">
            <span
                aria-hidden="true"
                class="absolute top-2 bottom-2 -left-0.5 w-1.5 rounded bg-linear-to-b opacity-70 transition-opacity duration-300 group-focus-within:opacity-100"
                :class="props.error ? 'from-naranja-texto to-naranja' : 'from-huv to-[#4f8fd6]'"
            ></span>
            <select
                v-bind="attrsControl"
                :id="id"
                v-model="valor"
                :aria-invalid="props.error ? 'true' : undefined"
                :aria-describedby="props.error ? idError : undefined"
                class="w-full cursor-pointer appearance-none rounded-lg border bg-white pt-6 pr-10 pb-2 pl-6 text-[15px] text-tinta shadow-superficie focus:border-transparent focus:ring-2 focus:outline-none"
                :class="props.error ? 'border-naranja-texto focus:ring-naranja/50' : 'border-transparent focus:ring-[#9dbde6]'"
            >
                <option v-if="props.vacio !== undefined" :value="null" disabled>{{ props.vacio }}</option>
                <option v-for="o in props.opciones" :key="String(o.valor)" :value="o.valor">{{ o.texto }}</option>
            </select>
            <label :for="id" class="pointer-events-none absolute top-1 left-6 text-[13px] font-semibold text-huv">{{ props.etiqueta }}</label>
            <svg aria-hidden="true" class="pointer-events-none absolute top-1/2 right-3.5 -translate-y-1/2 text-tenue" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <path d="M6 9l6 6 6-6" />
            </svg>
        </div>
        <p v-if="props.error" :id="idError" class="mt-1.5 pl-6 text-sm font-medium text-naranja-texto">{{ props.error }}</p>
    </div>
</template>
