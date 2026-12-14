<?php

namespace App\Http\Controllers;

use App\Modules\Display\Models\Multimedia;
use App\Modules\Display\Services\EstadoTv;
use App\Shared\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Pantalla de TV de la sala de espera (F4-D01 a F4-D04). Pública: el equipo de la TV no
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

    /**
     * Archivo de multimedia activo. Admite rangos (los videos se pueden adelantar) y la TV
     * lo guarda en caché: la URL cambia cuando el archivo se edita.
     */
    public function multimedia(Multimedia $multimedia): BinaryFileResponse
    {
        abort_unless($multimedia->activo, 404);
        $disco = Storage::disk(Multimedia::DISCO);
        abort_unless($disco->exists($multimedia->archivo), 404);

        return response()->file($disco->path($multimedia->archivo), [
            'Content-Type' => $multimedia->mime,
            'Cache-Control' => 'public, max-age=604800, immutable',
        ]);
    }
}
