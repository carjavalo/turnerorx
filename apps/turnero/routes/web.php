<?php

use App\Http\Controllers\Admin\CajaController;
use App\Http\Controllers\Admin\ServicioController;
use App\Http\Controllers\Admin\UsuarioController;
use App\Http\Controllers\Asesor\EstacionController;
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
// QR del ticket (F4-Q04): URL firmada que vence al terminar el día del turno.
Route::get('/seguimiento/{turno}', SeguimientoController::class)->middleware('signed')->name('seguimiento');

// TV de la sala (F4-D01, F4-D02): pública. El polling va sin sesión ni cookies (ligero, ADR-03).
Route::get('/tv', [TvController::class, 'index'])->name('tv');
Route::get('/tv/estado', [TvController::class, 'estado'])
    ->withoutMiddleware([StartSession::class, ShareErrorsFromSession::class, AddQueuedCookiesToResponse::class, PreventRequestForgery::class, HandleInertiaRequests::class])
    ->middleware('throttle:120,1')
    ->name('tv.estado');

Route::post('/logout', [LoginController::class, 'destroy'])->middleware('auth')->name('logout');

Route::middleware(['auth', 'sesion.unica'])->group(function () {
    Route::get('/', InicioController::class)->name('inicio');

    Route::middleware('rol:Administrador')->prefix('admin')->name('admin.')->group(function () {
        Route::get('/', fn () => Inertia::render('Admin/Inicio'))->name('inicio');

        // Catálogo (F4-C01, F4-C03) y usuarios (F4-C02): listado en una página, formularios en modal.
        Route::resource('servicios', ServicioController::class)->only(['index', 'store', 'update', 'destroy']);
        Route::resource('cajas', CajaController::class)->only(['index', 'store', 'update', 'destroy']);
        Route::resource('usuarios', UsuarioController::class)->only(['index', 'store', 'update', 'destroy']);
        Route::post('cajas/{caja}/liberar', [CajaController::class, 'liberar'])->name('cajas.liberar');
        Route::put('usuarios/{usuario}/servicios', [UsuarioController::class, 'servicios'])->name('usuarios.servicios');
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
        Route::post('/turnos/{turno}/rellamar', [TurnoController::class, 'rellamar'])->middleware('feature:recall')->name('turnos.rellamar');
    });
});

// Polling de la estación: sesion.unica:polling no renueva la actividad (F0-04).
Route::middleware(['auth', 'sesion.unica:polling', 'rol:Asesor'])
    ->get('/asesor/estado', [TurnoController::class, 'estado'])
    ->name('asesor.estado');

// Referencia viva del sistema visual (F2-01): solo en local y pruebas, nunca en producción.
if (app()->environment('local', 'testing')) {
    Route::get('/_estilo', fn () => Inertia::render('Dev/Estilo'))->name('dev.estilo');
}
