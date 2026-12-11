<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\CajaRequest;
use App\Modules\Catalog\Actions\GuardarCaja;
use App\Modules\Catalog\Models\Caja;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Administración de cajas (F4-C03).
 */
final class CajaController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Admin/Cajas/Index', [
            'cajas' => Caja::query()->orderBy('numero_caja')->get()->map(fn (Caja $c) => [
                'id' => $c->id,
                'nombre' => $c->nombre,
                'descripcion' => $c->descripcion,
                'ubicacion' => $c->ubicacion,
                'numero_caja' => $c->numero_caja,
                'estado' => $c->estado->value,
            ])->all(),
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

    public function destroy(Caja $caja): RedirectResponse
    {
        $caja->delete();

        Inertia::flash('exito', "Caja {$caja->numero_caja} eliminada.");

        return back();
    }
}
