<?php

namespace App\Modules\Catalog\Models;

use App\Modules\Auth\Models\User;
use App\Modules\Catalog\Enums\EstadoCaja;
use App\Shared\Database\BorradoLogico;
use Database\Factories\CajaFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $nombre
 * @property string|null $descripcion
 * @property EstadoCaja $estado
 * @property string|null $ubicacion
 * @property int $numero_caja
 * @property int|null $asesor_activo_id
 * @property string|null $session_id
 * @property Carbon|null $fecha_asignacion
 * @property string|null $ip_asesor
 * @property-read User|null $asesorActivo
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['nombre', 'descripcion', 'estado', 'ubicacion', 'numero_caja'])]
#[Hidden(['session_id', 'ip_asesor'])]
class Caja extends Model
{
    use BorradoLogico;

    /** @use HasFactory<CajaFactory> */
    use HasFactory;

    protected $table = 'cajas';

    protected static function newFactory(): CajaFactory
    {
        return CajaFactory::new();
    }

    /**
     * Quien la tomó por última vez. Puede ser una ocupación vencida: para saber si está en
     * uso, OcupacionCajas::ocupante().
     *
     * @return BelongsTo<User, $this>
     */
    public function asesorActivo(): BelongsTo
    {
        return $this->belongsTo(User::class, 'asesor_activo_id')->withTrashed();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'estado' => EstadoCaja::class,
            'numero_caja' => 'integer',
            'fecha_asignacion' => 'datetime',
        ];
    }
}
