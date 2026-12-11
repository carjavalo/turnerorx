<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Auth\Enums\Rol;
use App\Modules\Auth\Models\User;
use App\Modules\Catalog\Models\Servicio;
use App\Modules\Reporting\Services\MetricasTurnos;
use App\Modules\Reporting\Services\PanelEnVivo;
use App\Modules\Reporting\Support\FiltroReporte;
use App\Shared\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Tablero en vivo (panel del administrador) y reportes históricos (F4-R01, F4-R02).
 */
final class ReportesController extends Controller
{
    public function panel(PanelEnVivo $panel): Response
    {
        return Inertia::render('Admin/Inicio', ['panel' => $panel->estado()]);
    }

    public function estadoPanel(PanelEnVivo $panel): JsonResponse
    {
        return ApiResponse::success($panel->estado());
    }

    public function index(Request $request, MetricasTurnos $metricas): Response
    {
        $filtro = $this->filtro($request);

        return Inertia::render('Admin/Reportes/Index', [
            'filtro' => [
                'desde' => $filtro->desde->toDateString(),
                'hasta' => $filtro->hasta->toDateString(),
                'servicios' => $filtro->servicios,
                'asesores' => $filtro->asesores,
            ],
            'opciones' => [
                'servicios' => Servicio::query()->with('padre')->whereNotNull('codigo')->orderBy('orden')->orderBy('nombre')->get()
                    ->map(fn (Servicio $s) => ['id' => $s->id, 'nombre' => $s->padre === null ? $s->nombre : "{$s->padre->nombre} · {$s->nombre}"])->values(),
                'asesores' => User::query()->where('rol', Rol::Asesor->value)->orderBy('nombre_completo')->get(['id', 'nombre_completo'])
                    ->map(fn (User $u) => ['id' => $u->id, 'nombre' => $u->nombre_completo])->values(),
            ],
            'metricas' => $metricas->calcular($filtro),
        ]);
    }

    private function filtro(Request $request): FiltroReporte
    {
        $datos = $request->validate([
            'desde' => ['nullable', 'date_format:Y-m-d'],
            'hasta' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:desde'],
            'servicios' => ['nullable', 'array'],
            'servicios.*' => ['integer'],
            'asesores' => ['nullable', 'array'],
            'asesores.*' => ['integer'],
        ]);
        $hasta = isset($datos['hasta']) ? Carbon::parse($datos['hasta']) : Carbon::today();
        $desde = isset($datos['desde']) ? Carbon::parse($datos['desde']) : $hasta->copy()->subDays(6);
        if ($desde->diffInDays($hasta) >= FiltroReporte::MAX_DIAS) {
            $desde = $hasta->copy()->subDays(FiltroReporte::MAX_DIAS - 1);
        }

        return new FiltroReporte(
            $desde->startOfDay(),
            $hasta->startOfDay(),
            array_values(array_map('intval', $datos['servicios'] ?? [])),
            array_values(array_map('intval', $datos['asesores'] ?? [])),
        );
    }
}
