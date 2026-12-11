<script setup lang="ts">
// Tarjeta del turno llamado en la TV (DESIGN.md §6). Va sobre fondo azul noche.
// Acabado "hundido": panel gris azulado con sombra interior arriba (--shadow-hundido en
// app.css; From Uiverse.io by adamgiebl - https://uiverse.io/adamgiebl/serious-penguin-95,
// MIT License, Copyright (c) adamgiebl (Adam Giebl)).
// `tv`: tamaño para la pantalla de 1920×1080, legible desde el fondo de la sala.
withDefaults(defineProps<{ codigo: string; destino: string; tv?: boolean }>(), { tv: false });
</script>

<template>
    <div
        class="flex animate-aparece flex-col rounded-[30px] bg-[#dfe6ef] text-tinta shadow-hundido"
        :class="tv ? 'gap-4 rounded-[44px] px-16 pt-14 pb-12' : 'gap-1.5 px-9 pt-10 pb-8'"
    >
        <span class="self-start rounded-full bg-naranja font-bold tracking-wider text-[#1b0d02] uppercase" :class="tv ? 'px-6 py-2 text-2xl' : 'px-4 py-1.5 text-sm'">
            Turno llamado
        </span>
        <span class="font-display leading-none font-bold whitespace-nowrap text-huv tabular-nums" :class="tv ? 'text-[210px]' : 'text-8xl'">{{ codigo }}</span>
        <span class="font-display font-bold" :class="tv ? 'text-7xl' : 'text-4xl'">{{ destino }}</span>
    </div>
</template>
