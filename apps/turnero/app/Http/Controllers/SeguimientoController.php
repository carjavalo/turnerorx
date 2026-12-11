<?php

namespace App\Http\Controllers;

use App\Modules\Display\Services\EstadoSeguimiento;
use App\Modules\Queue\Models\Turno;
use App\Shared\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\URL;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Seguimiento del turno en el celular (F4-Q04, F4-D05). Las URL van firmadas y vencen al
 * terminar el día del turno: no se pueden recorrer otros turnos cambiando el número.
 */
final class SeguimientoController extends Controller
{
    public function show(Request $request, Turno $turno, EstadoSeguimiento $estado): Response
    {
        $vence = (int) $request->query('expires', (string) Carbon::parse($turno->fecha_operacion)->endOfDay()->timestamp);

        return Inertia::render('Seguimiento/Turno', [
            'turno' => $estado->para($turno),
            // Misma vigencia que el enlace del QR.
            'consulta' => URL::temporarySignedRoute('seguimiento.estado', Carbon::createFromTimestamp($vence), ['turno' => $turno->id], absolute: false),
        ]);
    }

    /**
     * Polling del celular: sin sesión ni cookies.
     */
    public function estado(Turno $turno, EstadoSeguimiento $estado): JsonResponse
    {
        return ApiResponse::success($estado->para($turno));
    }
}
