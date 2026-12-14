import type { Rol } from '@/types/inertia';

// Tipos (no interfaces) para que sirvan como filas de <Tabla> (Record<string, unknown>).
/** Props de las páginas de administración (F4-C01..C03), iguales a lo que envía cada controlador. */
export type NivelServicio = 'servicio' | 'subservicio';
export type EstadoServicio = 'activo' | 'inactivo';
export type EstadoCaja = 'activa' | 'inactiva';

export type Servicio = {
    id: number;
    nombre: string;
    descripcion: string | null;
    nivel: NivelServicio;
    servicio_padre_id: number | null;
    estado: EstadoServicio;
    codigo: string | null;
    orden: number;
    ocultar_turno: boolean;
    requiere_priorizacion: boolean;
};

export type ServicioPrincipal = Servicio & {
    subservicios: Servicio[];
};

export type Caja = {
    id: number;
    nombre: string;
    descripcion: string | null;
    ubicacion: string | null;
    numero_caja: number;
    estado: EstadoCaja;
    ocupada_por: string | null;
    ocupada_desde: string | null;
};

export type UsuarioAdmin = {
    id: number;
    nombre_completo: string;
    nombre_usuario: string;
    rol: Rol;
    cedula: string | null;
    correo_electronico: string | null;
    en_linea: boolean;
    ultima_actividad: string | null;
    es_actual: boolean;
    servicios: number[];
};

/** Servicios activos que se pueden asignar a un asesor (F4-C05). */
export type ServicioAsignable = {
    id: number;
    nombre: string;
    codigo: string | null;
    subservicios: { id: number; nombre: string; codigo: string | null }[];
};

/** Estación del asesor (F4-C04). */
export type CajaPropia = {
    id: number;
    numero_caja: number;
    nombre: string;
    ubicacion: string | null;
    desde: string | null;
};

export type CajaElegible = {
    id: number;
    numero_caja: number;
    nombre: string;
    ubicacion: string | null;
    ocupada_por: string | null;
};

export type ServicioDelAsesor = {
    id: number;
    nombre: string;
    codigo: string | null;
    grupo: string | null;
};
