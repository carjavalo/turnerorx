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
};

export type TurnoAplazado = {
    id: number;
    codigo: string;
    servicio: string;
    prioritario: boolean;
    aplazado_en: string | null;
};

export type Estacion = {
    turno_actual: TurnoEnCurso | null;
    grupos: GrupoCola[];
    aplazados: TurnoAplazado[];
    atendidos_hoy: number;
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
