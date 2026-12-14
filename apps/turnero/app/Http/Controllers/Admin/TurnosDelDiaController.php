<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Auth\Models\User;
use App\Modules\Catalog\Models\Servicio;
use App\Modules\Queue\Actions\ReiniciarTurnosDelDia;
use App\Modules\Queue\Enums\AlcanceReinicio;
use App\Modules\Queue\Enums\EstadoTurno;
use App\Modules\Queue\Enums\Prioridad;
use App\Modules\Queue\Models\Turno;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Turnos de hoy con filtros (F4-A02, `AdminController::turnos` del heredado) y el
 * reinicio de emergencia.
 */
final class TurnosDelDiaController extends Controller
{
    public const POR_PAGINA = 50;

    public function index(Request $request, ReiniciarTurnosDelDia $reinicio): Response
    {
        $filtro = $request->validate([
            'estado' => ['nullable', Rule::enum(EstadoTurno::class)],
            'servicio' => ['nullable', 'integer'],
            'buscar' => ['nullable', 'string', 'max:20'],
        ]);
        $hoy = Carbon::today()->toDateString();
        $servicios = Servicio::query()->with('padre')->orderBy('nombre')->get();
        $nombres = $servicios->mapWithKeys(fn (Servicio $s) => [$s->id => $s->padre === null ? $s->nombre : "{$s->padre->nombre} · {$s->nombre}"]);
        $asesores = User::withTrashed()->pluck('nombre_completo', 'id');

        $turnos = Turno::query()
            ->with('caja')
            ->delDia($hoy)
            ->when($filtro['estado'] ?? null, fn (Builder $q, string $e) => $q->where('estado', $e))
            ->when($filtro['servicio'] ?? null, fn (Builder $q, int|string $s) => $q->where('servicio_id', (int) $s))
            ->when($filtro['buscar'] ?? null, function (Builder $q, string $b): void {
                // «AC-12», «ac12» o «12»: letras al código, dígitos al número.
                $letras = strtoupper((string) preg_replace('/[^A-Za-z]/', '', $b));
                $digitos = (string) preg_replace('/\D/', '', $b);
                $q->when($letras !== '', fn (Builder $q) => $q->where('codigo', $letras))
                    ->when($digitos !== '', fn (Builder $q) => $q->where('numero', (int) $digitos));
            })
            ->orderByDesc('fecha_creacion')
            ->orderByDesc('id')
            ->paginate(self::POR_PAGINA)
            ->withQueryString()
            ->through(fn (Turno $t) => [
                'id' => $t->id,
                'codigo' => $t->codigo_completo,
                'servicio' => $nombres[$t->servicio_id] ?? '',
                'transferido_desde' => $t->servicio_origen_id !== $t->servicio_id ? ($nombres[$t->servicio_origen_id] ?? '') : null,
                'estado' => $t->estado->value,
                'prioritario' => $t->prioridad >= Prioridad::UMBRAL_PRIORITARIA,
                'asesor' => $t->asesor_id === null ? null : ($asesores[$t->asesor_id] ?? null),
                'caja' => $t->caja?->numero_caja,
                'sacado' => $t->fecha_creacion->toIso8601String(),
                'llamado' => $t->fecha_llamado?->toIso8601String(),
                'finalizado' => $t->fecha_finalizacion?->toIso8601String(),
            ]);

        $conteo = Turno::query()->delDia($hoy)->selectRaw('estado, count(*) as total')->groupBy('estado')->pluck('total', 'estado');

        return Inertia::render('Admin/Turnos/Index', [
            'turnos' => $turnos,
            'filtro' => ['estado' => $filtro['estado'] ?? null, 'servicio' => isset($filtro['servicio']) ? (int) $filtro['servicio'] : null, 'buscar' => $filtro['buscar'] ?? ''],
            'conteo' => collect(EstadoTurno::cases())->mapWithKeys(fn (EstadoTurno $e) => [$e->value => (int) ($conteo[$e->value] ?? 0)]),
            'servicios' => $servicios->map(fn (Servicio $s) => [
                'id' => $s->id,
                'nombre' => $nombres[$s->id],
                'turnos_hoy' => $reinicio->cuantos(AlcanceReinicio::Servicio, $s->id),
            ])->filter(fn (array $s) => $s['turnos_hoy'] > 0)->values(),
            'reinicio' => [
                'pendientes' => $reinicio->cuantos(AlcanceReinicio::Pendientes, null),
                'todos' => $reinicio->cuantos(AlcanceReinicio::Todos, null),
            ],
        ]);
    }

    public function reiniciar(Request $request, ReiniciarTurnosDelDia $reiniciar): RedirectResponse
    {
        $datos = $request->validate([
            'alcance' => ['required', Rule::enum(AlcanceReinicio::class)],
            'servicio_id' => ['nullable', 'required_if:alcance,servicio', 'integer', Rule::exists('servicios', 'id')->withoutTrashed()],
            'confirmacion' => ['required', 'in:REINICIAR'],
        ], [
            'confirmacion.in' => 'Escriba REINICIAR para confirmar.',
            'confirmacion.required' => 'Escriba REINICIAR para confirmar.',
            'servicio_id.required_if' => 'Elija el servicio.',
        ]);
        $alcance = AlcanceReinicio::from($datos['alcance']);
        /** @var User $yo */
        $yo = $request->user();

        $borrados = $reiniciar($alcance, $alcance === AlcanceReinicio::Servicio ? (int) $datos['servicio_id'] : null, $yo->id);
        Inertia::flash('exito', $borrados === 1 ? 'Se borró 1 turno. Queda en la Papelera y en el historial.' : "Se borraron {$borrados} turnos. Quedan en la Papelera y en el historial.");

        return redirect()->route('admin.turnos.index');
    }
}
