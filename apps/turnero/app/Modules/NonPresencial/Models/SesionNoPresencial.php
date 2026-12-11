<?php

namespace App\Modules\NonPresencial\Models;

use App\Modules\Auth\Models\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Tiempo que un asesor pasa fuera de la ventanilla atendiendo un canal no presencial
 * (F4-N01). Abierta mientras `fin` es nulo.
 *
 * @property int $id
 * @property int $user_id
 * @property string $actividad
 * @property Carbon $inicio
 * @property Carbon|null $fin
 * @property int|null $duracion_segundos
 * @property string|null $gmail_message_id
 * @property string|null $remitente
 * @property string|null $asunto
 * @property Carbon|null $fecha_recepcion_correo
 * @property-read User $asesor
 */
#[Table('sesiones_no_presenciales')]
#[Fillable(['user_id', 'actividad', 'inicio', 'fin', 'duracion_segundos', 'gmail_message_id', 'remitente', 'asunto', 'fecha_recepcion_correo'])]
final class SesionNoPresencial extends Model
{
    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'inicio' => 'datetime',
            'fin' => 'datetime',
            'duracion_segundos' => 'integer',
            'fecha_recepcion_correo' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function asesor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeAbiertas(Builder $query): void
    {
        $query->whereNull('fin');
    }

    public static function abiertaDe(int $asesorId): ?self
    {
        return self::query()->abiertas()->where('user_id', $asesorId)->first();
    }

    /**
     * Lo que ve el asesor o el administrador.
     *
     * @return array<string, mixed>
     */
    public function resumen(): array
    {
        return [
            'id' => $this->id,
            'actividad' => $this->actividad,
            'inicio' => $this->inicio->toIso8601String(),
            'fin' => $this->fin?->toIso8601String(),
            'duracion' => $this->duracion_segundos,
            'correo' => $this->gmail_message_id === null ? null : ['remitente' => $this->remitente, 'asunto' => $this->asunto],
        ];
    }
}
