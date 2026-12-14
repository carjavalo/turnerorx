<?php

/*
|--------------------------------------------------------------------------
| Configuración por sede de TURNERORX (ADR-06)
|--------------------------------------------------------------------------
|
| Una sola base de código para todas las sedes. Lo que cambia entre UBA y
| Fisiatría se controla aquí desde el .env de cada despliegue. Las banderas
| arrancan apagadas: cada sede activa explícitamente lo que usa.
|
| Leer las banderas con App\Shared\Features\FeatureFlags, no con config().
|
*/

return [

    'sede' => [
        'codigo' => env('TURNERO_SEDE', 'uba'),
        'nombre' => env('TURNERO_SEDE_NOMBRE', 'UBA'),
    ],

    'features' => [
        // UBA: transferir un turno a otro servicio conservando su código.
        'transfer' => (bool) env('TURNERO_FEATURE_TRANSFER', false),
        // UBA: volver a anunciar en TV un turno ya llamado.
        'recall' => (bool) env('TURNERO_FEATURE_RECALL', false),
        // Fisiatría: llamar el siguiente entre todos los servicios del asesor y ver la cola.
        'general_queue' => (bool) env('TURNERO_FEATURE_GENERAL_QUEUE', false),
        // Fisiatría: bandeja de Gmail en el canal no presencial.
        'gmail_inbox' => (bool) env('TURNERO_FEATURE_GMAIL_INBOX', false),
    ],

    // Kiosko (F4-Q03, F4-Q04): imprimir el ticket al emitir. En el equipo del kiosko,
    // Chrome con --kiosk-printing imprime sin mostrar el diálogo.
    'kiosko' => [
        'imprimir' => (bool) env('TURNERO_KIOSKO_IMPRIMIR', true),
    ],

    // Minutos sin acción humana antes de liberar sesión y caja (F0-04: 15 en ambas).
    // max(1, ...): un valor vacío o 0 en el .env no debe expirar todas las sesiones al instante.
    'timeouts' => [
        'session_minutes' => max(1, (int) env('TURNERO_SESSION_TIMEOUT', 15)),
        'caja_minutes' => max(1, (int) env('TURNERO_CAJA_TIMEOUT', 15)),
    ],

    // Instalación limpia (php artisan turnero:instalar): clave del único administrador que crea.
    'instalacion' => [
        'clave' => env('TURNERO_CLAVE_INICIAL') ?: 'Turnero2026',
    ],

    // Segundos entre consultas de las pantallas. El heredado usaba 1 s en TV;
    // se sube a 2 s por la carga en hosting compartido (ADR-09).
    'polling' => [
        'tv_seconds' => max(1, (int) env('TURNERO_POLL_TV', 2)),
        'movil_seconds' => max(1, (int) env('TURNERO_POLL_MOVIL', 5)),
        'asesor_seconds' => max(1, (int) env('TURNERO_POLL_ASESOR', 5)),
    ],

];
