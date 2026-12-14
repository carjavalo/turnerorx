<?php

namespace App\Modules\Queue\Models;

use App\Modules\Catalog\Models\Caja;
use App\Modules\Catalog\Models\Servicio;
use App\Modules\Queue\Enums\EstadoTurno;
use App\Modules\Queue\Enums\TipoRegistro;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Copia de un turno en un momento dado (F4-Q01), como turno_historial del heredado.
 * Solo se escribe desde RegistrarHistorialTurno.
 *
 * @property int $id
 * @property int|null $turno_original_id
 * @property string $codigo
 * @property int $numero
 * @property int $servicio_id
 * @property int|null $servicio_origen_id
 * @property string $fecha_operacion
 * @property int|null $caja_id
 * @property int|null $asesor_id
 * @property EstadoTurno $estado
 * @property int $prioridad
 * @property Carbon $fecha_creacion
 * @property Carbon|null $fecha_llamado
 * @property Carbon|null $fecha_atencion
 * @property Carbon|null $fecha_finalizacion
 * @property int|null $duracion_atencion
 * @property string|null $observaciones
 * @property Carbon $fecha_backup
 * @property TipoRegistro $tipo_backup
 * @property array{cambios?: array<string, mixed>, valores_anteriores?: array<string, mixed>, transferencia?: array{desde: int, hacia: int, asesor_id: int, caja_id: int|null, posicion: string, duracion: int}, reinicio?: array{alcance: string, administrador_id: int}}|null $datos_adicionales
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Servicio $servicio
 * @property-read Caja|null $caja
 * @property-read Turno|null $turno
 */
#[Fillable([
    'turno_original_id', 'codigo', 'numero', 'servicio_id', 'servicio_origen_id', 'fecha_operacion', 'caja_id',
    'asesor_id', 'estado', 'prioridad', 'fecha_creacion', 'fecha_llamado', 'fecha_atencion', 'fecha_finalizacion',
    'duracion_atencion', 'observaciones', 'fecha_backup', 'tipo_backup', 'datos_adicionales',
])]
class TurnoHistorial extends Model
{
    protected $table = 'turno_historial';

    /**
     * @param  array<string, mixed>|null  $datos
     */
    public static function registrar(Turno $turno, TipoRegistro $tipo, ?array $datos = null): self
    {
        return self::query()->create([
            'turno_original_id' => $turno->id,
            'codigo' => $turno->codigo,
            'numero' => $turno->numero,
            'servicio_id' => $turno->servicio_id,
            'servicio_origen_id' => $turno->servicio_origen_id,
            'fecha_operacion' => $turno->fecha_operacion,
            'caja_id' => $turno->caja_id,
            'asesor_id' => $turno->asesor_id,
            'estado' => $turno->estado,
            'prioridad' => $turno->prioridad,
            'fecha_creacion' => $turno->fecha_creacion,
            'fecha_llamado' => $turno->fecha_llamado,
            'fecha_atencion' => $turno->fecha_atencion,
            'fecha_finalizacion' => $turno->fecha_finalizacion,
            'duracion_atencion' => $turno->duracion_atencion,
            'observaciones' => $turno->observaciones,
            'fecha_backup' => Carbon::now(),
            'tipo_backup' => $tipo,
            'datos_adicionales' => $datos,
        ]);
    }

    /**
     * @return BelongsTo<Servicio, $this>
     */
    public function servicio(): BelongsTo
    {
        return $this->belongsTo(Servicio::class, 'servicio_id')->withTrashed();
    }

    /**
     * @return BelongsTo<Caja, $this>
     */
    public function caja(): BelongsTo
    {
        return $this->belongsTo(Caja::class, 'caja_id')->withTrashed();
    }

    /**
     * El turno vivo, si no se ha eliminado.
     *
     * @return BelongsTo<Turno, $this>
     */
    public function turno(): BelongsTo
    {
        return $this->belongsTo(Turno::class, 'turno_original_id')->withTrashed();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'numero' => 'integer',
            'prioridad' => 'integer',
            'duracion_atencion' => 'integer',
            'estado' => EstadoTurno::class,
            'tipo_backup' => TipoRegistro::class,
            'datos_adicionales' => 'array',
            'fecha_creacion' => 'datetime',
            'fecha_llamado' => 'datetime',
            'fecha_atencion' => 'datetime',
            'fecha_finalizacion' => 'datetime',
            'fecha_backup' => 'datetime',
        ];
    }
}
