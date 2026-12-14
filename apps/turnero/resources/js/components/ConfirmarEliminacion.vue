<script setup lang="ts">
import Boton from '@/components/Boton.vue';
import Modal from '@/components/Modal.vue';

// Diálogo para confirmar una eliminación: dice qué se elimina y que queda en la Papelera (ADR-13).
const abierto = defineModel<boolean>({ required: true });
defineProps<{ nombre: string; detalle?: string; enviando?: boolean }>();
defineEmits<{ confirmar: [] }>();
</script>

<template>
    <Modal v-model="abierto" :titulo="`¿Eliminar ${nombre}?`" :descripcion="detalle ?? 'Queda en la Papelera, desde donde se puede restaurar.'">
        <template #acciones>
            <Boton variante="fantasma" @click="abierto = false">Cancelar</Boton>
            <Boton variante="peligro" :cargando="enviando" @click="$emit('confirmar')">Eliminar</Boton>
        </template>
    </Modal>
</template>
