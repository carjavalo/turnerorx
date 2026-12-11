<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UsuarioRequest;
use App\Modules\Auth\Actions\EliminarUsuario;
use App\Modules\Auth\Actions\GuardarUsuario;
use App\Modules\Auth\Models\User;
use App\Modules\Auth\Services\SesionUnica;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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
            ])->all(),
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

        Inertia::flash('exito', "Usuario «{$usuario->nombre_usuario}» eliminado.");

        return back();
    }

    private function actor(Request $request): User
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);

        return $actor;
    }
}
