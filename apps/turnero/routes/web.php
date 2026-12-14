<?php

use App\Http\Controllers\Admin\CajaController;
use App\Http\Controllers\Admin\NoPresencialController as AdminNoPresencialController;
use App\Http\Controllers\Admin\PantallaTvController;
use App\Http\Controllers\Admin\PapeleraController;
use App\Http\Controllers\Admin\ReportesController;
use App\Http\Controllers\Admin\ServicioController;
use App\Http\Controllers\Admin\SesionesController;
use App\Http\Controllers\Admin\SoporteController;
use App\Http\Controllers\Admin\TurnosDelDiaController;
use App\Http\Controllers\Admin\UsuarioController;
use App\Http\Controllers\Admin\VozController;
use App\Http\Controllers\Asesor\EstacionController;
use App\Http\Controllers\Asesor\HistorialController;
use App\Http\Controllers\Asesor\NoPresencialController;
use App\Http\Controllers\Asesor\TurnoController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\InicioController;
use App\Http\Controllers\KioskoController;
use App\Http\Controllers\SeguimientoController;
use App\Http\Controllers\TvController;
use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use Inertia\Inertia;

Route::middleware('guest')->group(function () {
    Route::get('/login', fn () => Inertia::render('Auth/Login'))->name('login');
    Route::post('/login', [LoginController::class, 'store'])->name('login.store');
});

// Kiosko público (F4-Q03): sin sesión, como el atril del heredado. La emisión se limita por IP.
Route::get('/kiosko', [KioskoController::class, 'index'])->name('kiosko');
Route::post('/kiosko/turnos', [KioskoController::class, 'store'])->middleware('throttle:30,1')->name('kiosko.turnos');
// QR del ticket (F4-Q04, F4-D05): URL firmada que vence al terminar el día del turno.
Route::get('/seguimiento/{turno}', [SeguimientoController::class, 'show'])->middleware('signed')->name('seguimiento');
Route::get('/seguimiento/{turno}/estado', [SeguimientoController::class, 'estado'])
    ->withoutMiddleware([StartSession::class, ShareErrorsFromSession::class, AddQueuedCookiesToResponse::class, PreventRequestForgery::class, HandleInertiaRequests::class])
    ->middleware(['signed:relative', 'throttle:60,1'])
    ->name('seguimiento.estado');

// TV de la sala (F4-D01, F4-D02): pública. El polling va sin sesión ni cookies (ligero, ADR-03).
Route::get('/tv', [TvController::class, 'index'])->name('tv');
Route::get('/tv/estado', [TvController::class, 'estado'])
    ->withoutMiddleware([StartSession::class, ShareErrorsFromSession::class, AddQueuedCookiesToResponse::class, PreventRequestForgery::class, HandleInertiaRequests::class])
    ->middleware('throttle:120,1')
    ->name('tv.estado');
Route::get('/tv/multimedia/{multimedia}', [TvController::class, 'multimedia'])
    ->withoutMiddleware([StartSession::class, ShareErrorsFromSession::class, AddQueuedCookiesToResponse::class, PreventRequestForgery::class, HandleInertiaRequests::class])
    ->name('tv.multimedia');

Route::post('/logout', [LoginController::class, 'destroy'])->middleware('auth')->name('logout');

