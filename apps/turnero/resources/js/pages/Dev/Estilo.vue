<script setup lang="ts">
import { Head, usePage } from '@inertiajs/vue3';
import { ref } from 'vue';
import Boton from '@/components/Boton.vue';
import CampoTexto from '@/components/CampoTexto.vue';
import EstadoTurno, { type Estado } from '@/components/EstadoTurno.vue';
import EstadoVacio from '@/components/EstadoVacio.vue';
import Modal from '@/components/Modal.vue';
import Notificaciones from '@/components/Notificaciones.vue';
import PanelLlamado, { type Acabado } from '@/components/PanelLlamado.vue';
import Tabla from '@/components/Tabla.vue';
import Tarjeta from '@/components/Tarjeta.vue';
import { useNotificaciones } from '@/composables/useNotificaciones';

// Referencia viva del sistema visual y de los componentes base (solo local y pruebas).
const page = usePage();
const { exito, error, notificar } = useNotificaciones();

const usuario = ref('');
const cedula = ref('1144 052 318');
const modalAbierto = ref(false);
const cargando = ref(false);
const acabado = ref<Acabado>('incrustado');
const acabados: { valor: Acabado; texto: string }[] = [
    { valor: 'incrustado', texto: 'Incrustado (actual)' },
    { valor: 'elevado', texto: 'Elevado blanco' },
    { valor: 'relieve', texto: 'Relieve azul' },
    { valor: 'hundido', texto: 'Hundido gris' },
];
const tablaCargando = ref(false);
const tablaVacia = ref(false);

function recargarTabla(): void {
    tablaCargando.value = true;
    setTimeout(() => (tablaCargando.value = false), 1500);
}

const colores = [
    { nombre: 'Azul HUV', clase: 'bg-huv', uso: 'Marca y acciones' },
    { nombre: 'Azul noche', clase: 'bg-noche', uso: 'Fondo de la TV' },
    { nombre: 'Naranja HUV', clase: 'bg-naranja', uso: 'Llamado y prioridad' },
    { nombre: 'Naranja texto', clase: 'bg-naranja-texto', uso: 'Texto naranja sobre claro' },
    { nombre: 'Tinta', clase: 'bg-tinta', uso: 'Texto' },
    { nombre: 'Fondo', clase: 'bg-fondo border border-borde', uso: 'Superficies' },
];

const estados: Estado[] = ['pendiente', 'llamado', 'atendiendo', 'atendido', 'aplazado', 'transferido', 'prioritario'];

const columnas = [
    { clave: 'codigo', titulo: 'Turno' },
    { clave: 'servicio', titulo: 'Servicio' },
    { clave: 'hora', titulo: 'Hora', alinear: 'derecha' as const },
    { clave: 'estado', titulo: 'Estado' },
];
const filas: { id: number; codigo: string; servicio: string; hora: string; estado: Estado }[] = [
    { id: 1, codigo: 'P-007', servicio: 'Laboratorio', hora: '08:09', estado: 'atendido' },
    { id: 2, codigo: 'C-023', servicio: 'Medicina interna', hora: '08:04', estado: 'aplazado' },
    { id: 3, codigo: 'C-022', servicio: 'Medicina interna', hora: '07:58', estado: 'transferido' },
];

function simularCarga(): void {
    cargando.value = true;
    setTimeout(() => {
        cargando.value = false;
        exito('Turno C-024 llamado a la caja 3.');
    }, 1200);
}
</script>

