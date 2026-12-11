<?php

use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\InicioController;
use Illuminate\Support\Facades\Route;

/*
| Las respuestas de texto de /login, /admin y /asesor son provisionales: las
| reemplazan las pantallas Inertia de F2-03 (login) y F2-02 (layouts por rol).
*/

Route::middleware('guest')->group(function () {
    Route::get('/login', fn () => response('Pantalla de inicio de sesión pendiente (F2-03).'))->name('login');
    Route::post('/login', [LoginController::class, 'store'])->name('login.store');
});

Route::post('/logout', [LoginController::class, 'destroy'])->middleware('auth')->name('logout');

Route::middleware(['auth', 'sesion.unica'])->group(function () {
    Route::get('/', InicioController::class)->name('inicio');

    Route::middleware('rol:Administrador')->prefix('admin')->name('admin.')->group(function () {
        Route::get('/', fn () => response('Panel de administración pendiente (F2-02).'))->name('inicio');
    });

    Route::middleware('rol:Asesor')->prefix('asesor')->name('asesor.')->group(function () {
        Route::get('/', fn () => response('Estación del asesor pendiente (F2-02).'))->name('inicio');
    });
});
