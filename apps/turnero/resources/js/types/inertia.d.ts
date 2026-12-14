/**
 * Props que HandleInertiaRequests comparte con todas las páginas.
 * Mantener alineado con app/Http/Middleware/HandleInertiaRequests.php.
 */
export interface Sede {
    codigo: string;
    nombre: string;
}

export type Rol = 'Administrador' | 'Asesor';

export interface UsuarioActual {
    id: number;
    nombre_completo: string;
    nombre_usuario: string;
    rol: Rol;
}

/** Banderas por sede (App\Shared\Features\Feature). */
export type Feature = 'transfer' | 'recall' | 'general_queue' | 'gmail_inbox';

export interface IntervalosPolling {
    tv: number;
    movil: number;
    asesor: number;
}

export type IconoMenu = 'panel' | 'servicios' | 'cajas' | 'usuarios' | 'tv' | 'reportes' | 'estacion' | 'bandeja' | 'ticket' | 'llave' | 'soporte' | 'voz' | 'papelera';

export interface ItemMenu {
    titulo: string;
    url: string;
    icono: IconoMenu;
    grupo: string;
    descripcion: string;
    activo: boolean;
}

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        // Avisos de una sola vez tras guardar (Inertia::flash en el backend).
        flashDataType: { exito?: string; error?: string };
        sharedPageProps: {
            sede: Sede;
            auth: { usuario: UsuarioActual | null };
            features: Record<Feature, boolean>;
            polling: IntervalosPolling;
            navegacion: ItemMenu[];
            aviso: string | null;
        };
    }
}
