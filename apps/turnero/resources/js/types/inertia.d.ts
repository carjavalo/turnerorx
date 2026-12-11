/**
 * Props que HandleInertiaRequests comparte con todas las páginas.
 * Mantener alineado con app/Http/Middleware/HandleInertiaRequests.php.
 */
export interface Sede {
    codigo: string;
    nombre: string;
}

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        sharedPageProps: {
            sede: Sede;
        };
    }
}