Route::middleware(['auth', 'sesion.unica'])->group(function () {
    Route::get('/', InicioController::class)->name('inicio');

    Route::middleware('rol:Administrador')->prefix('admin')->name('admin.')->group(function () {
        // Tablero en vivo y reportes (F4-R01, F4-R02).
        Route::get('/', [ReportesController::class, 'panel'])->name('inicio');
        Route::get('reportes', [ReportesController::class, 'index'])->name('reportes.index');
        // Exportación (F4-R03, F4-R04): mismo filtro que la pantalla.
        Route::get('reportes/exportar/{formato}', [ReportesController::class, 'exportar'])->whereIn('formato', ['excel', 'pdf'])->middleware('throttle:10,1')->name('reportes.exportar');

        // Catálogo (F4-C01, F4-C03) y usuarios (F4-C02): listado en una página, formularios en modal.
        Route::resource('servicios', ServicioController::class)->only(['index', 'store', 'update', 'destroy']);
        Route::resource('cajas', CajaController::class)->only(['index', 'store', 'update', 'destroy']);
        Route::resource('usuarios', UsuarioController::class)->only(['index', 'store', 'update', 'destroy']);
        Route::post('cajas/{caja}/liberar', [CajaController::class, 'liberar'])->name('cajas.liberar');
        Route::put('usuarios/{usuario}/servicios', [UsuarioController::class, 'servicios'])->name('usuarios.servicios');

        // Pantalla TV (F4-D03, F4-D04).
        Route::get('tv', [PantallaTvController::class, 'edit'])->name('tv.edit');
        Route::put('tv/avisos', [PantallaTvController::class, 'avisos'])->name('tv.avisos');
        Route::post('tv/multimedia', [PantallaTvController::class, 'subir'])->name('tv.multimedia.subir');
        Route::put('tv/multimedia/{multimedia}', [PantallaTvController::class, 'actualizar'])->name('tv.multimedia.actualizar');
        Route::post('tv/multimedia/{multimedia}/orden', [PantallaTvController::class, 'ordenar'])->name('tv.multimedia.ordenar');
        Route::delete('tv/multimedia/{multimedia}', [PantallaTvController::class, 'destroy'])->name('tv.multimedia.eliminar');
        Route::get('tv/multimedia/{multimedia}', [PantallaTvController::class, 'ver'])->name('tv.multimedia.ver');

        // Sesiones abiertas (F4-A01) y turnos de hoy con reinicio de emergencia (F4-A02).
        Route::get('sesiones', [SesionesController::class, 'index'])->name('sesiones.index');
        Route::delete('sesiones/{usuario}', [SesionesController::class, 'destroy'])->name('sesiones.destroy');
        Route::post('sesiones/cerrar', [SesionesController::class, 'cerrarVarias'])->name('sesiones.cerrar');
        Route::get('turnos', [TurnosDelDiaController::class, 'index'])->name('turnos.index');
        Route::post('turnos/reiniciar', [TurnosDelDiaController::class, 'reiniciar'])->middleware('throttle:5,1')->name('turnos.reiniciar');

        // Papelera (ADR-13): lo eliminado, con quién y cuándo, y restaurarlo.
        Route::get('papelera', [PapeleraController::class, 'index'])->name('papelera.index');
        Route::post('papelera/{tipo}/{id}/restaurar', [PapeleraController::class, 'restaurar'])
            ->whereIn('tipo', ['usuarios', 'servicios', 'cajas', 'multimedia', 'turnos'])->whereNumber('id')->name('papelera.restaurar');

        // Panel de voz (F4-V03).
        Route::get('voz', [VozController::class, 'index'])->name('voz.index');
        Route::get('voz/anuncio', [VozController::class, 'anuncio'])->name('voz.anuncio');
        Route::post('voz/audios', [VozController::class, 'subir'])->middleware('throttle:30,1')->name('voz.subir');

        // Soporte (F4-A03).
        Route::get('soporte', [SoporteController::class, 'index'])->name('soporte.index');
        Route::post('soporte', [SoporteController::class, 'store'])->middleware('throttle:10,1')->name('soporte.store');
        Route::put('soporte/{solicitud}', [SoporteController::class, 'update'])->name('soporte.update');

        // Canal no presencial (F4-N01) y buzón de Gmail (F4-N02, bandera gmail_inbox).
        Route::get('no-presencial', [AdminNoPresencialController::class, 'index'])->name('no-presencial.index');
        Route::middleware('feature:gmail_inbox')->prefix('gmail')->name('gmail.')->group(function () {
            Route::post('conectar', [AdminNoPresencialController::class, 'conectar'])->name('conectar');
            Route::get('callback', [AdminNoPresencialController::class, 'callback'])->name('callback');
            Route::post('desconectar', [AdminNoPresencialController::class, 'desconectar'])->name('desconectar');
        });
    });

    Route::middleware('rol:Asesor')->prefix('asesor')->name('asesor.')->group(function () {
        // Estación (F4-C04): elegir y soltar caja.
        Route::get('/', [EstacionController::class, 'index'])->name('inicio');
        Route::post('/caja', [EstacionController::class, 'ocupar'])->name('caja.ocupar');
        Route::delete('/caja', [EstacionController::class, 'liberar'])->name('caja.liberar');

        // Llamado y atención (F4-Q06, F4-Q07): JSON (P-05).
        Route::post('/turnos/siguiente', [TurnoController::class, 'siguiente'])->name('turnos.siguiente');
        Route::post('/turnos/{turno}/atender', [TurnoController::class, 'atender'])->name('turnos.atender');
        Route::post('/turnos/{turno}/aplazar', [TurnoController::class, 'aplazar'])->name('turnos.aplazar');
        Route::post('/turnos/{turno}/volver-a-llamar', [TurnoController::class, 'volverALlamar'])->name('turnos.volver');
        Route::post('/turnos/especifico', [TurnoController::class, 'especifico'])->name('turnos.especifico');
        Route::post('/turnos/siguiente-general', [TurnoController::class, 'siguienteGeneral'])->middleware('feature:general_queue')->name('turnos.siguiente-general');
        Route::post('/turnos/{turno}/transferir', [TurnoController::class, 'transferir'])->middleware('feature:transfer')->name('turnos.transferir');

        // Historial y cifras del día (F4-Q12).
        Route::get('/historial', HistorialController::class)->name('historial');
        Route::post('/turnos/{turno}/rellamar', [TurnoController::class, 'rellamar'])->middleware('feature:recall')->name('turnos.rellamar');

        // Canal no presencial (F4-N01) y bandeja de Gmail (F4-N03, bandera gmail_inbox).
        Route::get('/no-presencial', [NoPresencialController::class, 'index'])->name('no-presencial.index');
        Route::post('/no-presencial/iniciar', [NoPresencialController::class, 'iniciar'])->name('no-presencial.iniciar');
        Route::post('/no-presencial/finalizar', [NoPresencialController::class, 'finalizar'])->name('no-presencial.finalizar');
        Route::middleware(['feature:gmail_inbox', 'throttle:60,1'])->prefix('no-presencial/correos')->name('no-presencial.')->group(function () {
            Route::get('/', [NoPresencialController::class, 'correos'])->name('correos');
            Route::get('/{correo}', [NoPresencialController::class, 'correo'])->where('correo', '[A-Za-z0-9_-]+')->name('correo');
            Route::get('/{correo}/adjuntos/{parte}', [NoPresencialController::class, 'adjunto'])->where(['correo' => '[A-Za-z0-9_-]+', 'parte' => '[0-9.]+'])->name('adjunto');
        });
    });
});

// Polling del tablero en vivo: no renueva la actividad, como el de la estación.
Route::middleware(['auth', 'sesion.unica:polling', 'rol:Administrador'])
    ->get('/admin/panel/estado', [ReportesController::class, 'estadoPanel'])
    ->name('admin.panel.estado');

// Polling de la estación: sesion.unica:polling no renueva la actividad (F0-04).
Route::middleware(['auth', 'sesion.unica:polling', 'rol:Asesor'])
    ->get('/asesor/estado', [TurnoController::class, 'estado'])
    ->name('asesor.estado');

// Referencia viva del sistema visual (F2-01): solo en local y pruebas, nunca en producción.
if (app()->environment('local', 'testing')) {
    Route::get('/_estilo', fn () => Inertia::render('Dev/Estilo'))->name('dev.estilo');
}
