<?php

namespace App\Http\Controllers;

use App\Modules\Catalog\Enums\EstadoServicio;
use App\Modules\Catalog\Models\Servicio;
use App\Modules\Queue\Actions\EmitirTurno;
use App\Modules\Queue\Enums\Prioridad;
use App\Modules\Queue\Support\CodigoQr;
use App\Shared\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Kiosko de turnos (F4-Q03). Es público, como el atril del heredado: la pantalla se carga
 * con Inertia y la emisión va por JSON para no recargar la página.
 */
final class KioskoController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Kiosko/Inicio', [
            'servicios' => $this->menu(),
            'imprimir' => (bool) config('turnero.kiosko.imprimir'),
        ]);
    }

    public function store(Request $request, EmitirTurno $emitir): JsonResponse
    {
        $datos = $request->validate([
            'servicio_id' => ['required', 'integer', Rule::exists('servicios', 'id')->withoutTrashed()],
            'prioridad' => ['nullable', Rule::in(['normal', 'prioritaria'])],
        ], [], ['servicio_id' => 'servicio', 'prioridad' => 'tipo de atención']);

        $servicio = Servicio::query()->with('padre')->findOrFail($datos['servicio_id']);
        $prioridad = ($datos['prioridad'] ?? 'normal') === 'prioritaria' ? Prioridad::Prioritaria : Prioridad::Normal;

        $turno = $emitir($servicio, $prioridad);
        $seguimiento = URL::temporarySignedRoute(
            'seguimiento',
            Carbon::parse($turno->fecha_operacion)->endOfDay(),
            ['turno' => $turno->id],
        );

        return ApiResponse::success([
            'id' => $turno->id,
            'codigo' => $turno->codigo_completo,
            'servicio' => $servicio->padre === null ? $servicio->nombre : "{$servicio->padre->nombre} · {$servicio->nombre}",
            'prioritario' => $turno->esPrioritario(),
            'emitido' => $turno->fecha_creacion->toIso8601String(),
            'seguimiento' => $seguimiento,
            'qr' => CodigoQr::svg($seguimiento),
        ], "Turno {$turno->codigo_completo} emitido.", 201);
    }

    /**
     * Servicios activos donde se puede pedir turno: los que no tienen subservicios y tienen
     * código, y los que agrupan al menos un subservicio así.
     *
     * @return list<array<string, mixed>>
     */
    private function menu(): array
    {
        $activo = EstadoServicio::Activo->value;
        $emitible = fn (Servicio $s): bool => $s->codigo !== null && $s->codigo !== '';
        $opcion = fn (Servicio $s): array => [
            'id' => $s->id,
            'nombre' => $s->nombre,
            'descripcion' => $s->descripcion,
            'pregunta_prioridad' => $s->requiere_priorizacion,
        ];

        return Servicio::query()
            ->principales()
            ->where('estado', $activo)
            ->with(['subservicios' => fn ($q) => $q->where('estado', $activo)])
            ->orderBy('orden')
            ->orderBy('nombre')
            ->get()
            ->map(function (Servicio $s) use ($emitible, $opcion): ?array {
                if ($s->subservicios->isEmpty()) {
                    return $emitible($s) ? [...$opcion($s), 'subservicios' => []] : null;
                }

                $subs = $s->subservicios->filter($emitible)->map($opcion)->values()->all();

                return $subs === [] ? null : [...$opcion($s), 'pregunta_prioridad' => false, 'subservicios' => $subs];
            })
            ->filter()
            ->values()
            ->all();
    }
}
