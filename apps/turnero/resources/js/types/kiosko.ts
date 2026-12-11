/** Kiosko (F4-Q03). Espejo de KioskoController. */
export type OpcionKiosko = {
    id: number;
    nombre: string;
    descripcion: string | null;
    pregunta_prioridad: boolean;
};

export type ServicioKiosko = OpcionKiosko & { subservicios: OpcionKiosko[] };

export type TurnoEmitido = {
    id: number;
    codigo: string;
    servicio: string;
    prioritario: boolean;
    emitido: string;
    /** URL firmada de seguimiento y su QR en SVG (F4-Q04). */
    seguimiento: string;
    qr: string;
};
