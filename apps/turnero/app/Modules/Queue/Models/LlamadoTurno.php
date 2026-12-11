<?php

namespace App\Modules\Queue\Models;

use App\Modules\Catalog\Models\Caja;
use App\Modules\Queue\Enums\TipoLlamado;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Evento de llamado (P-06). Lo crean las acciones de la cola; lo lee la TV (F4-D01).
 *
 * @property int $id
 * @property int|null $turno_id
 * @property int $servicio_id
 * @property int $caja_id
 * @property string $codigo
 * @property int $numero_caja
 * @property TipoLlamado $tipo
 * @property string $fecha_operacion
 * @property Carbon $created_at
 */
#[Fillable(['turno_id', 'servicio_id', 'caja_id', 'codigo', 'numero_caja', 'tipo', 'fecha_operacion'])]
class LlamadoTurno extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'turno_llamados';

    public static function registrar(Turno $turno, Caja $caja, TipoLlamado $tipo): self
    {
        return self::query()->create([
            'turno_id' => $turno->id,
            'servicio_id' => $turno->servicio_id,
            'caja_id' => $caja->id,
            'codigo' => $turno->codigo_completo,
            'numero_caja' => $caja->numero_caja,
            'tipo' => $tipo,
            'fecha_operacion' => $turno->fecha_operacion,
        ]);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'numero_caja' => 'integer',
            'tipo' => TipoLlamado::class,
            'created_at' => 'datetime',
        ];
    }
}
