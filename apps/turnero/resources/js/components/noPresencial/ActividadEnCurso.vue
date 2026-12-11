<script setup lang="ts">
import Boton from '@/components/Boton.vue';
import Cronometro from '@/components/noPresencial/Cronometro.vue';
import { hora } from '@/lib/tiempo';
import type { SesionNoPresencial } from '@/types/noPresencial';

// Aviso de «fuera de la ventanilla» (F4-N01): en el canal no presencial y en la estación.
defineProps<{ sesion: SesionNoPresencial; enviando: boolean }>();
defineEmits<{ finalizar: [] }>();
</script>

<template>
    <section class="flex flex-wrap items-center justify-between gap-6 rounded-2xl border-2 border-pausa bg-pausa-suave p-6 sm:p-7" aria-live="polite">
        <div class="flex min-w-0 flex-col gap-1">
            <p class="text-sm font-bold tracking-widest text-pausa uppercase">Fuera de la ventanilla · no recibe turnos</p>
            <p class="text-xl font-semibold break-words">{{ sesion.actividad }}</p>
            <p class="text-[15px] text-tenue">Desde las {{ hora(sesion.inicio) }}</p>
        </div>
        <div class="flex flex-wrap items-center gap-5">
            <span class="font-display text-5xl font-bold text-pausa"><Cronometro :desde="sesion.inicio" /></span>
            <Boton variante="exito" tamano="lg" :cargando="enviando" @click="$emit('finalizar')">Volver a la ventanilla</Boton>
        </div>
    </section>
</template>
