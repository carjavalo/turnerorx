<?php

namespace App\Http\Controllers\Asesor;

use App\Http\Controllers\Controller;
use App\Modules\NonPresencial\Actions\FinalizarSesionNoPresencial;
use App\Modules\NonPresencial\Actions\IniciarSesionNoPresencial;
use App\Modules\NonPresencial\Gmail\ClienteGmail;
use App\Modules\NonPresencial\Services\EstadoNoPresencial;
use App\Modules\Queue\Actions\ReglasDeLlamado;
use App\Shared\Exceptions\BusinessRuleException;
use App\Shared\Features\Feature;
use App\Shared\Features\FeatureFlags;
use App\Shared\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Canal no presencial del asesor (F4-N01, F4-N03), como en Fisiatría. Sin buzón conectado
 * el asesor escribe la actividad; con la bandera `gmail_inbox` y el buzón conectado, toma
 * un correo de la bandeja compartida. Mientras tanto no puede llamar turnos.
 */
final class NoPresencialController extends Controller
{
    public function __construct(
        private readonly ContextoAsesor $contexto,
        private readonly EstadoNoPresencial $estado,
        private readonly ClienteGmail $gmail,
        private readonly FeatureFlags $features,
    ) {}

    public function index(Request $request): Response
    {
        $asesor = $this->contexto->asesor($request);

        return Inertia::render('Asesor/NoPresencial', [
            'tieneCaja' => $this->contexto->caja($request) !== null,
            'estado' => $this->estado->delAsesor($asesor->id),
            'bandeja' => $this->conBandeja(),
        ]);
    }

    public function iniciar(Request $request, IniciarSesionNoPresencial $iniciar): JsonResponse
    {
        $asesor = $this->contexto->asesor($request);
        $this->contexto->exigirCaja($request);
        if (ReglasDeLlamado::turnoEnCurso($asesor->id) !== null) {
            throw new BusinessRuleException('Termine o aplace el turno que está atendiendo antes de salir de la ventanilla.', 'turno_en_curso');
        }

        if ($this->conBandeja()) {
            $datos = $request->validate([
                'correo' => ['required', 'string', 'max:128', 'regex:/^[A-Za-z0-9_-]+$/'],
                'nota' => ['nullable', 'string', 'max:250'],
            ]);
            $correo = $this->gmail->correo($datos['correo']);
            $actividad = "Correo: {$correo['asunto']} ({$correo['remitente']})".(filled($datos['nota'] ?? null) ? ' — Nota: '.trim($datos['nota']) : '');
            $iniciar($asesor, $actividad, $correo);
        } else {
            $datos = $request->validate(['actividad' => ['required', 'string', 'max:500']]);
            $iniciar($asesor, trim($datos['actividad']));
        }

        return ApiResponse::success($this->estado->delAsesor($asesor->id), 'Actividad no presencial iniciada. No recibirá turnos hasta que la finalice.');
    }

    public function finalizar(Request $request, FinalizarSesionNoPresencial $finalizar): JsonResponse
    {
        $asesor = $this->contexto->asesor($request);
        $sesion = $finalizar($asesor->id);
        $minutos = intdiv((int) $sesion->duracion_segundos, 60);

        return ApiResponse::success(
            $this->estado->delAsesor($asesor->id),
            'Volvió a la ventanilla. La actividad duró '.($minutos < 1 ? 'menos de un minuto' : "{$minutos} min").'.',
        );
    }

    /**
     * Bandeja de entrada compartida, con el estado de atención de cada correo.
     */
    public function correos(Request $request): JsonResponse
    {
        $datos = $request->validate(['buscar' => ['nullable', 'string', 'max:120'], 'refrescar' => ['nullable', 'boolean']]);
        $correos = $this->gmail->bandeja($datos['buscar'] ?? null, (bool) ($datos['refrescar'] ?? false));

        return ApiResponse::success($this->estado->marcarCorreos($correos, $this->contexto->asesor($request)->id));
    }

    public function correo(Request $request, string $correo): JsonResponse
    {
        [$marcado] = $this->estado->marcarCorreos([$this->gmail->correo($correo)], $this->contexto->asesor($request)->id);

        return ApiResponse::success($marcado);
    }

    public function adjunto(string $correo, string $parte): HttpResponse
    {
        $adjunto = $this->gmail->adjunto($correo, $parte);
        $nombre = str_replace(['"', '\\', "\r", "\n"], '', basename($adjunto['nombre'])) ?: 'adjunto';

        return response($adjunto['contenido'], 200, [
            'Content-Type' => $adjunto['mime'],
            'Content-Disposition' => 'attachment; filename="'.$nombre.'"; filename*=UTF-8\'\''.rawurlencode($nombre),
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    private function conBandeja(): bool
    {
        return $this->features->enabled(Feature::GmailInbox) && $this->gmail->conectado();
    }
}
