<script setup lang="ts">
// Tarjeta del turno llamado en la TV (DESIGN.md §6). Va sobre fondo azul noche.
// Acabado "hundido": panel gris azulado con sombra interior arriba (--shadow-hundido en
// app.css; From Uiverse.io by adamgiebl - https://uiverse.io/adamgiebl/serious-penguin-95,
// MIT License, Copyright (c) adamgiebl (Adam Giebl)).
defineProps<{ codigo: string; destino: string }>();
</script>

<template>
    <div class="flex animate-aparece flex-col gap-1.5 rounded-[30px] bg-[#dfe6ef] px-9 pt-10 pb-8 text-tinta shadow-hundido">
        <span class="self-start rounded-full bg-naranja px-4 py-1.5 text-sm font-bold tracking-wider text-[#1b0d02] uppercase">Turno llamado</span>
        <span class="font-display text-8xl leading-none font-bold whitespace-nowrap text-huv tabular-nums">{{ codigo }}</span>
        <span class="font-display text-4xl font-bold">{{ destino }}</span>
    </div>
</template>
