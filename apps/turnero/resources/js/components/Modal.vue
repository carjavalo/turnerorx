<script setup lang="ts">
import { nextTick, onUnmounted, ref, useId, watch } from 'vue';
import Boton from '@/components/Boton.vue';
import Icono from '@/components/Icono.vue';

// Modal sobre <dialog> nativo: el navegador atrapa el foco, cierra con Esc y lo anuncia
// como diálogo. Entra con scale(0.96) → 1 en 220 ms y sale más rápido (DESIGN.md §5).
//
// Cambios sin guardar (DESIGN.md §9): con `sucio`, cerrar por la X, Esc, el fondo o el
// `cerrar` que recibe el slot de acciones no cierra de una vez: pregunta si guardar, descartar
// o seguir editando. «Guardar» envía el formulario `formulario` (su id) o llama a `guardar`
// cuando no hay <form>. Cerrar desde el
// código (abierto = false tras guardar) no pregunta. Mientras esté sucio y abierto, el
// navegador también avisa si se recarga o se cierra la pestaña.
const abierto = defineModel<boolean>({ required: true });
// ancho: md (32rem) para confirmaciones, lg (42rem) para formularios de dos columnas.
const props = withDefaults(defineProps<{ titulo: string; descripcion?: string; ancho?: 'md' | 'lg'; sucio?: boolean; formulario?: string; guardar?: () => void }>(), {
    descripcion: undefined,
    ancho: 'md',
    sucio: false,
    formulario: undefined,
    guardar: undefined,
});
const emit = defineEmits<{ descartar: [] }>();

const dialogo = ref<HTMLDialogElement | null>(null);
const saliendo = ref(false);
const idTitulo = useId();
const idDescripcion = useId();
const preguntando = ref(false);

watch(
    abierto,
    async (valor) => {
        await nextTick();
        const el = dialogo.value;
        if (!el) {
            return;
        }
        if (valor && !el.open) {
            saliendo.value = false;
            preguntando.value = false;
            el.showModal();
        } else if (!valor && el.open) {
            saliendo.value = true;
            setTimeout(() => {
                el.close();
                saliendo.value = false;
            }, 140);
        }
    },
    { immediate: true },
);

function cerrar(): void {
    if (props.sucio && !preguntando.value) {
        preguntando.value = true;
        return;
    }
    abierto.value = false;
}

function descartar(): void {
    preguntando.value = false;
    abierto.value = false;
    emit('descartar');
}

function guardarCambios(): void {
    preguntando.value = false;
    if (props.guardar) {
        props.guardar();
        return;
    }
    const form = props.formulario ? document.getElementById(props.formulario) : null;
    if (form instanceof HTMLFormElement) {
        form.requestSubmit();
    }
}

function alSalir(evento: BeforeUnloadEvent): void {
    if (abierto.value && props.sucio) {
        evento.preventDefault();
    }
}
window.addEventListener('beforeunload', alSalir);
onUnmounted(() => window.removeEventListener('beforeunload', alSalir));

// Clic en el fondo (fuera de la caja) cierra.
function alHacerClic(evento: MouseEvent): void {
    if (evento.target === dialogo.value) {
        cerrar();
    }
}
</script>

<template>
    <dialog
        ref="dialogo"
        :aria-labelledby="idTitulo"
        :aria-describedby="descripcion ? idDescripcion : undefined"
        :class="[{ 'modal-saliendo': saliendo }, ancho === 'lg' ? 'w-[min(94vw,42rem)]' : 'w-[min(92vw,32rem)]']"
        class="modal relative m-auto overflow-hidden rounded-2xl bg-white p-0 text-tinta shadow-2xl backdrop:bg-tinta/45"
        @cancel.prevent="cerrar"
        @click="alHacerClic"
    >
        <div class="flex max-h-[calc(100dvh-4rem)] flex-col gap-5 overflow-y-auto p-7">
            <header class="flex items-start justify-between gap-4">
                <div class="flex flex-col gap-1">
                    <h2 :id="idTitulo" class="text-xl font-semibold">{{ titulo }}</h2>
                    <p v-if="descripcion" :id="idDescripcion" class="text-[15px] text-tenue">{{ descripcion }}</p>
                </div>
                <button type="button" class="pulsable -mt-1 -mr-2 flex size-11 items-center justify-center rounded-lg text-tenue hover:bg-fondo hover:text-tinta" aria-label="Cerrar" @click="cerrar">
                    <Icono nombre="cerrar" />
                </button>
            </header>
            <div :inert="preguntando || undefined" :class="{ 'opacity-40 transition-opacity duration-150': preguntando }" class="flex flex-col gap-5">
                <slot />
                <footer v-if="$slots.acciones" class="flex flex-wrap justify-end gap-3">
                    <slot name="acciones" :cerrar="cerrar" />
                </footer>
            </div>
        </div>

        <!-- Pregunta de cambios sin guardar: tapa el pie del modal, sin abrir otro diálogo. -->
        <div v-if="preguntando" role="alertdialog" :aria-labelledby="`${idTitulo}-sucio`" class="pregunta absolute inset-x-0 bottom-0 rounded-b-2xl bg-white px-7 pt-5 pb-7 shadow-[0_-12px_24px_-12px_rgb(15_27_45/0.18)]">
            <p :id="`${idTitulo}-sucio`" class="text-[17px] font-semibold">¿Guardar lo que escribió?</p>
            <p class="mt-1 text-[15px] text-tenue">Hay datos en este formulario que todavía no se guardan. Si sale sin guardar, se pierden.</p>
            <div class="mt-4 flex flex-wrap justify-end gap-3">
                <Boton variante="fantasma" @click="preguntando = false">Seguir editando</Boton>
                <Boton variante="peligro" @click="descartar">Descartar</Boton>
                <Boton v-if="formulario || guardar" autofocus @click="guardarCambios">Guardar</Boton>
            </div>
        </div>
    </dialog>
</template>

<style scoped>
.modal[open] {
    animation: modal-entra 220ms var(--ease-salida) both;
}
.modal[open]::backdrop {
    animation: fondo-entra 220ms var(--ease-salida) both;
}
.modal.modal-saliendo {
    animation: modal-sale 140ms var(--ease-salida) both;
}
.modal.modal-saliendo::backdrop {
    animation: fondo-sale 140ms var(--ease-salida) both;
}
.pregunta {
    animation: pregunta-entra 200ms var(--ease-salida) both;
}
@keyframes pregunta-entra {
    from {
        opacity: 0;
        transform: translateY(12px);
    }
}
@media (prefers-reduced-motion: reduce) {
    .pregunta {
        animation: none;
    }
}
@keyframes modal-entra {
    from {
        opacity: 0;
        transform: scale(0.96);
    }
}
@keyframes modal-sale {
    to {
        opacity: 0;
        transform: scale(0.97);
    }
}
@keyframes fondo-entra {
    from {
        opacity: 0;
    }
}
@keyframes fondo-sale {
    to {
        opacity: 0;
    }
}
</style>
