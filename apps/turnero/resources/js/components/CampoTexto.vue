<!--
From Uiverse.io by Mubashir222 - https://uiverse.io/Mubashir222/helpless-goose-16
MIT License, Copyright (c) Mubashir222 (Mubashir Iftikhar)

Adaptado a Vue 3 + Tailwind v4 con la paleta HUV: misma etiqueta flotante, barra lateral
y transiciones del original; se agregan v-model, mensaje de error y aria.
-->
<script setup lang="ts">
import { useId } from 'vue';

const props = withDefaults(
    defineProps<{
        etiqueta: string;
        tipo?: 'text' | 'password' | 'search' | 'email' | 'tel';
        error?: string;
        autocompletar?: string;
    }>(),
    { tipo: 'text', error: undefined, autocompletar: undefined },
);

const valor = defineModel<string>({ default: '' });
const id = useId();
const idError = `${id}-error`;
</script>

<template>
    <div class="group relative">
        <span
            aria-hidden="true"
            class="absolute top-2 bottom-2 -left-0.5 w-1.5 rounded bg-linear-to-b opacity-70 transition-opacity duration-300 group-focus-within:opacity-100"
            :class="props.error ? 'from-naranja-texto to-naranja' : 'from-huv to-[#4f8fd6]'"
        ></span>
        <input
            :id="id"
            v-model="valor"
            :type="props.tipo"
            :autocomplete="props.autocompletar"
            :aria-invalid="props.error ? 'true' : undefined"
            :aria-describedby="props.error ? idError : undefined"
            placeholder=" "
            class="peer w-full rounded-lg border bg-white pt-6 pr-4 pb-2 pl-6 text-[15px] text-tinta shadow-md transition-all delay-200 duration-300 placeholder:text-transparent focus:border-transparent focus:ring-2 focus:outline-none"
            :class="props.error ? 'border-naranja-texto focus:ring-naranja/50' : 'border-borde focus:ring-[#9dbde6]'"
        />
        <label
            :for="id"
            class="absolute top-1 left-6 cursor-text text-[13px] font-semibold text-huv transition-all duration-200 ease-in-out peer-placeholder-shown:top-3.5 peer-placeholder-shown:text-base peer-placeholder-shown:font-normal peer-placeholder-shown:text-tenue peer-focus:top-1 peer-focus:text-[13px] peer-focus:font-semibold peer-focus:text-huv"
        >
            {{ props.etiqueta }}
        </label>
        <p v-if="props.error" :id="idError" class="mt-1.5 pl-6 text-sm font-medium text-naranja-texto">{{ props.error }}</p>
    </div>
</template>
