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

export type ArchivoTv = {
    id: number;
    nombre: string;
    tipo: 'imagen' | 'video';
    url: string;
    /** Segundos en pantalla (imágenes; los videos duran lo que duran). */
    duracion: number;
};

/** Barra de avisos y multimedia (F4-D03, F4-D04). */
export type PantallaTv = {
    aviso: { activo: boolean; mensaje: string; velocidad: number };
    multimedia: ArchivoTv[];
};

export type EstadoTv = {
    llamados: LlamadoTv[];
    anuncios: AnuncioTv[];
    ultimo_id: number;
    pantalla: PantallaTv;
    hora: string;
};

/** Multimedia en la administración de la TV. */
export type ArchivoAdmin = {
    id: number;
    nombre: string;
    tipo: 'imagen' | 'video';
    duracion: number;
    activo: boolean;
    tamano: number;
    url: string;
};
