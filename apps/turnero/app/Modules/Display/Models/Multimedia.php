<?php

namespace App\Modules\Display\Models;

use App\Modules\Display\Enums\TipoMultimedia;
use App\Shared\Database\BorradoLogico;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;

/**
 * Imagen o video que rota en la TV (F4-D04).
 *
 * @property int $id
 * @property string $nombre
 * @property string $archivo
 * @property TipoMultimedia $tipo
 * @property string $mime
 * @property int $orden
 * @property int $duracion
 * @property bool $activo
 * @property int $tamano
 */
#[Fillable(['nombre', 'archivo', 'tipo', 'mime', 'orden', 'duracion', 'activo', 'tamano'])]
#[Hidden(['archivo'])]
class Multimedia extends Model
{
    use BorradoLogico;

    public const DISCO = 'local';

    public const CARPETA = 'multimedia';

    protected $table = 'multimedia';

    /**
     * URL pública del archivo; cambia con cada edición para que la TV no use una copia vieja.
     */
    public function url(): string
    {
        return route('tv.multimedia', ['multimedia' => $this->id, 'v' => $this->updated_at?->timestamp]);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tipo' => TipoMultimedia::class,
            'orden' => 'integer',
            'duracion' => 'integer',
            'activo' => 'boolean',
            'tamano' => 'integer',
        ];
    }
}
