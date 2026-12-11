<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import Boton from '@/components/Boton.vue';
import CampoSelect from '@/components/CampoSelect.vue';
import CampoTexto from '@/components/CampoTexto.vue';
import ConfirmarEliminacion from '@/components/ConfirmarEliminacion.vue';
import Icono from '@/components/Icono.vue';
import Modal from '@/components/Modal.vue';
import Tabla from '@/components/Tabla.vue';
import { avisarErroresSueltos, useEliminar } from '@/composables/useEliminar';
import AdminLayout from '@/layouts/AdminLayout.vue';
import type { UsuarioAdmin } from '@/types/catalogo';
import type { Rol } from '@/types/inertia';

// Usuarios de la sede (F4-C02): administradores y asesores. La asignación de servicios a
// cada asesor llega con F4-C05.
defineOptions({ layout: AdminLayout });

const props = defineProps<{ usuarios: UsuarioAdmin[] }>();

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
        <template #celda-en_linea="{ fila }">
            <span class="inline-flex items-center gap-1.5 text-sm" :class="fila.en_linea ? 'font-semibold text-exito' : 'text-tenue'">
                <span aria-hidden="true">{{ fila.en_linea ? '●' : '○' }}</span>
                {{ fila.en_linea ? 'En línea' : `Activo ${hace(fila.ultima_actividad)}` }}
            </span>
        </template>
        <template #fila-acciones="{ fila }">
            <Boton variante="fantasma" tamano="sm" :aria-label="`Editar ${fila.nombre_completo}`" @click="abrir(fila)">Editar</Boton>
            <Boton v-if="!fila.es_actual" variante="fantasma" tamano="sm" :aria-label="`Eliminar ${fila.nombre_completo}`" @click="eliminacion.pedir(fila.id, fila.nombre_completo)">
                Eliminar
            </Boton>
        </template>
    </Tabla>

    <Modal
        v-model="abierto"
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
        <template #acciones>
            <Boton variante="fantasma" @click="abierto = false">Cancelar</Boton>
            <Boton tipo="submit" form="form-usuario" :cargando="form.processing">{{ editando ? 'Guardar cambios' : 'Crear usuario' }}</Boton>
        </template>
    </Modal>

    <ConfirmarEliminacion
        v-model="eliminacion.abierto.value"
        :nombre="eliminacion.objetivo.value?.nombre ?? ''"
        detalle="La persona ya no podrá entrar. Si tiene la sesión abierta, se cerrará."
        :enviando="eliminacion.enviando.value"
        @confirmar="eliminacion.confirmar"
    />
</template>
