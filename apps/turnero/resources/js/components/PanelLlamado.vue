<script setup lang="ts">
// Tarjeta del turno llamado en la TV (DESIGN.md §6). Va sobre fondo azul noche.
// `acabado` permite comparar sombras mientras se decide el definitivo:
//  - incrustado: marco con sombra exterior y panel claro hundido (aprobado en el lienzo).
//  - elevado: panel claro que flota con relieve neumórfico (Uiverse.io by Yaseen549, MIT).
//  - relieve: panel del mismo azul que el fondo, neumorfismo clásico; texto en blanco.
//  - hundido: panel gris azulado con sombra interior arriba (Uiverse.io by adamgiebl, MIT;
//    ver --shadow-hundido en app.css).
export type Acabado = 'incrustado' | 'elevado' | 'relieve' | 'hundido';

withDefaults(defineProps<{ codigo: string; destino: string; acabado?: Acabado }>(), { acabado: 'incrustado' });
</script>

<template>
    <div v-if="acabado === 'incrustado'" class="rounded-[36px] bg-noche p-2.5 shadow-marco">
        <div class="flex animate-aparece flex-col gap-1.5 rounded-[28px] bg-[#eef2f7] px-9 py-7 text-tinta shadow-incrustado">
            <span class="self-start rounded-full bg-naranja px-4 py-1.5 text-sm font-bold tracking-wider text-[#1b0d02] uppercase">Turno llamado</span>
            <span class="font-display text-8xl leading-none font-bold whitespace-nowrap text-huv tabular-nums">{{ codigo }}</span>
            <span class="font-display text-4xl font-bold">{{ destino }}</span>
        </div>
    </div>

    <div v-else-if="acabado === 'hundido'" class="flex animate-aparece flex-col gap-1.5 rounded-[30px] bg-[#dfe6ef] px-9 pt-10 pb-8 text-tinta shadow-hundido">
        <span class="self-start rounded-full bg-naranja px-4 py-1.5 text-sm font-bold tracking-wider text-[#1b0d02] uppercase">Turno llamado</span>
        <span class="font-display text-8xl leading-none font-bold whitespace-nowrap text-huv tabular-nums">{{ codigo }}</span>
        <span class="font-display text-4xl font-bold">{{ destino }}</span>
    </div>

    <div
        v-else
        class="flex animate-aparece flex-col gap-1.5 rounded-[30px] px-9 py-8"
        :class="acabado === 'elevado' ? 'bg-white text-tinta shadow-elevado' : 'bg-noche text-white shadow-elevado'"
    >
        <span class="self-start rounded-full bg-naranja px-4 py-1.5 text-sm font-bold tracking-wider text-[#1b0d02] uppercase">Turno llamado</span>
        <span class="font-display text-8xl leading-none font-bold whitespace-nowrap tabular-nums" :class="acabado === 'elevado' ? 'text-huv' : 'text-white'">{{ codigo }}</span>
        <span class="font-display text-4xl font-bold">{{ destino }}</span>
    </div>
</template>
