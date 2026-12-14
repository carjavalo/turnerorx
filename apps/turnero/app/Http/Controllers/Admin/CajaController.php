<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\CajaRequest;
use App\Modules\Catalog\Actions\EliminarCaja;
use App\Modules\Catalog\Actions\GuardarCaja;
use App\Modules\Catalog\Actions\LiberarCaja;
use App\Modules\Catalog\Models\Caja;
use App\Modules\Catalog\Services\OcupacionCajas;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Administración de cajas (F4-C03).
 */
final class CajaController extends Controller
{
    public function index(OcupacionCajas $ocupacion): Response
    {
        return Inertia::render('Admin/Cajas/Index', [
            'cajas' => Caja::query()->with('asesorActivo')->orderBy('numero_caja')->get()->map(function (Caja $c) use ($ocupacion): array {
                $ocupante = $ocupacion->ocupante($c);

                return [
                    'id' => $c->id,
                    'nombre' => $c->nombre,
                    'descripcion' => $c->descripcion,
                    'ubicacion' => $c->ubicacion,
                    'numero_caja' => $c->numero_caja,
                    'estado' => $c->estado->value,
                    'ocupada_por' => $ocupante?->nombre_completo,
                    'ocupada_desde' => $ocupante === null ? null : $c->fecha_asignacion?->toIso8601String(),
                ];
            })->all(),
        ]);
    }

    public function store(CajaRequest $request, GuardarCaja $guardar): RedirectResponse
    {
        /** @var array{nombre: string, estado: string, numero_caja: int} $datos */
        $datos = $request->validated();
        $caja = $guardar($datos);

        Inertia::flash('exito', "Caja {$caja->numero_caja} creada.");

        return back();
    }

    public function update(CajaRequest $request, Caja $caja, GuardarCaja $guardar): RedirectResponse
    {
        /** @var array{nombre: string, estado: string, numero_caja: int} $datos */
        $datos = $request->validated();
        $guardar($datos, $caja);

        Inertia::flash('exito', "Caja {$caja->numero_caja} actualizada.");

        return back();
    }

    public function destroy(Caja $caja, EliminarCaja $eliminar): RedirectResponse
    {
        $eliminar($caja);

        Inertia::flash('exito', "Caja {$caja->numero_caja} eliminada. Si fue un error, restáurela desde la Papelera.");

        return back();
    }

    /**
     * El administrador suelta una caja (p. ej. un asesor que se fue sin salir). Si ese asesor
     * sigue conectado, tendrá que elegir caja de nuevo.
     */
    public function liberar(Caja $caja, LiberarCaja $liberar): RedirectResponse
    {
        $liberar($caja);

        Inertia::flash('exito', "Caja {$caja->numero_caja} liberada.");

        return back();
    }
}
