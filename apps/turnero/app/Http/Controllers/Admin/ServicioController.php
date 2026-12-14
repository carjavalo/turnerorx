<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ServicioRequest;
use App\Modules\Catalog\Actions\EliminarServicio;
use App\Modules\Catalog\Actions\GuardarServicio;
use App\Modules\Catalog\Models\Servicio;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Administración de servicios y subservicios (F4-C01).
 */
final class ServicioController extends Controller
{
    public function index(): Response
    {
        $principales = Servicio::query()
            ->principales()
            ->with('subservicios')
            ->orderBy('orden')
            ->orderBy('nombre')
            ->get();

        return Inertia::render('Admin/Servicios/Index', [
            'servicios' => $principales->map(fn (Servicio $s) => [
                ...$this->datos($s),
                'subservicios' => $s->subservicios->map(fn (Servicio $sub) => $this->datos($sub))->all(),
            ])->all(),
        ]);
    }

    public function store(ServicioRequest $request, GuardarServicio $guardar): RedirectResponse
    {
        /** @var array{nombre: string, nivel: string, estado: string} $datos */
        $datos = $request->validated();
        $servicio = $guardar($datos);

        Inertia::flash('exito', "Servicio «{$servicio->nombre}» creado.");

        return back();
    }

    public function update(ServicioRequest $request, Servicio $servicio, GuardarServicio $guardar): RedirectResponse
    {
        /** @var array{nombre: string, nivel: string, estado: string} $datos */
        $datos = $request->validated();
        $guardar($datos, $servicio);

        Inertia::flash('exito', "Servicio «{$servicio->nombre}» actualizado.");

        return back();
    }

    public function destroy(Servicio $servicio, EliminarServicio $eliminar): RedirectResponse
    {
        $eliminar($servicio);

        Inertia::flash('exito', "Servicio «{$servicio->nombre}» eliminado. Si fue un error, restáurelo desde la Papelera.");

        return back();
    }

    /**
     * @return array<string, mixed>
     */
    private function datos(Servicio $s): array
    {
        return [
            'id' => $s->id,
            'nombre' => $s->nombre,
            'descripcion' => $s->descripcion,
            'nivel' => $s->nivel->value,
            'servicio_padre_id' => $s->servicio_padre_id,
            'estado' => $s->estado->value,
            'codigo' => $s->codigo,
            'orden' => $s->orden,
            'ocultar_turno' => $s->ocultar_turno,
            'requiere_priorizacion' => $s->requiere_priorizacion,
        ];
    }
}
