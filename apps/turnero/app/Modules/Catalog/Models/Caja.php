<?php

namespace App\Modules\Catalog\Models;

use App\Modules\Catalog\Enums\EstadoCaja;
use Database\Factories\CajaFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $nombre
 * @property string|null $descripcion
 * @property EstadoCaja $estado
 * @property string|null $ubicacion
 * @property int $numero_caja
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['nombre', 'descripcion', 'estado', 'ubicacion', 'numero_caja'])]
class Caja extends Model
{
    /** @use HasFactory<CajaFactory> */
    use HasFactory;

    protected $table = 'cajas';

    protected static function newFactory(): CajaFactory
    {
        return CajaFactory::new();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'estado' => EstadoCaja::class,
            'numero_caja' => 'integer',
        ];
    }
}
