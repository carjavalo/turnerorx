<!--
Mismo aspecto que CampoTexto (From Uiverse.io by Mubashir222 - https://uiverse.io/Mubashir222/helpless-goose-16,
MIT License, Copyright (c) Mubashir222 (Mubashir Iftikhar)), para texto largo: barra lateral,
etiqueta arriba y sombra de superficie. Así un formulario con campos cortos y largos queda parejo.
-->
<script setup lang="ts">
import { computed, useAttrs, useId } from 'vue';

defineOptions({ inheritAttrs: false });

// `class` y `style` van al contenedor (ancho, columnas de la grilla); el resto, al <textarea>.
const attrs = useAttrs();
const attrsControl = computed(() => Object.fromEntries(Object.entries(attrs).filter(([clave]) => clave !== 'class' && clave !== 'style')));

const props = withDefaults(defineProps<{ etiqueta: string; error?: string; ayuda?: string; filas?: number }>(), {
    error: undefined,
    ayuda: undefined,
    filas: 4,
});

const valor = defineModel<string>({ default: '' });
const id = useId();
const idError = `${id}-error`;
const idAyuda = `${id}-ayuda`;
const describe = computed(() => [props.error ? idError : '', props.ayuda ? idAyuda : ''].filter(Boolean).join(' ') || undefined);
</script>

<template>
    <div :class="attrs.class" :style="attrs.style">
        <div class="group relative">
            <span
                aria-hidden="true"
                class="absolute top-2 bottom-2 -left-0.5 w-1.5 rounded bg-linear-to-b opacity-70 transition-opacity duration-300 group-focus-within:opacity-100"
                :class="props.error ? 'from-naranja-texto to-naranja' : 'from-huv to-[#4f8fd6]'"
            ></span>
            <textarea
                v-bind="attrsControl"
                :id="id"
                v-model="valor"
                :rows="props.filas"
                :aria-invalid="props.error ? 'true' : undefined"
                :aria-describedby="describe"
                class="block w-full resize-y rounded-lg border bg-white pt-7 pr-4 pb-2.5 pl-6 text-[15px] leading-relaxed text-tinta shadow-superficie transition-[box-shadow,border-color] duration-150 placeholder:text-tenue/70 focus:border-transparent focus:ring-2 focus:outline-none"
                :class="props.error ? 'border-naranja-texto focus:ring-naranja/50' : 'border-transparent focus:ring-[#9dbde6]'"
            ></textarea>
            <label :for="id" class="pointer-events-none absolute top-1.5 left-6 text-[13px] font-semibold text-huv">{{ props.etiqueta }}</label>
        </div>
        <p v-if="props.ayuda && !props.error" :id="idAyuda" class="mt-1.5 pl-6 text-sm text-tenue">{{ props.ayuda }}</p>
        <p v-if="props.error" :id="idError" class="mt-1.5 pl-6 text-sm font-medium text-naranja-texto">{{ props.error }}</p>
    </div>
</template>
