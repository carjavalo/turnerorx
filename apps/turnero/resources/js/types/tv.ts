/** TV de la sala (F4-D01). Espejo de App\Modules\Display\Services\EstadoTv. */
export type LlamadoTv = {
    id: number;
    codigo: string;
    caja: number | null;
    llamado_en: string | null;
};

export type AnuncioTv = {
    id: number;
    codigo: string;
    caja: number;
    tipo: 'llamado' | 'volver_a_llamar' | 'rellamado';
    /** Rutas .mp3 en orden de reproducción. */
    audio: string[];
};

export type EstadoTv = {
    llamados: LlamadoTv[];
    anuncios: AnuncioTv[];
    ultimo_id: number;
    hora: string;
};
