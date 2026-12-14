<?php

namespace App\Http\Controllers\Asesor;

use App\Http\Controllers\Controller;
use App\Modules\Auth\Models\User;
use App\Modules\Catalog\Actions\LiberarCaja;
use App\Modules\Catalog\Actions\OcuparCaja;
use App\Modules\Catalog\Enums\EstadoCaja;
use App\Modules\Catalog\Enums\EstadoServicio;
use App\Modules\Catalog\Models\Caja;
use App\Modules\Catalog\Models\Servicio;
use App\Modules\Catalog\Services\OcupacionCajas;
use App\Modules\Queue\Actions\ReglasDeLlamado;
use App\Shared\Features\Feature;
use App\Shared\Features\FeatureFlags;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Estación del asesor (F4-C04): elegir caja, ver sus servicios y soltar la caja.
 * La cola y el llamado llegan con F4-Q06.
 */
final class EstacionController extends Controller
{
    public function index(Request $request, OcupacionCajas $ocupacion, ContextoAsesor $contexto, FeatureFlags $features): Response
    {
        $asesor = $this->asesor($request);
        $propia = $ocupacion->cajaDe($asesor, $request->session()->getId());

        $cajas = Caja::query()
            ->with('asesorActivo')
            ->where('estado', EstadoCaja::Activa->value)
            ->orderBy('numero_caja')
            ->get()
            ->map(function (Caja $c) use ($ocupacion, $propia): array {
                $ocupante = $c->id === $propia?->id ? null : $ocupacion->ocupante($c);

                return [
                    'id' => $c->id,
                    'numero_caja' => $c->numero_caja,
                    'nombre' => $c->nombre,
                    'ubicacion' => $c->ubicacion,
                    'ocupada_por' => $ocupante?->nombre_completo,
                ];
            })
            ->all();

        $servicios = Servicio::query()
            ->asignadosA($asesor)
            ->where('estado', EstadoServicio::Activo->value)
            ->with('padre')
            ->orderBy('nombre')
            ->get()
            ->map(fn (Servicio $s) => [
                'id' => $s->id,
                'nombre' => $s->nombre,
                'codigo' => $s->codigo,
                'grupo' => $s->padre?->nombre,
            ])
            ->all();

        return Inertia::render('Asesor/Inicio', [
            'caja' => $propia === null ? null : [
                'id' => $propia->id,
                'numero_caja' => $propia->numero_caja,
                'nombre' => $propia->nombre,
                'ubicacion' => $propia->ubicacion,
                'desde' => $propia->fecha_asignacion?->toIso8601String(),
            ],
            'cajas' => $cajas,
            'servicios' => $servicios,
            // Turno actual, cola y aplazados (F4-Q06); luego se actualiza por polling.
            'estacion' => $propia === null ? null : $contexto->estacion($asesor),
            // Transferir (F4-Q11): solo si la sede lo usa.
            'destinos' => $features->enabled(Feature::Transfer) ? $contexto->destinosTransferencia() : [],
        ]);
    }

    public function ocupar(Request $request, OcuparCaja $ocupar): RedirectResponse
    {
        $datos = $request->validate([
            'caja_id' => ['required', 'integer', Rule::exists('cajas', 'id')->withoutTrashed()],
        ], [], ['caja_id' => 'caja']);

        // Cambiar de caja con un turno llamado lo dejaría anunciado en la caja vieja.
        ReglasDeLlamado::exigirSinTurnoEnCurso($this->asesor($request)->id);

        $caja = $ocupar(
            $this->asesor($request),
            Caja::query()->findOrFail($datos['caja_id']),
            $request->session()->getId(),
            $request->ip(),
        );

        Inertia::flash('exito', "Está atendiendo en la caja {$caja->numero_caja}.");

        return redirect()->route('asesor.inicio');
    }

    public function liberar(Request $request, LiberarCaja $liberar): RedirectResponse
    {
        ReglasDeLlamado::exigirSinTurnoEnCurso($this->asesor($request)->id);

        if ($liberar->delAsesor($this->asesor($request)) > 0) {
            Inertia::flash('exito', 'Caja liberada.');
        }

        return redirect()->route('asesor.inicio');
    }

    private function asesor(Request $request): User
    {
        $usuario = $request->user();
        abort_unless($usuario instanceof User, 403);

        return $usuario;
    }
}
