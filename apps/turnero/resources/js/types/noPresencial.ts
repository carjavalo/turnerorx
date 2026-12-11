/** Canal no presencial (F4-N01 a F4-N03). Espejo de EstadoNoPresencial y ClienteGmail. */

export type SesionNoPresencial = {
    id: number;
    actividad: string;
    inicio: string;
    fin: string | null;
    duracion: number | null;
    correo: { remitente: string | null; asunto: string | null } | null;
};

export type EstadoNoPresencial = {
    actual: SesionNoPresencial | null;
    hoy: SesionNoPresencial[];
    total_segundos: number;
};

export type EstadoAtencion = 'disponible' | 'en_atencion' | 'atendido';

type MarcaAtencion = {
    estado: EstadoAtencion;
    asesor: string | null;
    mio: boolean;
    atendido_el: string | null;
};

export type CorreoBandeja = MarcaAtencion & {
    id: string;
    remitente: string;
    asunto: string;
    fecha: string;
    extracto: string;
    no_leido: boolean;
};

export type CorreoDetalle = MarcaAtencion & {
    id: string;
    remitente: string;
    destinatario: string;
    asunto: string;
    fecha: string;
    html: string | null;
    texto: string | null;
    adjuntos: { parte: string; nombre: string; mime: string; tamano: number }[];
};

export type SesionDelDia = SesionNoPresencial & { asesor: string };
