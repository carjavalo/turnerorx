// Pantallas de administración (F4-A01, F4-A02).

export type SesionAbierta = {
    id: number;
    nombre: string;
    usuario: string;
    rol: 'Administrador' | 'Asesor';
    inicio: string | null;
    ultima_actividad: string | null;
    ip: string | null;
    vencida: boolean;
    propia: boolean;
    caja: string | null;
    no_presencial: string | null;
};

export type EstadoTurnoDia = 'pendiente' | 'llamado' | 'atendido' | 'aplazado' | 'cancelado';

export type TurnoDelDia = {
    id: number;
    codigo: string;
    servicio: string;
    transferido_desde: string | null;
    estado: EstadoTurnoDia;
    prioritario: boolean;
    asesor: string | null;
    caja: number | null;
    sacado: string;
    llamado: string | null;
    finalizado: string | null;
};

export type Paginado<T> = {
    data: T[];
    current_page: number;
    last_page: number;
    total: number;
    from: number | null;
    to: number | null;
    prev_page_url: string | null;
    next_page_url: string | null;
};

export type EstadoSolicitud = 'abierta' | 'en_proceso' | 'resuelta';
export type TipoSolicitud = 'error' | 'mejora' | 'nueva_funcionalidad' | 'otro';
export type PrioridadSolicitud = 'baja' | 'media' | 'alta' | 'critica';

export type SolicitudSoporte = {
    id: number;
    tipo: TipoSolicitud;
    prioridad: PrioridadSolicitud;
    asunto: string;
    descripcion: string;
    pasos_reproducir: string | null;
    comportamiento_esperado: string | null;
    estado: EstadoSolicitud;
    respuesta: string | null;
    autor: string | null;
    creada: string;
    resuelta_en: string | null;
};
