<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UsuarioRequest;
use App\Modules\Auth\Actions\EliminarUsuario;
use App\Modules\Auth\Actions\GuardarUsuario;
use App\Modules\Auth\Models\User;
use App\Modules\Auth\Services\SesionUnica;
use App\Modules\Catalog\Actions\AsignarServicios;
use App\Modules\Catalog\Enums\EstadoServicio;
use App\Modules\Catalog\Models\Servicio;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Administración de usuarios (F4-C02).
 */
final class UsuarioController extends Controller
{
    public function index(Request $request, SesionUnica $sesionUnica): Response
    {
        $usuarios = User::query()->orderBy('nombre_completo')->get();
        $asignaciones = DB::table('user_servicio')->get(['user_id', 'servicio_id'])->groupBy('user_id');

        return Inertia::render('Admin/Usuarios/Index', [
            'usuarios' => $usuarios->map(fn (User $u) => [
                'id' => $u->id,
                'nombre_completo' => $u->nombre_completo,
                'nombre_usuario' => $u->nombre_usuario,
                'rol' => $u->rol->value,
                'cedula' => $u->cedula,
                'correo_electronico' => $u->correo_electronico,
                'en_linea' => $u->session_id !== null && ! $sesionUnica->expirada($u),
                'ultima_actividad' => $u->last_activity?->toIso8601String(),
                'es_actual' => $u->id === $request->user()?->getAuthIdentifier(),
                'servicios' => $asignaciones->get($u->id, collect())->pluck('servicio_id')->map(fn ($id) => (int) $id)->values()->all(),
            ])->all(),
            // Servicios activos para asignar a los asesores (F4-C05).
            'catalogo' => Servicio::query()
                ->principales()
                ->where('estado', EstadoServicio::Activo->value)
                ->with(['subservicios' => fn ($q) => $q->where('estado', EstadoServicio::Activo->value)])
                ->orderBy('orden')
                ->orderBy('nombre')
                ->get()
                ->map(fn (Servicio $s) => [
                    'id' => $s->id,
                    'nombre' => $s->nombre,
                    'codigo' => $s->codigo,
                    'subservicios' => $s->subservicios->map(fn (Servicio $sub) => ['id' => $sub->id, 'nombre' => $sub->nombre, 'codigo' => $sub->codigo])->all(),
                ])
                ->all(),
        ]);
    }

    public function store(UsuarioRequest $request, GuardarUsuario $guardar): RedirectResponse
    {
        /** @var array{nombre_completo: string, nombre_usuario: string, rol: string} $datos */
        $datos = $request->validated();
        $usuario = $guardar($datos, $this->actor($request));

        Inertia::flash('exito', "Usuario «{$usuario->nombre_usuario}» creado.");

        return back();
    }

    public function update(UsuarioRequest $request, User $usuario, GuardarUsuario $guardar): RedirectResponse
    {
        /** @var array{nombre_completo: string, nombre_usuario: string, rol: string} $datos */
        $datos = $request->validated();
        $guardar($datos, $this->actor($request), $usuario);

        Inertia::flash('exito', "Usuario «{$usuario->nombre_usuario}» actualizado.");

        return back();
    }

    public function destroy(Request $request, User $usuario, EliminarUsuario $eliminar): RedirectResponse
    {
        $eliminar($usuario, $this->actor($request));

        Inertia::flash('exito', "Usuario «{$usuario->nombre_usuario}» eliminado. Si fue un error, restáurelo desde la Papelera.");

        return back();
    }

    private function actor(Request $request): User
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);

        return $actor;
    }

    /**
     * Servicios que atiende un asesor (F4-C05).
     */
    public function servicios(Request $request, User $usuario, AsignarServicios $asignar): RedirectResponse
    {
        $datos = $request->validate([
            'servicios' => ['present', 'array'],
            'servicios.*' => ['integer', Rule::exists('servicios', 'id')->withoutTrashed()],
        ], [], ['servicios' => 'servicios', 'servicios.*' => 'servicio']);

        /** @var list<int> $ids */
        $ids = array_map('intval', $datos['servicios']);
        $guardados = $asignar($usuario, $ids);

        Inertia::flash('exito', count($guardados) === 0
            ? "{$usuario->nombre_completo} quedó sin servicios asignados."
            : "{$usuario->nombre_completo} atiende ".count($guardados).(count($guardados) === 1 ? ' servicio.' : ' servicios.'));

        return back();
    }
}
