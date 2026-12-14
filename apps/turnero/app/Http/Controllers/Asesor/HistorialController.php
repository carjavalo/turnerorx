<?php

namespace App\Http\Controllers\Asesor;

use App\Http\Controllers\Controller;
use App\Modules\Queue\Services\HistorialAsesor;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Historial y cifras del asesor por día (F4-Q12). Solo lo suyo; se puede mirar hasta
 * 31 días atrás.
 */
final class HistorialController extends Controller
{
    public const DIAS_ATRAS = 31;

    public function __invoke(Request $request, ContextoAsesor $contexto, HistorialAsesor $historial): Response
    {
        $hoy = Carbon::now()->toDateString();
        $desde = Carbon::now()->subDays(self::DIAS_ATRAS)->toDateString();
        $dia = $request->validate([
            'dia' => ['nullable', 'date_format:Y-m-d', "after_or_equal:{$desde}", "before_or_equal:{$hoy}"],
        ])['dia'] ?? $hoy;

        return Inertia::render('Asesor/Historial', [
            ...$historial->para($contexto->asesor($request)->id, $dia),
            'limites' => ['desde' => $desde, 'hasta' => $hoy],
        ]);
    }
}
