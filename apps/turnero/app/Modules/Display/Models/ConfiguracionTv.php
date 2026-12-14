<?php

namespace App\Modules\Display\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Barra de avisos de la TV (F4-D03). Una sola fila; si no existe se crea con el texto
 * por defecto.
 *
 * @property int $id
 * @property string $aviso_mensaje
 * @property int $aviso_velocidad
 * @property bool $aviso_activo
 */
#[Fillable(['aviso_mensaje', 'aviso_velocidad', 'aviso_activo'])]
class ConfiguracionTv extends Model
{
    public const MENSAJE_POR_DEFECTO = 'Bienvenidos al Hospital Universitario del Valle «Evaristo García» E.S.E. • Esté atento a la pantalla: cuando llamen su turno escuchará un aviso y verá la caja a la que debe dirigirse • Tenga a mano su documento de identidad • Su salud es nuestra prioridad';

    protected $table = 'configuracion_tv';

    public static function actual(): self
    {
        return self::query()->firstOrCreate([], [
            'aviso_mensaje' => self::MENSAJE_POR_DEFECTO,
            'aviso_velocidad' => 35,
            'aviso_activo' => true,
        ]);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'aviso_velocidad' => 'integer',
            'aviso_activo' => 'boolean',
        ];
    }
}
