import type { SesionNoPresencial } from '@/types/noPresencial';

/** Estación del asesor (F4-Q06, F4-Q07). Espejo de App\Modules\Queue\Services\EstadoEstacion. */
export type TurnoEnCurso = {
    id: number;
    codigo: string;
    servicio: string;
    prioritario: boolean;
    llamado_en: string | null;
};

export type GrupoCola = {
    clave: number;
    nombre: string;
    servicios: number[];
    pendientes: number;
    prioritarios: number;
    detalle: { id: number; nombre: string; codigo: string | null; pendientes: number }[];
    /** Los que esperan en este grupo, en el orden de la cola (hasta 25), para el desplegable. */
    turnos: TurnoEnCola[];
};

export type TurnoAplazado = {
    id: number;
    codigo: string;
    servicio: string;
    prioritario: boolean;
    aplazado_en: string | null;
};

/** Cola general (F4-Q09): pendientes de todos los servicios del asesor. */
export type TurnoEnCola = {
    id: number;
    codigo: string;
    servicio: string;
    prioritario: boolean;
    transferido: boolean;
    desde: string;
};

export type ColaGeneral = {
    sugerido: { id: number; codigo: string } | null;
    total: number;
    turnos: TurnoEnCola[];
};

export type Estacion = {
    turno_actual: TurnoEnCurso | null;
    grupos: GrupoCola[];
    aplazados: TurnoAplazado[];
    atendidos_hoy: number;
    cola_general: ColaGeneral | null;
    /** Actividad no presencial en curso (F4-N01): mientras tanto no llama turnos. */
    no_presencial: SesionNoPresencial | null;
};

/** Servicio al que se puede transferir (F4-Q11). */
export type DestinoTransferencia = { id: number; nombre: string };

/** Historial del asesor (F4-Q12). */
export type FilaHistorial = {
    clave: string;
    codigo: string;
    servicio: string;
    estado: 'llamado' | 'atendido' | 'aplazado' | 'transferido';
    prioritario: boolean;
    hora: string | null;
    duracion: number | null;
    detalle: string | null;
};

/** Página de seguimiento a la que lleva el QR del ticket (F4-Q04). */
export type TurnoSeguimiento = {
    codigo: string;
    servicio: string;
    estado: 'pendiente' | 'llamado' | 'atendido' | 'aplazado' | 'cancelado';
    prioritario: boolean;
    delante: number | null;
    caja: number | null;
};
