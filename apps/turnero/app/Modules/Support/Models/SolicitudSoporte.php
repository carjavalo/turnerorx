<?php

namespace App\Modules\Support\Models;

use App\Modules\Auth\Models\User;
use App\Modules\Support\Enums\EstadoSolicitud;
use App\Modules\Support\Enums\PrioridadSolicitud;
use App\Modules\Support\Enums\TipoSolicitud;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Una solicitud de soporte (F4-A03).
 *
 * @property int $id
 * @property int|null $user_id
 * @property TipoSolicitud $tipo
 * @property PrioridadSolicitud $prioridad
 * @property string $asunto
 * @property string $descripcion
 * @property string|null $pasos_reproducir
 * @property string|null $comportamiento_esperado
 * @property EstadoSolicitud $estado
 * @property string|null $respuesta
 * @property Carbon|null $resuelta_en
 * @property string|null $ip
 * @property string|null $user_agent
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Table('solicitudes_soporte')]
#[Fillable(['user_id', 'tipo', 'prioridad', 'asunto', 'descripcion', 'pasos_reproducir', 'comportamiento_esperado', 'estado', 'respuesta', 'resuelta_en', 'ip', 'user_agent'])]
final class SolicitudSoporte extends Model
{
    protected function casts(): array
    {
        return [
            'tipo' => TipoSolicitud::class,
            'prioridad' => PrioridadSolicitud::class,
            'estado' => EstadoSolicitud::class,
            'resuelta_en' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function autor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id')->withTrashed();
    }
}
