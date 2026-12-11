<?php

namespace App\Http\Controllers\Asesor;

use App\Http\Controllers\Controller;
use App\Modules\Queue\Actions\AplazarTurno;
use App\Modules\Queue\Actions\AtenderTurno;
use App\Modules\Queue\Actions\LlamarEspecifico;
use App\Modules\Queue\Actions\LlamarSiguiente;
use App\Modules\Queue\Actions\Rellamar;
use App\Modules\Queue\Actions\VolverALlamar;
use App\Modules\Queue\Models\Turno;
use App\Modules\Queue\Services\EstadoEstacion;
use App\Shared\Exceptions\BusinessRuleException;
use App\Shared\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Acciones de la estación del asesor (F4-Q06, F4-Q07), por JSON (P-05). Todas responden
 * con el estado actualizado de la estación, el mismo que entrega el polling.
 */
final class TurnoController extends Controller
{
    public function __construct(
        private readonly ContextoAsesor $contexto,
        private readonly EstadoEstacion $estado,
    ) {}

    /**
     * Polling (sesion.unica:polling): no renueva la actividad.
     */
    public function estado(Request $request): JsonResponse
    {
        return ApiResponse::success($this->estadoDe($request));
    }

    public function siguiente(Request $request, LlamarSiguiente $llamar): JsonResponse
    {
        $datos = $request->validate([
            'servicios' => ['required', 'array', 'min:1'],
            'servicios.*' => ['integer'],
        ]);
        $asesor = $this->contexto->asesor($request);
        $permitidos = $this->contexto->serviciosLlamables($asesor);
        $pedidos = array_values(array_unique(array_map('intval', $datos['servicios'])));

        if (array_diff($pedidos, $permitidos) !== []) {
            throw new BusinessRuleException('Solo puede llamar turnos de los servicios que tiene asignados.', 'servicio_no_asignado');
        }

        $turno = $llamar($asesor->id, $this->contexto->exigirCaja($request), $pedidos);

        return $this->responder($request, "Llamando el turno {$turno->codigo_completo}.");
    }

    public function especifico(Request $request, LlamarEspecifico $llamar): JsonResponse
    {
        $datos = $request->validate(['codigo' => ['required', 'string', 'max:20']]);
        $asesor = $this->contexto->asesor($request);
        $turno = $llamar($asesor->id, $this->contexto->exigirCaja($request), $datos['codigo'], $this->contexto->serviciosLlamables($asesor));

        return $this->responder($request, "Llamando el turno {$turno->codigo_completo}.");
    }

    public function rellamar(Request $request, Turno $turno, Rellamar $rellamar): JsonResponse
    {
        $rellamar($this->contexto->asesor($request)->id, $this->contexto->exigirCaja($request), $turno);

        return $this->responder($request, "Anunciando otra vez el turno {$turno->codigo_completo}.");
    }

    public function atender(Request $request, Turno $turno, AtenderTurno $atender): JsonResponse
    {
        $atender($this->contexto->asesor($request)->id, $turno);

        return $this->responder($request, "Turno {$turno->codigo_completo} atendido.");
    }

    public function aplazar(Request $request, Turno $turno, AplazarTurno $aplazar): JsonResponse
    {
        $aplazar($this->contexto->asesor($request)->id, $turno);

        return $this->responder($request, "Turno {$turno->codigo_completo} aplazado.");
    }

    public function volverALlamar(Request $request, Turno $turno, VolverALlamar $volver): JsonResponse
    {
        $asesor = $this->contexto->asesor($request);
        $volver($asesor->id, $this->contexto->exigirCaja($request), $turno, $this->contexto->serviciosLlamables($asesor));

        return $this->responder($request, "Llamando de nuevo el turno {$turno->codigo_completo}.");
    }

    private function responder(Request $request, string $mensaje): JsonResponse
    {
        return ApiResponse::success($this->estadoDe($request), $mensaje);
    }

    /**
     * @return array<string, mixed>
     */
    private function estadoDe(Request $request): array
    {
        $asesor = $this->contexto->asesor($request);

        return $this->estado->para($asesor->id, $this->contexto->serviciosLlamables($asesor));
    }
}
