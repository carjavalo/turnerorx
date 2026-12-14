<script setup lang="ts">
import Boton from '@/components/Boton.vue';
import Modal from '@/components/Modal.vue';

// Pregunta al salir de una pantalla con cambios sin guardar (useCambiosSinGuardar).
// «Guardar» envía el formulario `formulario` y se queda en la pantalla.
const props = defineProps<{ formulario?: string }>();
const abierto = defineModel<boolean>({ required: true });
const emit = defineEmits<{ descartar: []; seguir: [] }>();

function guardar(): void {
    const form = props.formulario ? document.getElementById(props.formulario) : null;
    emit('seguir');
    if (form instanceof HTMLFormElement) {
        form.requestSubmit();
    }
}
</script>

<template>
    <Modal :model-value="abierto" titulo="¿Guardar lo que escribió?" descripcion="Hay cambios en esta pantalla que todavía no se guardan. Si sale sin guardar, se pierden." @update:model-value="(v) => !v && emit('seguir')">
        <template #acciones>
            <Boton variante="fantasma" @click="emit('seguir')">Seguir editando</Boton>
            <Boton variante="peligro" @click="emit('descartar')">Descartar y salir</Boton>
            <Boton v-if="formulario" @click="guardar">Guardar</Boton>
        </template>
    </Modal>
</template>
