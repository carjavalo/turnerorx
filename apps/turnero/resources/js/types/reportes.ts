/** Métricas (F4-R01) y tablero en vivo (F4-R02). Espejo de MetricasTurnos y PanelEnVivo. */

export type Resumen = {
    total: number;
    atendidos: number;
    en_espera: number;
    en_atencion: number;
    cancelados: number;
    transferidos: number;
    prioritarios: number;
    porcentaje_atendidos: number;
    espera_promedio: number | null;
    atencion_promedio: number | null;
    atencion_total: number;
};

export type Metricas = {
    resumen: Resumen;
    por_dia: { dia: string; total: number; atendidos: number }[];
    por_hora: { hora: number; total: number }[];
    por_dia_semana: { dia: number; total: number }[];
    por_servicio: { id: number; nombre: string; total: number; atendidos: number; espera_promedio: number | null; atencion_promedio: number | null }[];
    por_asesor: { id: number; nombre: string; atendidos: number; aplazados: number; transferidos: number; atencion_promedio: number | null; atencion_total: number }[];
    no_presencial: {
        sesiones: number;
        correos: number;
        total_segundos: number;
        /** Promedios de los correos: en la bandeja, en atención y de la llegada a atendido. */
        correo: { espera_promedio: number | null; atencion_promedio: number | null; resolucion_promedio: number | null; resolucion_maxima: number | null };
        por_asesor: { id: number; nombre: string; sesiones: number; total_segundos: number; correos: number; resolucion_promedio: number | null }[];
        /** Correo por correo, el más reciente primero (la página trae los últimos 100). */
        correos_detalle: CorreoAtendido[];
    };
};

export type CajaEnVivo = {
    id: number;
    numero: number;
    nombre: string;
    asesor: string | null;
    turno: { codigo: string; desde: string | null } | null;
    no_presencial: string | null;
};

export type PanelEnVivo = {
    resumen: Resumen;
    por_hora: { hora: number; total: number }[];
    cajas: CajaEnVivo[];
    espera: { servicio: string; pendientes: number; aplazados: number; desde: string | null }[];
    hora: string;
};

/** Un correo atendido del canal no presencial; los tiempos en segundos. */
export type CorreoAtendido = {
    asesor: string;
    remitente: string;
    asunto: string;
    recibido: string | null;
    tomado: string;
    atendido: string | null;
    /** De la llegada a que lo tomó. */
    espera: number | null;
    /** De que lo tomó a que lo dio por atendido. */
    atencion: number | null;
    /** De la llegada a atendido. */
    resolucion: number | null;
};
