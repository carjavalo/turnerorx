<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Modules\Auth\Actions\CerrarSesion;
use App\Modules\Auth\Actions\IniciarSesion;
use App\Shared\Http\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

final class LoginController extends Controller
{
    public function store(LoginRequest $request, IniciarSesion $iniciarSesion): Response
    {
        $request->asegurarSinBloqueo();

        try {
            $user = $iniciarSesion(
                $request->string('nombre_usuario')->toString(),
                $request->string('password')->toString(),
                $request->session(),
                $request->ip(),
            );
        } catch (ValidationException $e) {
            $request->registrarIntentoFallido();

            throw $e;
        }

        $request->limpiarIntentos();
        $destino = redirect()->intended(route('inicio'))->getTargetUrl();

        if (ApiResponse::esperada($request)) {
            return ApiResponse::success([
                'nombre_completo' => $user->nombre_completo,
                'rol' => $user->rol->value,
                'redirect' => $destino,
            ], 'Sesión iniciada.');
        }

        return redirect()->to($destino);
    }

    public function destroy(Request $request, CerrarSesion $cerrarSesion): Response
    {
        $cerrarSesion($request->session());

        if (ApiResponse::esperada($request)) {
            return ApiResponse::success(null, 'Sesión cerrada.');
        }

        return redirect()->route('login');
    }
}
