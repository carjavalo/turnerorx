<?php

namespace App\Modules\Catalog\Models;

use App\Modules\Auth\Models\User;
use App\Modules\Catalog\Enums\EstadoServicio;
use App\Modules\Catalog\Enums\NivelServicio;
use App\Shared\Database\BorradoLogico;
use Database\Factories\ServicioFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $nombre
 * @property string|null $descripcion
 * @property NivelServicio $nivel
 * @property int|null $servicio_padre_id
 * @property EstadoServicio $estado
 * @property string|null $codigo
 * @property int $orden
 * @property bool $ocultar_turno
 * @property bool $requiere_priorizacion
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Servicio|null $padre
 * @property-read Collection<int, Servicio> $subservicios
 */
#[Fillable(['nombre', 'descripcion', 'nivel', 'servicio_padre_id', 'estado', 'codigo', 'orden', 'ocultar_turno', 'requiere_priorizacion'])]
class Servicio extends Model
{
    use BorradoLogico;

    /** @use HasFactory<ServicioFactory> */
    use HasFactory;

    protected $table = 'servicios';

    protected static function newFactory(): ServicioFactory
    {
        return ServicioFactory::new();
    }

    /**
     * @return BelongsTo<Servicio, $this>
     */
    public function padre(): BelongsTo
    {
        return $this->belongsTo(self::class, 'servicio_padre_id')->withTrashed();
    }

    /**
     * @return HasMany<Servicio, $this>
     */
    public function subservicios(): HasMany
    {
        return $this->hasMany(self::class, 'servicio_padre_id')->orderBy('orden')->orderBy('nombre');
    }

    /**
     * Asesores que atienden este servicio (F4-C05). La relación vive aquí y no en User para
     * que Auth no dependa de Catalog (ARCHITECTURE §4.3).
     *
     * @return BelongsToMany<User, $this>
     */
    public function asesores(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'user_servicio', 'servicio_id', 'user_id')->withTimestamps();
    }

    /**
     * Servicios asignados a un asesor.
     *
     * @param  Builder<Servicio>  $query
     */
    public function scopeAsignadosA(Builder $query, User|int $asesor): void
    {
        $id = $asesor instanceof User ? $asesor->id : $asesor;
        $query->whereHas('asesores', fn (Builder $q) => $q->whereKey($id));
    }

    /**
     * @param  Builder<Servicio>  $query
     */
    public function scopePrincipales(Builder $query): void
    {
        $query->whereNull('servicio_padre_id');
    }

    public function esSubservicio(): bool
    {
        return $this->nivel === NivelServicio::Subservicio;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'nivel' => NivelServicio::class,
            'estado' => EstadoServicio::class,
            'orden' => 'integer',
            'ocultar_turno' => 'boolean',
            'requiere_priorizacion' => 'boolean',
        ];
    }
}
