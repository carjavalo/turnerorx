<script setup lang="ts">
import Boton from '@/components/Boton.vue';
import Cronometro from '@/components/noPresencial/Cronometro.vue';
import { duracionEnPalabras, hora } from '@/lib/tiempo';
import type { SesionNoPresencial } from '@/types/noPresencial';

// Aviso de «fuera de la ventanilla» (F4-N01): en el canal no presencial y en la estación.
// Si es un correo, dice cuándo llegó a la bandeja, cuánto esperó antes de que lo tomara y
// cuánto lleva desde que llegó (lo que se mide como «llegada a atendido»).
defineProps<{ sesion: SesionNoPresencial; enviando: boolean }>();
defineEmits<{ finalizar: [] }>();
</script>

<template>
    <section class="flex flex-wrap items-center justify-between gap-6 rounded-2xl border-2 border-pausa bg-pausa-suave p-6 sm:p-7" aria-live="polite">
        <div class="flex min-w-0 flex-col gap-1">
            <p class="text-sm font-bold tracking-widest text-pausa uppercase">Fuera de la ventanilla · no recibe turnos</p>
            <p class="text-xl font-semibold break-words">{{ sesion.actividad }}</p>
            <p class="text-[15px] text-tenue">Desde las {{ hora(sesion.inicio) }}</p>
            <p v-if="sesion.correo?.recibido" class="mt-1 flex flex-wrap gap-x-4 gap-y-1 text-[15px]">
                <span>Llegó a la bandeja a las <strong class="tabular-nums">{{ hora(sesion.correo.recibido) }}</strong></span>
                <span>Esperó <strong class="tabular-nums">{{ duracionEnPalabras(sesion.correo.espera) }}</strong> antes de que lo tomara</span>
                <span>Desde que llegó: <strong><Cronometro :desde="sesion.correo.recibido" /></strong></span>
            </p>
        </div>
        <div class="flex flex-wrap items-center gap-5">
            <span class="font-display text-5xl font-bold text-pausa"><Cronometro :desde="sesion.inicio" /></span>
            <Boton variante="exito" tamano="lg" :cargando="enviando" @click="$emit('finalizar')">Volver a la ventanilla</Boton>
        </div>
    </section>
</template>
