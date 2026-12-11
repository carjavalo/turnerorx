<?php

use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\InicioController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::middleware('guest')->group(function () {
    Route::get('/login', fn () => Inertia::render('Auth/Login'))->name('login');
    Route::post('/login', [LoginController::class, 'store'])->name('login.store');
});

Route::post('/logout', [LoginController::class, 'destroy'])->middleware('auth')->name('logout');

Route::middleware(['auth', 'sesion.unica'])->group(function () {
    Route::get('/', InicioController::class)->name('inicio');

    Route::middleware('rol:Administrador')->prefix('admin')->name('admin.')->group(function () {
        Route::get('/', fn () => Inertia::render('Admin/Inicio'))->name('inicio');
    });

    Route::middleware('rol:Asesor')->prefix('asesor')->name('asesor.')->group(function () {
        Route::get('/', fn () => Inertia::render('Asesor/Inicio'))->name('inicio');
    });
});

// Referencia viva del sistema visual (F2-01): solo en local y pruebas, nunca en producción.
if (app()->environment('local', 'testing')) {
    Route::get('/_estilo', fn () => Inertia::render('Dev/Estilo'))->name('dev.estilo');
}
