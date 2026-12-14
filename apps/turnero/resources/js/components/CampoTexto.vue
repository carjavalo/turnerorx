<!--
From Uiverse.io by Mubashir222 - https://uiverse.io/Mubashir222/helpless-goose-16
MIT License, Copyright (c) Mubashir222 (Mubashir Iftikhar)

Adaptado a Vue 3 + Tailwind v4 con la paleta HUV: misma etiqueta flotante, barra lateral
y transiciones del original; se agregan v-model, mensaje de error, aria y botón para
mostrar la contraseña. Los atributos extra (required, autofocus...) van al <input>.
-->
<script setup lang="ts">
import { computed, ref, useAttrs, useId } from 'vue';
import Icono from '@/components/Icono.vue';

defineOptions({ inheritAttrs: false });

// `class` y `style` van al contenedor (ancho, columnas de la grilla); el resto, al control.
const attrs = useAttrs();
const attrsControl = computed(() => Object.fromEntries(Object.entries(attrs).filter(([clave]) => clave !== 'class' && clave !== 'style')));

const props = withDefaults(
    defineProps<{
        etiqueta: string;
        tipo?: 'text' | 'password' | 'search' | 'email' | 'tel' | 'number' | 'date';
        error?: string;
        autocompletar?: string;
    }>(),
    { tipo: 'text', error: undefined, autocompletar: undefined },
);

const valor = defineModel<string>({ default: '' });
const id = useId();
const idError = `${id}-error`;
const visible = ref(false);
const esClave = computed(() => props.tipo === 'password');
const tipoReal = computed(() => (esClave.value && visible.value ? 'text' : props.tipo));
</script>

<template>
    <div :class="attrs.class" :style="attrs.style">
        <div class="group relative">
            <span
                aria-hidden="true"
                class="absolute top-2 bottom-2 -left-0.5 w-1.5 rounded bg-linear-to-b opacity-70 transition-opacity duration-300 group-focus-within:opacity-100"
                :class="props.error ? 'from-naranja-texto to-naranja' : 'from-huv to-[#4f8fd6]'"
            ></span>
            <input
                v-bind="attrsControl"
                :id="id"
                v-model="valor"
                :type="tipoReal"
                :autocomplete="props.autocompletar"
                :aria-invalid="props.error ? 'true' : undefined"
                :aria-describedby="props.error ? idError : undefined"
                placeholder=" "
                class="peer w-full rounded-lg border bg-white pt-6 pb-2 pl-6 text-[15px] text-tinta shadow-superficie transition-[box-shadow,border-color] duration-150 placeholder:text-transparent focus:border-transparent focus:ring-2 focus:outline-none"
                :class="[
                    props.error ? 'border-naranja-texto focus:ring-naranja/50' : 'border-transparent focus:ring-[#9dbde6]',
                    esClave ? 'pr-14' : 'pr-4',
                ]"
            />
            <label
                :for="id"
                class="absolute top-1 left-6 cursor-text text-[13px] font-semibold text-huv transition-all duration-150 ease-(--ease-salida) peer-placeholder-shown:top-3.5 peer-placeholder-shown:text-base peer-placeholder-shown:font-normal peer-placeholder-shown:text-tenue peer-focus:top-1 peer-focus:text-[13px] peer-focus:font-semibold peer-focus:text-huv"
            >
                {{ props.etiqueta }}
            </label>
            <button
                v-if="esClave"
                type="button"
                class="pulsable absolute top-1/2 right-2 flex size-11 -translate-y-1/2 items-center justify-center rounded-lg text-tenue hover:text-huv"
                :aria-label="visible ? 'Ocultar contraseña' : 'Mostrar contraseña'"
                :aria-pressed="visible"
                @click="visible = !visible"
            >
                <Icono :nombre="visible ? 'ojo-tachado' : 'ojo'" />
            </button>
        </div>
        <p v-if="props.error" :id="idError" class="mt-1.5 pl-6 text-sm font-medium text-naranja-texto">{{ props.error }}</p>
    </div>
</template>
