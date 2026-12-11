<?php

namespace App\Http\Controllers\Asesor;

use App\Modules\Auth\Models\User;
use App\Modules\Catalog\Enums\EstadoServicio;
use App\Modules\Catalog\Models\Caja;
use App\Modules\Catalog\Models\Servicio;
use App\Modules\Catalog\Services\OcupacionCajas;
use App\Shared\Exceptions\BusinessRuleException;
use Illuminate\Http\Request;

/**
 * Datos del asesor que necesitan la estación y sus acciones: quién es, qué caja tiene en
 * esta sesión y qué servicios puede llamar (asignados, activos y que no ocultan turnos).
 */
final class ContextoAsesor
{
    public function __construct(private readonly OcupacionCajas $ocupacion) {}

    public function asesor(Request $request): User
    {
        $usuario = $request->user();
        abort_unless($usuario instanceof User, 403);

        return $usuario;
    }

    public function caja(Request $request): ?Caja
    {
        return $this->ocupacion->cajaDe($this->asesor($request), $request->session()->getId());
    }

    public function exigirCaja(Request $request): Caja
    {
        return $this->caja($request)
            ?? throw new BusinessRuleException('Primero elija la caja donde va a atender.', 'sin_caja');
    }

    /**
     * @return list<int>
     */
    public function serviciosLlamables(User $asesor): array
    {
        return Servicio::query()
            ->asignadosA($asesor)
            ->where('estado', EstadoServicio::Activo->value)
            ->where('ocultar_turno', false)
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->all();
    }
}
