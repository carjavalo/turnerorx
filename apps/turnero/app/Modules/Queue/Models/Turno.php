<?php

namespace App\Modules\Queue\Models;

use App\Modules\Catalog\Models\Caja;
use App\Modules\Catalog\Models\Servicio;
use App\Modules\Queue\Enums\EstadoTurno;
use App\Modules\Queue\Enums\Prioridad;
use App\Modules\Queue\Observers\RegistrarHistorialTurno;
use App\Shared\Database\BorradoLogico;
use Database\Factories\TurnoFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Turno (F4-Q01). Cada ticket es una sola fila: codigo y numero no cambian nunca y son
 * únicos por servicio de origen y día operativo. Cada cambio queda en turno_historial
 * (RegistrarHistorialTurno), así que las acciones deben guardar con Eloquent, no con
 * actualizaciones masivas.
 *
 * asesor_id es un id de users sin relación: Queue no depende de Auth (ARCHITECTURE §4.3).
 *
 * @property int $id
 * @property string $codigo código del servicio al emitir ("AC")
 * @property-read string $codigo_completo lo que se ve en el ticket y la TV ("AC-007")
 * @property int $numero
 * @property int $servicio_id
 * @property int $servicio_origen_id
 * @property string $fecha_operacion Y-m-d, America/Bogota
 * @property int $orden_cola
 * @property int|null $caja_id
 * @property int|null $asesor_id
 * @property EstadoTurno $estado
 * @property int $prioridad 1-5; desde 4 es prioritario
 * @property Carbon $fecha_creacion
 * @property Carbon|null $fecha_llamado
 * @property Carbon|null $fecha_atencion
 * @property Carbon|null $fecha_finalizacion
 * @property int|null $duracion_atencion segundos
 * @property string|null $observaciones
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Servicio $servicio
 * @property-read Servicio $servicioOrigen
 * @property-read Caja|null $caja
 * @property-read Collection<int, TurnoHistorial> $historial
 */
#[Fillable([
    'codigo', 'numero', 'servicio_id', 'servicio_origen_id', 'fecha_operacion', 'orden_cola', 'caja_id', 'asesor_id',
    'estado', 'prioridad', 'fecha_creacion', 'fecha_llamado', 'fecha_atencion', 'fecha_finalizacion',
    'duracion_atencion', 'observaciones',
])]
#[ObservedBy(RegistrarHistorialTurno::class)]
class Turno extends Model
{
    use BorradoLogico;

    /** @use HasFactory<TurnoFactory> */
    use HasFactory;

    protected $table = 'turnos';

    /**
     * Los valores por defecto de la base, también en el modelo: el historial copia el turno
     * recién creado y no debe ver estos campos vacíos.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'estado' => 'pendiente',
        'prioridad' => 3,
    ];

    protected static function newFactory(): TurnoFactory
    {
        return TurnoFactory::new();
    }

    protected static function booted(): void
    {
        // Lo que se deduce al emitir si no se indica: el día operativo sale de la hora de
        // emisión (zona de la app, America/Bogota); el servicio de origen es el actual y la
        // posición en la cola es el número.
        static::creating(function (Turno $turno): void {
            $turno->fecha_creacion ??= Carbon::now();
            $turno->fecha_operacion ??= $turno->fecha_creacion->toDateString();
            $turno->servicio_origen_id ??= $turno->servicio_id;
            $turno->orden_cola ??= $turno->numero;
        });
    }

    /**
     * Datos extra para la próxima fila del historial (p. ej. una transferencia). El
     * observador los guarda en `datos_adicionales` y los limpia. No es una columna.
     *
     * @var array<string, mixed>|null
     */
    public ?array $contextoHistorial = null;

    /**
     * @return BelongsTo<Servicio, $this>
     */
    public function servicio(): BelongsTo
    {
        return $this->belongsTo(Servicio::class, 'servicio_id')->withTrashed();
    }

    /**
     * Servicio cuya secuencia emitió el número (no cambia al transferir).
     *
     * @return BelongsTo<Servicio, $this>
     */
    public function servicioOrigen(): BelongsTo
    {
        return $this->belongsTo(Servicio::class, 'servicio_origen_id')->withTrashed();
    }

    /**
     * @return BelongsTo<Caja, $this>
     */
    public function caja(): BelongsTo
    {
        return $this->belongsTo(Caja::class, 'caja_id')->withTrashed();
    }

    /**
     * @return HasMany<TurnoHistorial, $this>
     */
    public function historial(): HasMany
    {
        return $this->hasMany(TurnoHistorial::class, 'turno_original_id')->orderBy('id');
    }

    /**
     * Eliminado, deja libre su número del día (ver la migración del borrado lógico).
     *
     * @return array<string, mixed>
     */
    protected function columnasAlEliminar(): array
    {
        return ['vigente' => null];
    }

    /**
     * @return array<string, mixed>
     */
    protected function columnasAlRestaurar(): array
    {
        return ['vigente' => true];
    }

    /**
     * Formato del ticket: {codigo}-{numero con 3 cifras}, p. ej. AC-007 (F0-03).
     */
    public static function formatearCodigo(string $codigo, int $numero): string
    {
        return sprintf('%s-%03d', $codigo, $numero);
    }

    /**
     * @return Attribute<string, never>
     */
    protected function codigoCompleto(): Attribute
    {
        return Attribute::get(fn (): string => self::formatearCodigo($this->codigo, $this->numero));
    }

    public function esPrioritario(): bool
    {
        return Prioridad::desdeValor($this->prioridad) === Prioridad::Prioritaria;
    }

    /**
     * Turnos de un día operativo.
     *
     * @param  Builder<Turno>  $query
     */
    public function scopeDelDia(Builder $query, string $fecha): void
    {
        $query->where('fecha_operacion', $fecha);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'numero' => 'integer',
            'servicio_id' => 'integer',
            'servicio_origen_id' => 'integer',
            'caja_id' => 'integer',
            'asesor_id' => 'integer',
            'orden_cola' => 'integer',
            'prioridad' => 'integer',
            'duracion_atencion' => 'integer',
            'estado' => EstadoTurno::class,
            'fecha_creacion' => 'datetime',
            'fecha_llamado' => 'datetime',
            'fecha_atencion' => 'datetime',
            'fecha_finalizacion' => 'datetime',
        ];
    }
}
