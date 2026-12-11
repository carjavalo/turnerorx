<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Auth\Actions\CerrarSesionDeUsuario;
use App\Modules\Auth\Models\User;
use App\Modules\Auth\Services\SesionUnica;
use App\Modules\Catalog\Models\Caja;
use App\Modules\NonPresencial\Models\SesionNoPresencial;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Sesiones abiertas (F4-A01): quién está conectado, desde cuándo, con qué caja, y cerrar
 * la sesión de alguien (por ejemplo, un asesor que se fue sin salir y dejó la caja tomada).
 */
final class SesionesController extends Controller
{
    public function index(Request $request, SesionUnica $sesionUnica): Response
    {
        /** @var User $yo */
        $yo = $request->user();
        $usuarios = User::query()->whereNotNull('session_id')->orderBy('nombre_completo')->get();
        $cajas = Caja::query()->whereIn('asesor_activo_id', $usuarios->modelKeys())->get();
        $noPresencial = SesionNoPresencial::query()->abiertas()->whereIn('user_id', $usuarios->modelKeys())->get()->keyBy('user_id');

        return Inertia::render('Admin/Sesiones/Index', [
            'sesiones' => $usuarios->map(function (User $u) use ($yo, $sesionUnica, $cajas, $noPresencial): array {
                $caja = $cajas->first(fn (Caja $c) => $c->asesor_activo_id === $u->id && $c->session_id === $u->session_id);

                return [
                    'id' => $u->id,
                    'nombre' => $u->nombre_completo,
                    'usuario' => $u->nombre_usuario,
                    'rol' => $u->rol->value,
                    'inicio' => $u->session_start?->toIso8601String(),
                    'ultima_actividad' => $u->last_activity?->toIso8601String(),
                    'ip' => $u->last_ip,
                    'vencida' => $sesionUnica->expirada($u),
                    'propia' => $u->is($yo),
                    'caja' => $caja === null ? null : "Caja {$caja->numero_caja}",
                    'no_presencial' => $noPresencial->get($u->id)?->actividad,
                ];
            })->values()->all(),
            'timeoutMinutos' => $sesionUnica->timeoutMinutes(),
        ]);
    }

    public function destroy(Request $request, User $usuario, CerrarSesionDeUsuario $cerrar): RedirectResponse
    {
        /** @var User $yo */
        $yo = $request->user();
        $cerrar($usuario, $yo);
        Inertia::flash('exito', "Se cerró la sesión de {$usuario->nombre_completo}.");

        return back();
    }

    /**
     * Cierra las vencidas (solo limpia) o todas las demás.
     */
    public function cerrarVarias(Request $request, CerrarSesionDeUsuario $cerrar, SesionUnica $sesionUnica): RedirectResponse
    {
        $datos = $request->validate(['alcance' => ['required', 'in:vencidas,todas']]);
        /** @var User $yo */
        $yo = $request->user();

        $cerradas = User::query()->whereNotNull('session_id')->whereKeyNot($yo->id)->get()
            ->filter(fn (User $u) => $datos['alcance'] === 'todas' || $sesionUnica->expirada($u))
            ->each(fn (User $u) => $cerrar($u, $yo))
            ->count();

        Inertia::flash('exito', match (true) {
            $cerradas === 0 => 'No había sesiones para cerrar.',
            $cerradas === 1 => 'Se cerró 1 sesión.',
            default => "Se cerraron {$cerradas} sesiones.",
        });

        return back();
    }
}
