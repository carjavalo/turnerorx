<script setup lang="ts">
import Boton from '@/components/Boton.vue';
import Modal from '@/components/Modal.vue';

// Diálogo para confirmar una eliminación: dice qué se borra y que no se puede deshacer.
const abierto = defineModel<boolean>({ required: true });
defineProps<{ nombre: string; detalle?: string; enviando?: boolean }>();
defineEmits<{ confirmar: [] }>();
</script>

<template>
    <Modal v-model="abierto" :titulo="`¿Eliminar ${nombre}?`" :descripcion="detalle ?? 'Esta acción no se puede deshacer.'">
        <template #acciones>
            <Boton variante="fantasma" @click="abierto = false">Cancelar</Boton>
            <Boton variante="peligro" :cargando="enviando" @click="$emit('confirmar')">Eliminar</Boton>
        </template>
    </Modal>
</template>
