<?php

namespace App\Http\Controllers;

use App\Modules\Display\Services\EstadoTv;
use App\Shared\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Pantalla de TV de la sala de espera (F4-D01, F4-D02). Pública: el equipo de la TV no
 * inicia sesión. El estado se consulta por polling sin sesión ni cookies.
 */
final class TvController extends Controller
{
    public function index(EstadoTv $estado): Response
    {
        return Inertia::render('Tv/Pantalla', [
            'estado' => $estado->para(null),
            'sede' => (string) config('turnero.sede.nombre'),
        ]);
    }

    public function estado(Request $request, EstadoTv $estado): JsonResponse
    {
        $desde = $request->validate(['desde' => ['nullable', 'integer', 'min:0']])['desde'] ?? null;

        return ApiResponse::success($estado->para($desde === null ? null : (int) $desde));
    }
}
