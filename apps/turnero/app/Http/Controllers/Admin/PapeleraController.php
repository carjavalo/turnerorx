<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Auth\Models\User;
use App\Modules\Catalog\Actions\RestaurarServicio;
use App\Modules\Catalog\Models\Caja;
use App\Modules\Catalog\Models\Servicio;
use App\Modules\Display\Actions\RestaurarMultimedia;
use App\Modules\Display\Models\Multimedia;
use App\Modules\Queue\Actions\RestaurarTurno;
use App\Modules\Queue\Models\Turno;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Papelera (ADR-13): lo que se eliminó (usuarios, servicios, cajas, fotos y videos de la TV
 * y turnos), cuándo y quién lo hizo, con la opción de restaurarlo. Nada se borra de la base.
 */
final class PapeleraController extends Controller
{
    /** Turnos que se listan (los eliminados más recientes); el resto sigue en la base. */
    public const MAX_TURNOS = 200;

    public function index(): Response
    {
        $usuarios = User::onlyTrashed()->latest('deleted_at')->latest('id')->get();
        $servicios = Servicio::onlyTrashed()->with('padre')->latest('deleted_at')->latest('id')->get();
        $cajas = Caja::onlyTrashed()->latest('deleted_at')->latest('id')->get();
        $multimedia = Multimedia::onlyTrashed()->latest('deleted_at')->latest('id')->get();
        $turnos = Turno::onlyTrashed()->with('servicio')->latest('deleted_at')->latest('id')->limit(self::MAX_TURNOS)->get();

        $quienes = User::withTrashed()
            ->whereIn('id', collect([$usuarios, $servicios, $cajas, $multimedia, $turnos])->flatten()->pluck('eliminado_por')->filter()->unique())
            ->pluck('nombre_completo', 'id');
        $base = fn (Model $m): array => [
            'id' => $m->getKey(),
            'eliminado_en' => $m->getAttribute('deleted_at')?->toIso8601String(),
            'eliminado_por' => $quienes[$m->getAttribute('eliminado_por')] ?? null,
        ];
        $hoy = Carbon::today()->toDateString();

        return Inertia::render('Admin/Papelera/Index', [
            'usuarios' => $usuarios->map(fn (User $u) => [...$base($u), 'nombre' => $u->nombre_completo, 'detalle' => "{$u->nombre_usuario} · {$u->rol->value}"])->all(),
            'servicios' => $servicios->map(fn (Servicio $s) => [
                ...$base($s),
                'nombre' => $s->padre === null ? $s->nombre : "{$s->padre->nombre} · {$s->nombre}",
                'detalle' => $s->codigo === null ? 'Sin código' : "Código {$s->codigo}",
            ])->all(),
            'cajas' => $cajas->map(fn (Caja $c) => [...$base($c), 'nombre' => "Caja {$c->numero_caja}", 'detalle' => $c->nombre])->all(),
            'multimedia' => $multimedia->map(fn (Multimedia $m) => [...$base($m), 'nombre' => $m->nombre, 'detalle' => $m->tipo->value === 'video' ? 'Video' : 'Imagen'])->all(),
            'turnos' => $turnos->map(fn (Turno $t) => [
                ...$base($t),
                'nombre' => $t->codigo_completo,
                'detalle' => ($t->servicio->nombre ?? 'Servicio eliminado').' · '.Carbon::parse($t->fecha_operacion)->locale('es')->isoFormat('D [de] MMM').' · '.$t->estado->value,
                'restaurable' => $t->fecha_operacion === $hoy,
            ])->all(),
            'totalTurnos' => Turno::onlyTrashed()->count(),
            'maxTurnos' => self::MAX_TURNOS,
        ]);
    }

    public function restaurar(string $tipo, int $id, RestaurarServicio $servicio, RestaurarMultimedia $multimedia, RestaurarTurno $turno): RedirectResponse
    {
        $mensaje = match ($tipo) {
            'usuarios' => $this->restaurarUsuario($id),
            'cajas' => $this->restaurarCaja($id),
            'servicios' => 'Servicio «'.$servicio($id)->nombre.'» restaurado.',
            'multimedia' => '«'.$multimedia($id)->nombre.'» restaurado en la TV.',
            'turnos' => 'Turno '.$turno($id)->codigo_completo.' devuelto a la cola.',
            default => abort(404),
        };

        Inertia::flash('exito', $mensaje);

        return back();
    }

    private function restaurarUsuario(int $id): string
    {
        $usuario = User::onlyTrashed()->findOrFail($id);
        $usuario->restore();

        return "Usuario «{$usuario->nombre_usuario}» restaurado. Entra con su misma contraseña.";
    }

    private function restaurarCaja(int $id): string
    {
        $caja = Caja::onlyTrashed()->findOrFail($id);
        $caja->restore();

        return "Caja {$caja->numero_caja} restaurada.";
    }
}
