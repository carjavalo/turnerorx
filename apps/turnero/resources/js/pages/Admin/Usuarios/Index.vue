<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import Boton from '@/components/Boton.vue';
import CampoSelect from '@/components/CampoSelect.vue';
import CampoTexto from '@/components/CampoTexto.vue';
import Casilla from '@/components/Casilla.vue';
import ConfirmarEliminacion from '@/components/ConfirmarEliminacion.vue';
import EstadoVacio from '@/components/EstadoVacio.vue';
import Icono from '@/components/Icono.vue';
import Modal from '@/components/Modal.vue';
import Tabla from '@/components/Tabla.vue';
import { avisarErroresSueltos, useEliminar } from '@/composables/useEliminar';
import AdminLayout from '@/layouts/AdminLayout.vue';
import type { ServicioAsignable, UsuarioAdmin } from '@/types/catalogo';
import type { Rol } from '@/types/inertia';

// Usuarios de la sede (F4-C02): administradores y asesores. La asignación de servicios a
// cada asesor (F4-C05) se hace desde la acción «Servicios» de cada asesor.
defineOptions({ layout: AdminLayout });

const props = defineProps<{ usuarios: UsuarioAdmin[]; catalogo: ServicioAsignable[] }>();

const busqueda = ref('');
const filtrados = computed(() => {
    const q = busqueda.value.trim().toLowerCase();
    if (!q) {
        return props.usuarios;
    }
    return props.usuarios.filter((u) => [u.nombre_completo, u.nombre_usuario, u.cedula ?? '', u.correo_electronico ?? ''].some((t) => t.toLowerCase().includes(q)));
});
const enLinea = computed(() => props.usuarios.filter((u) => u.en_linea).length);

const columnas = [
    { clave: 'nombre_completo', titulo: 'Nombre' },
    { clave: 'nombre_usuario', titulo: 'Usuario' },
    { clave: 'rol', titulo: 'Rol' },
    { clave: 'servicios', titulo: 'Servicios' },
    { clave: 'en_linea', titulo: 'Sesión' },
];
const roles: { valor: Rol; texto: string }[] = [
    { valor: 'Asesor', texto: 'Asesor (atiende turnos)' },
    { valor: 'Administrador', texto: 'Administrador (configura la sede)' },
];

type DatosForm = {
    nombre_completo: string;
    nombre_usuario: string;
    rol: Rol;
    cedula: string;
    correo_electronico: string;
    password: string;
    password_confirmation: string;
};

const editando = ref<UsuarioAdmin | null>(null);
const abierto = ref(false);
const form = useForm<DatosForm>({
    nombre_completo: '',
    nombre_usuario: '',
    rol: 'Asesor',
    cedula: '',
    correo_electronico: '',
    password: '',
    password_confirmation: '',
});
const campos = Object.keys(form.data());

function abrir(usuario: UsuarioAdmin | null): void {
    editando.value = usuario;
    form.defaults({
        nombre_completo: usuario?.nombre_completo ?? '',
        nombre_usuario: usuario?.nombre_usuario ?? '',
        rol: usuario?.rol ?? 'Asesor',
        cedula: usuario?.cedula ?? '',
        correo_electronico: usuario?.correo_electronico ?? '',
        password: '',
        password_confirmation: '',
    });
    form.reset();
    form.clearErrors();
    abierto.value = true;
}

function guardar(): void {
    const opciones = {
        preserveScroll: true,
        onSuccess: () => (abierto.value = false),
        onError: (e: Record<string, string>) => avisarErroresSueltos(e, campos),
    };
    if (editando.value) {
        form.put(`/admin/usuarios/${editando.value.id}`, opciones);
    } else {
        form.post('/admin/usuarios', opciones);
    }
}

function hace(iso: string | null): string {
    if (!iso) {
        return 'nunca';
    }
    const minutos = Math.round((Date.now() - new Date(iso).getTime()) / 60000);
    if (minutos < 1) {
        return 'ahora';
    }
    if (minutos < 60) {
        return `hace ${minutos} min`;
    }
    return new Date(iso).toLocaleString('es-CO', { dateStyle: 'short', timeStyle: 'short' });
}

const eliminacion = useEliminar('/admin/usuarios');

// Asignación de servicios (F4-C05). Se eligen servicios sin subservicios o subservicios;
// la casilla de un servicio que agrupa marca o desmarca todos sus subservicios.
const codigos = computed(() => {
    const mapa = new Map<number, string>();
    for (const s of props.catalogo) {
        mapa.set(s.id, s.codigo ?? s.nombre);
        for (const sub of s.subservicios) {
            mapa.set(sub.id, sub.codigo ?? sub.nombre);
        }
    }
    return mapa;
});
const asignando = ref<UsuarioAdmin | null>(null);
const asignacionAbierta = ref(false);
const seleccion = ref(new Set<number>());
const guardandoServicios = ref(false);

function abrirServicios(usuario: UsuarioAdmin): void {
    asignando.value = usuario;
    seleccion.value = new Set(usuario.servicios);
    asignacionAbierta.value = true;
}

