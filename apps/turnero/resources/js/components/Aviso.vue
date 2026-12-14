<script setup lang="ts">
import Icono from '@/components/Icono.vue';

// Mensaje informativo o de error en línea. role="status" lo anuncia el lector de pantalla.
withDefaults(defineProps<{ tono?: 'info' | 'error' }>(), { tono: 'info' });
</script>

<template>
    <div
        role="status"
        class="flex animate-entra items-start gap-3 rounded-xl px-4 py-3 text-[15px] leading-snug"
        :class="tono === 'error' ? 'bg-naranja-suave text-naranja-tinta' : 'bg-huv-suave text-huv-oscuro'"
    >
        <Icono nombre="alerta" :tamano="20" class="mt-px" />
        <p class="m-0"><slot /></p>
    </div>
</template>