<template>
    <Head title="Sistema visual" />

    <main class="mx-auto flex max-w-6xl flex-col gap-10 px-6 py-12">
        <header class="flex flex-wrap items-end justify-between gap-6">
            <div class="flex flex-col gap-2">
                <p class="text-sm font-semibold tracking-widest text-tenue uppercase">{{ page.props.sede.nombre }} · Sistema visual</p>
                <h1 class="font-display text-5xl leading-tight font-bold text-huv">Claro desde lejos, rápido de cerca</h1>
            </div>
            <p class="max-w-sm text-[15px] leading-relaxed text-tenue">Referencia viva de documentation/DESIGN.md. Solo existe en local y en pruebas.</p>
        </header>

        <section aria-labelledby="t-colores" class="flex flex-col gap-4">
            <h2 id="t-colores" class="text-lg font-semibold">Colores</h2>
            <ul class="grid grid-cols-2 gap-4 sm:grid-cols-3 lg:grid-cols-6">
                <li v-for="c in colores" :key="c.nombre" class="flex flex-col gap-2">
                    <span class="h-20 rounded-xl" :class="c.clase"></span>
                    <strong class="text-sm">{{ c.nombre }}</strong>
                    <span class="text-[13px] text-tenue">{{ c.uso }}</span>
                </li>
            </ul>
        </section>

        <section class="grid gap-6 lg:grid-cols-2">
            <Tarjeta titulo="Botones" detalle="Boton.vue · variantes y estado de carga">
                <div class="flex flex-wrap gap-3">
                    <Boton :cargando="cargando" @click="simularCarga">{{ cargando ? 'Llamando…' : 'Llamar siguiente' }}</Boton>
                    <Boton variante="secundario">Rellamar</Boton>
                    <Boton variante="exito">Atendido</Boton>
                    <Boton variante="suave">Aplazar</Boton>
                    <Boton variante="peligro">Liberar caja</Boton>
                    <Boton variante="fantasma">Cancelar</Boton>
                    <Boton deshabilitado>Deshabilitado</Boton>
                </div>
                <p class="text-sm text-tenue">En relieve (prueba, Uiverse · cssbuttons-io):</p>
                <div class="flex flex-wrap gap-4 pb-1">
                    <Boton relieve>Llamar siguiente</Boton>
                    <Boton relieve variante="exito">Atendido</Boton>
                    <Boton relieve variante="peligro">Prioritario</Boton>
                    <Boton relieve variante="secundario">Rellamar</Boton>
                    <Boton relieve deshabilitado>Deshabilitado</Boton>
                </div>
            </Tarjeta>

            <Tarjeta titulo="Estados del turno" detalle="EstadoTurno.vue · símbolo + color">
                <div class="flex flex-wrap gap-2.5">
                    <EstadoTurno v-for="e in estados" :key="e" :estado="e" />
                </div>
            </Tarjeta>

            <Tarjeta titulo="Campos" detalle="CampoTexto.vue · etiqueta flotante (Uiverse, MIT)">
                <div class="grid gap-4 sm:grid-cols-2">
                    <CampoTexto v-model="usuario" etiqueta="Usuario" autocompletar="username" />
                    <CampoTexto v-model="cedula" etiqueta="Cédula" />
                    <CampoTexto model-value="" etiqueta="Contraseña" tipo="password" />
                    <CampoTexto model-value="abc" etiqueta="Correo" error="Escriba un correo válido." />
                </div>
            </Tarjeta>

            <Tarjeta titulo="Diálogos y avisos" detalle="Modal.vue · Notificaciones.vue">
                <div class="flex flex-wrap gap-3">
                    <Boton variante="secundario" @click="modalAbierto = true">Abrir modal</Boton>
                    <Boton variante="suave" @click="notificar('La cola se actualizó.')">Aviso</Boton>
                    <Boton variante="suave" @click="exito('Turno transferido a Laboratorio.')">Éxito</Boton>
                    <Boton variante="suave" @click="error('No se pudo llamar: el turno ya fue atendido.')">Error</Boton>
                </div>
                <p class="text-sm text-tenue">
                    Banderas de esta sede:
                    <span v-for="(activa, nombre) in page.props.features" :key="nombre" class="mr-2 font-mono text-[13px]">{{ nombre }}={{ activa ? 'sí' : 'no' }}</span>
                </p>
            </Tarjeta>

            <div class="lg:col-span-2">
                <Tabla
                    :columnas="columnas"
                    :filas="tablaVacia ? [] : filas"
                    clave-fila="id"
                    titulo="Atendidos hoy"
                    detalle="Tabla.vue · encabezado, acciones, filas, pie"
                    descripcion="Turnos atendidos hoy"
                    texto-vacio="Aún no hay turnos atendidos"
                    detalle-vacio="Los turnos que finalice aparecerán aquí."
                    icono-vacio="ticket"
                    :cargando="tablaCargando"
                >
                    <template #acciones>
                        <Boton variante="secundario" @click="tablaVacia = !tablaVacia">{{ tablaVacia ? 'Con datos' : 'Vaciar' }}</Boton>
                        <Boton variante="suave" @click="recargarTabla">Recargar</Boton>
                    </template>
                    <template #celda-codigo="{ valor }"><strong>{{ valor }}</strong></template>
                    <template #celda-estado="{ fila }"><EstadoTurno :estado="fila.estado" /></template>
                    <template #fila-acciones="{ fila }">
                        <Boton variante="fantasma" @click="notificar(`Detalle de ${fila.codigo}`)">Ver</Boton>
                    </template>
                    <template #pie>
                        <span>{{ tablaVacia ? 0 : filas.length }} turnos</span>
                        <span>Actualizado 08:12</span>
                    </template>
                </Tabla>
            </div>

            <Tarjeta titulo="Estado vacío" detalle="EstadoVacio.vue">
                <EstadoVacio titulo="No hay turnos en espera" detalle="Cuando alguien solicite un turno en sus servicios aparecerá aquí.">
                    <Boton variante="secundario" @click="notificar('La cola se actualizó.')">Actualizar</Boton>
                </EstadoVacio>
            </Tarjeta>

            <div class="flex flex-col gap-6 rounded-2xl bg-noche p-8">
                <div role="radiogroup" aria-label="Sombra del turno llamado" class="flex flex-wrap gap-2">
                    <button
                        v-for="a in acabados"
                        :key="a.valor"
                        type="button"
                        role="radio"
                        :aria-checked="acabado === a.valor"
                        class="pulsable rounded-full px-3.5 py-1.5 text-sm font-semibold"
                        :class="acabado === a.valor ? 'bg-white text-noche' : 'bg-white/10 text-white hover:bg-white/20'"
                        @click="acabado = a.valor"
                    >
                        {{ a.texto }}
                    </button>
                </div>
                <div class="flex justify-center p-6">
                    <PanelLlamado :key="acabado" codigo="C-024" destino="Caja 3" :acabado="acabado" class="w-full max-w-md" />
                </div>
            </div>
        </section>

        <Modal v-model="modalAbierto" titulo="Transferir turno C-024" descripcion="El turno pasa a la cola del servicio elegido.">
            <p class="text-[15px]">Aquí irá el selector de servicio (F4-Q06).</p>
            <template #acciones>
                <Boton variante="fantasma" @click="modalAbierto = false">Cancelar</Boton>
                <Boton
                    @click="
                        modalAbierto = false;
                        exito('Turno transferido.');
                    "
                >
                    Transferir
                </Boton>
            </template>
        </Modal>

        <Notificaciones />
    </main>
</template>