function marcar(ids: number[], valor: boolean): void {
    const nueva = new Set(seleccion.value);
    for (const id of ids) {
        if (valor) {
            nueva.add(id);
        } else {
            nueva.delete(id);
        }
    }
    seleccion.value = nueva;
}

// Hay cambios si la selección no es la que el usuario ya tenía (para avisar antes de cerrar).
const seleccionCambiada = computed(() => {
    const antes = new Set(asignando.value?.servicios ?? []);
    return antes.size !== seleccion.value.size || [...seleccion.value].some((id) => !antes.has(id));
});

function cuantos(servicio: ServicioAsignable): number {
    return servicio.subservicios.filter((sub) => seleccion.value.has(sub.id)).length;
}

function guardarServicios(): void {
    if (!asignando.value) {
        return;
    }
    router.put(
        `/admin/usuarios/${asignando.value.id}/servicios`,
        { servicios: [...seleccion.value] },
        {
            preserveScroll: true,
            onStart: () => (guardandoServicios.value = true),
            onFinish: () => (guardandoServicios.value = false),
            onSuccess: () => (asignacionAbierta.value = false),
            onError: (e) => avisarErroresSueltos(e, []),
        },
    );
}
</script>

<template>
    <Head title="Usuarios" />

    <header class="flex flex-wrap items-end justify-between gap-4">
        <div class="flex flex-col gap-1">
            <h1 class="font-display text-4xl font-bold text-huv">Usuarios</h1>
            <p class="text-[15px] text-tenue">Quién entra al turnero y con qué rol. Cada cuenta solo puede estar abierta en un equipo.</p>
        </div>
        <Boton @click="abrir(null)"><Icono nombre="mas" :tamano="18" />Nuevo usuario</Boton>
    </header>

    <Tabla
        :columnas="columnas"
        :filas="filtrados"
        clave-fila="id"
        titulo="Cuentas"
        :detalle="`${usuarios.length} usuarios · ${enLinea} en línea`"
        descripcion="Usuarios de la sede"
        :texto-vacio="busqueda ? 'Ningún usuario coincide' : 'Aún no hay usuarios'"
        :detalle-vacio="busqueda ? 'Revise lo que escribió o borre la búsqueda.' : undefined"
        icono-vacio="buscar"
    >
        <template #acciones>
            <CampoTexto v-model="busqueda" etiqueta="Buscar" tipo="search" class="w-64" />
        </template>
        <template #celda-nombre_completo="{ fila }">
            <span class="font-medium">{{ fila.nombre_completo }}</span>
            <span v-if="fila.es_actual" class="ml-2 rounded-full bg-huv-suave px-2 py-0.5 text-[12px] font-semibold text-huv">Usted</span>
            <span v-if="fila.cedula || fila.correo_electronico" class="block text-sm text-tenue">{{ [fila.cedula, fila.correo_electronico].filter(Boolean).join(' · ') }}</span>
        </template>
        <template #celda-nombre_usuario="{ valor }"><code class="font-mono text-sm">{{ valor }}</code></template>
        <template #celda-rol="{ fila }">
            <span class="rounded-full px-3 py-1 text-sm font-semibold" :class="fila.rol === 'Administrador' ? 'bg-huv text-white' : 'bg-huv-suave text-huv'">{{ fila.rol }}</span>
        </template>
        <template #celda-servicios="{ fila }">
            <span v-if="fila.rol !== 'Asesor'" class="text-tenue">—</span>
            <span v-else-if="fila.servicios.length === 0" class="text-sm font-semibold text-pausa">Sin asignar</span>
            <span v-else class="flex flex-wrap gap-1">
                <code v-for="id in fila.servicios.slice(0, 4)" :key="id" class="rounded-md bg-fondo px-1.5 py-0.5 font-mono text-[13px] font-semibold text-huv">
                    {{ codigos.get(id) ?? '?' }}
                </code>
                <span v-if="fila.servicios.length > 4" class="text-sm text-tenue">+{{ fila.servicios.length - 4 }}</span>
            </span>
        </template>
        <template #celda-en_linea="{ fila }">
            <span class="inline-flex items-center gap-1.5 text-sm" :class="fila.en_linea ? 'font-semibold text-exito' : 'text-tenue'">
                <span aria-hidden="true">{{ fila.en_linea ? '●' : '○' }}</span>
                {{ fila.en_linea ? 'En línea' : `Activo ${hace(fila.ultima_actividad)}` }}
            </span>
        </template>
        <template #fila-acciones="{ fila }">
            <Boton v-if="fila.rol === 'Asesor'" variante="fantasma" tamano="sm" :aria-label="`Servicios de ${fila.nombre_completo}`" @click="abrirServicios(fila)">
                Servicios
            </Boton>
            <Boton variante="fantasma" tamano="sm" :aria-label="`Editar ${fila.nombre_completo}`" @click="abrir(fila)">Editar</Boton>
            <Boton v-if="!fila.es_actual" variante="fantasma" tamano="sm" :aria-label="`Eliminar ${fila.nombre_completo}`" @click="eliminacion.pedir(fila.id, fila.nombre_completo)">
                Eliminar
            </Boton>
        </template>
    </Tabla>

    <Modal
        v-model="abierto"
        :sucio="form.isDirty"
        formulario="form-usuario"
        :titulo="editando ? `Editar ${editando.nombre_completo}` : 'Nuevo usuario'"
        ancho="lg"
        :descripcion="editando?.en_linea && !editando.es_actual ? 'Si cambia el usuario, el rol o la contraseña, su sesión abierta se cerrará.' : undefined"
    >
        <form id="form-usuario" class="grid gap-4 sm:grid-cols-2" novalidate @submit.prevent="guardar">
            <CampoTexto v-model="form.nombre_completo" etiqueta="Nombre completo" :error="form.errors.nombre_completo" class="sm:col-span-2" required />
            <CampoTexto v-model="form.nombre_usuario" etiqueta="Usuario" autocompletar="off" :error="form.errors.nombre_usuario" required />
            <CampoSelect v-model="form.rol" etiqueta="Rol" :opciones="roles" :error="form.errors.rol" />
            <CampoTexto v-model="form.cedula" etiqueta="Cédula (opcional)" inputmode="numeric" :error="form.errors.cedula" />
            <CampoTexto v-model="form.correo_electronico" etiqueta="Correo (opcional)" tipo="email" :error="form.errors.correo_electronico" />
            <CampoTexto
                v-model="form.password"
                :etiqueta="editando ? 'Nueva contraseña (opcional)' : 'Contraseña'"
                tipo="password"
                autocompletar="new-password"
                :error="form.errors.password"
            />
            <CampoTexto v-model="form.password_confirmation" etiqueta="Repita la contraseña" tipo="password" autocompletar="new-password" />
            <p class="text-sm text-tenue sm:col-span-2">Mínimo 8 caracteres.{{ editando ? ' Déjela vacía para no cambiarla.' : '' }}</p>
        </form>
        <template #acciones="{ cerrar }">
            <Boton variante="fantasma" @click="cerrar">Cancelar</Boton>
            <Boton tipo="submit" form="form-usuario" :cargando="form.processing">{{ editando ? 'Guardar cambios' : 'Crear usuario' }}</Boton>
        </template>
    </Modal>

    <Modal
        v-model="asignacionAbierta"
        :sucio="seleccionCambiada"
        :guardar="guardarServicios"
        ancho="lg"
        :titulo="`Servicios de ${asignando?.nombre_completo ?? ''}`"
        descripcion="Los turnos de los servicios marcados podrán llegar a su caja."
    >
        <EstadoVacio v-if="catalogo.length === 0" compacto icono="servicios" titulo="No hay servicios activos" detalle="Créelos primero en Servicios." />
        <div v-else class="flex max-h-[55vh] flex-col gap-1 overflow-y-auto pr-1">
            <div v-for="s in catalogo" :key="s.id" class="flex flex-col border-b border-[#e6ebf1] py-1 last:border-0">
                <Casilla
                    v-if="s.subservicios.length === 0"
                    :model-value="seleccion.has(s.id)"
                    :etiqueta="s.nombre"
                    :detalle="s.codigo ?? undefined"
                    @update:model-value="marcar([s.id], $event)"
                />
                <template v-else>
                    <Casilla
                        :model-value="cuantos(s) === s.subservicios.length"
                        :parcial="cuantos(s) > 0"
                        :etiqueta="s.nombre"
                        :detalle="`${cuantos(s)} de ${s.subservicios.length}`"
                        @update:model-value="marcar(s.subservicios.map((sub) => sub.id), $event)"
                    />
                    <div class="ml-7 border-l-2 border-borde pl-2">
                        <Casilla
                            v-for="sub in s.subservicios"
                            :key="sub.id"
                            :model-value="seleccion.has(sub.id)"
                            :etiqueta="sub.nombre"
                            :detalle="sub.codigo ?? undefined"
                            @update:model-value="marcar([sub.id], $event)"
                        />
                    </div>
                </template>
            </div>
        </div>
        <template #acciones="{ cerrar }">
            <span class="mr-auto self-center text-sm text-tenue">{{ seleccion.size }} {{ seleccion.size === 1 ? 'servicio' : 'servicios' }}</span>
            <Boton variante="fantasma" @click="cerrar">Cancelar</Boton>
            <Boton :cargando="guardandoServicios" @click="guardarServicios">Guardar</Boton>
        </template>
    </Modal>

    <ConfirmarEliminacion
        v-model="eliminacion.abierto.value"
        :nombre="eliminacion.objetivo.value?.nombre ?? ''"
        detalle="La persona ya no podrá entrar y, si tiene la sesión abierta, se cerrará. Queda en la Papelera, desde donde se puede restaurar."
        :enviando="eliminacion.enviando.value"
        @confirmar="eliminacion.confirmar"
    />
</template>
