<?php

namespace App\Modules\NonPresencial\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * El buzón de Gmail de la sede para el canal no presencial (F4-N02). Solo una conexión
 * activa a la vez. Los tokens se guardan cifrados con APP_KEY (el heredado, en claro).
 *
 * @property int $id
 * @property string $email
 * @property string $access_token
 * @property string $refresh_token
 * @property Carbon|null $expires_at
 * @property string|null $scope
 * @property int|null $conectado_por
 * @property bool $activo
 * @property Carbon $updated_at
 */
#[Table('gmail_conexiones')]
#[Fillable(['email', 'access_token', 'refresh_token', 'expires_at', 'scope', 'conectado_por', 'activo'])]
#[Hidden(['access_token', 'refresh_token'])]
final class GmailConexion extends Model
{
    protected function casts(): array
    {
        return [
            'access_token' => 'encrypted',
            'refresh_token' => 'encrypted',
            'expires_at' => 'datetime',
            'conectado_por' => 'integer',
            'activo' => 'boolean',
        ];
    }

    public static function activa(): ?self
    {
        return self::query()->where('activo', true)->latest('id')->first();
    }
}
