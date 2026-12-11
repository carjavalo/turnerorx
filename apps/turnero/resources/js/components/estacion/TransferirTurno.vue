<script setup lang="ts">
import { ref, watch } from 'vue';
import Boton from '@/components/Boton.vue';
import CampoSelect from '@/components/CampoSelect.vue';
import Modal from '@/components/Modal.vue';
import type { DestinoTransferencia } from '@/types/estacion';

// Transferir el turno en curso a otro servicio (F4-Q11, sedes con `transfer`, como UBA).
// Conserva su código; el asesor elige si queda de primero o al final de esa cola.
const abierto = defineModel<boolean>({ required: true });
const props = defineProps<{ codigo: string; destinos: DestinoTransferencia[]; servicioActual: string; enviando: boolean }>();
const emit = defineEmits<{ transferir: [servicioId: number, posicion: 'primero' | 'ultimo'] }>();

const destino = ref<number | ''>('');
const posicion = ref<'primero' | 'ultimo'>('ultimo');
watch(abierto, (si) => {
    if (si) {
        destino.value = '';
        posicion.value = 'ultimo';
    }
});

const opciones = () => props.destinos.filter((d) => d.nombre !== props.servicioActual).map((d) => ({ valor: d.id, texto: d.nombre }));

function confirmar(): void {
    if (destino.value !== '') {
        emit('transferir', destino.value, posicion.value);
    }
}
</script>

<template>
    <Modal v-model="abierto" :titulo="`Transferir ${codigo}`" descripcion="El paciente conserva su turno y pasa a la cola del servicio que elija.">
        <form id="form-transferir" class="flex flex-col gap-5" @submit.prevent="confirmar">
            <CampoSelect v-model="destino" etiqueta="Servicio de destino" :opciones="opciones()" vacio="Elija un servicio" />
            <fieldset class="flex flex-col gap-2">
                <legend class="pb-2 text-sm font-semibold">Lugar en la cola</legend>
                <div class="grid gap-3 sm:grid-cols-2">
                    <Boton :variante="posicion === 'primero' ? 'primario' : 'suave'" ancho :aria-pressed="posicion === 'primero'" @click="posicion = 'primero'">
                        De primero
                    </Boton>
                    <Boton :variante="posicion === 'ultimo' ? 'primario' : 'suave'" ancho :aria-pressed="posicion === 'ultimo'" @click="posicion = 'ultimo'">
                        Al final
                    </Boton>
                </div>
            </fieldset>
        </form>
        <template #acciones>
            <Boton variante="fantasma" @click="abierto = false">Cancelar</Boton>
            <Boton tipo="submit" form="form-transferir" :cargando="enviando" :deshabilitado="destino === ''">Transferir</Boton>
        </template>
    </Modal>
</template>
