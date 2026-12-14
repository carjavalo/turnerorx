<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref } from 'vue';
import { duracion } from '@/lib/tiempo';

// Tiempo transcurrido desde `desde`, actualizado cada segundo.
const props = defineProps<{ desde: string }>();
const ahora = ref(Date.now());
let reloj: number | undefined;

onMounted(() => (reloj = window.setInterval(() => (ahora.value = Date.now()), 1000)));
onBeforeUnmount(() => window.clearInterval(reloj));
</script>

<template>
    <span class="tabular-nums">{{ duracion(Math.max(0, Math.floor((ahora - new Date(props.desde).getTime()) / 1000))) }}</span>
</template>
