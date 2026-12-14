<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Auth\Enums\Rol;
use App\Modules\Auth\Models\User;
use App\Modules\Catalog\Models\Servicio;
use App\Modules\Reporting\Exports\ReporteExcel;
use App\Modules\Reporting\Exports\ReportePdf;
use App\Modules\Reporting\Services\MetricasTurnos;
use App\Modules\Reporting\Services\PanelEnVivo;
use App\Modules\Reporting\Support\FiltroReporte;
use App\Shared\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * Tablero en vivo (panel del administrador) y reportes históricos (F4-R01, F4-R02).
 */
final class ReportesController extends Controller
{
    /** Correos del canal no presencial que se listan en la página (los más recientes). */
    public const MAX_CORREOS = 100;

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
            // La página muestra los últimos correos; el Excel los trae todos.
            'metricas' => $metricas->calcular($filtro, maxCorreos: self::MAX_CORREOS),
        ]);
    }

    /**
     * Descarga el reporte del mismo filtro en Excel (F4-R04) o PDF (F4-R03).
     */
    public function exportar(Request $request, string $formato, ReporteExcel $excel, ReportePdf $pdf): SymfonyResponse
    {
        $filtro = $this->filtro($request);
        $legibles = $this->filtrosLegibles($filtro);
        $nombre = "reporte-turnos_{$filtro->desde->toDateString()}_{$filtro->hasta->toDateString()}";

        if ($formato === 'pdf') {
            return response($pdf->generar($filtro, $legibles), 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => "attachment; filename=\"{$nombre}.pdf\"",
            ]);
        }

        $archivo = tempnam(sys_get_temp_dir(), 'rep');
        $excel->guardar($filtro, $legibles, (string) $archivo);

        return response()->download((string) $archivo, "{$nombre}.xlsx", [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend();
    }

    /**
     * @return array<string, string>
     */
    private function filtrosLegibles(FiltroReporte $filtro): array
    {
        $legibles = [];
        if ($filtro->servicios !== []) {
            $legibles['Servicios'] = Servicio::query()->whereKey($filtro->servicios)->orderBy('nombre')->pluck('nombre')->implode(', ');
        }
        if ($filtro->asesores !== []) {
            $legibles['Asesores'] = User::query()->whereKey($filtro->asesores)->orderBy('nombre_completo')->pluck('nombre_completo')->implode(', ');
        }

        return $legibles;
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
