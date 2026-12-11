<?php

namespace App\Http\Controllers\Asesor;

use App\Modules\Auth\Models\User;
use App\Modules\Catalog\Enums\EstadoServicio;
use App\Modules\Catalog\Models\Caja;
use App\Modules\Catalog\Models\Servicio;
use App\Modules\Catalog\Services\OcupacionCajas;
use App\Modules\NonPresencial\Models\SesionNoPresencial;
use App\Modules\Queue\Services\EstadoEstacion;
use App\Shared\Exceptions\BusinessRuleException;
use App\Shared\Features\Feature;
use App\Shared\Features\FeatureFlags;
use Illuminate\Http\Request;

/**
 * Datos del asesor que necesitan la estación y sus acciones: quién es, qué caja tiene en
 * esta sesión y qué servicios puede llamar (asignados, activos y que no ocultan turnos).
 */
final class ContextoAsesor
{
    public function __construct(
        private readonly OcupacionCajas $ocupacion,
        private readonly EstadoEstacion $estado,
        private readonly FeatureFlags $features,
    ) {}

    /**
     * Estado de la estación (turno actual, cola, aplazados), con la cola general si la sede la usa.
     *
     * @return array<string, mixed>
     */
    public function estacion(User $asesor): array
    {
        return [
            ...$this->estado->para($asesor->id, $this->serviciosLlamables($asesor), $this->features->enabled(Feature::GeneralQueue)),
            // Fuera de la ventanilla (F4-N01): la estación lo muestra y no deja llamar.
            'no_presencial' => SesionNoPresencial::abiertaDe($asesor->id)?->resumen(),
        ];
    }

    /**
     * Servicios a los que se puede transferir (F4-Q11): activos y que atienden turnos
     * (sin subservicios activos), con el nombre completo.
     *
     * @return list<array{id: int, nombre: string}>
     */
    public function destinosTransferencia(): array
    {
        return Servicio::query()
            ->with('padre')
            ->where('estado', EstadoServicio::Activo->value)
            ->whereDoesntHave('subservicios', fn ($q) => $q->where('estado', EstadoServicio::Activo->value))
            ->orderBy('orden')
            ->orderBy('nombre')
            ->get()
            ->map(fn (Servicio $s) => ['id' => $s->id, 'nombre' => $s->padre === null ? $s->nombre : "{$s->padre->nombre} · {$s->nombre}"])
            ->values()
            ->all();
    }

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
     * Para llamar un turno hace falta la caja y estar en la ventanilla: en canal no
     * presencial no se llama (F0-04, como en el heredado).
     */
    public function exigirCajaParaLlamar(Request $request): Caja
    {
        $caja = $this->exigirCaja($request);
        if (SesionNoPresencial::abiertaDe($this->asesor($request)->id) !== null) {
            throw new BusinessRuleException('Está en una actividad no presencial. Finalícela para volver a llamar turnos.', 'en_no_presencial');
        }

        return $caja;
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
