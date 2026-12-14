<?php

namespace App\Modules\NonPresencial\Actions;

use App\Modules\Auth\Models\User;
use App\Modules\NonPresencial\Models\SesionNoPresencial;
use App\Shared\Database\Transaccion;
use App\Shared\Exceptions\BusinessRuleException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;

/**
 * El asesor deja la ventanilla para atender un canal no presencial (F4-N01). Mientras la
 * sesión esté abierta no puede llamar turnos. Con correo (F4-N03), ese correo queda
 * tomado: nadie más lo atiende ni se registra dos veces (índice único, como Fisiatría).
 */
final class IniciarSesionNoPresencial
{
    /**
     * @param  array{id: string, remitente: string, asunto: string, fecha: string}|null  $correo
     */
    public function __invoke(User $asesor, string $actividad, ?array $correo = null): SesionNoPresencial
    {
        try {
            return Transaccion::conReintentos(function () use ($asesor, $actividad, $correo): SesionNoPresencial {
                User::query()->whereKey($asesor->id)->lockForUpdate()->first();
                if (SesionNoPresencial::abiertaDe($asesor->id) !== null) {
                    throw new BusinessRuleException('Ya tiene una actividad no presencial en curso. Finalícela primero.', 'no_presencial_en_curso');
                }
                if ($correo !== null) {
                    $this->exigirCorreoLibre($correo['id']);
                }

                $inicio = Carbon::now();
                // En la zona de la sede: la base guarda la hora sin zona y la lee como local.
                $recibido = isset($correo) ? Carbon::parse($correo['fecha'])->setTimezone((string) config('app.timezone')) : null;

                return SesionNoPresencial::query()->create([
                    'user_id' => $asesor->id,
                    'actividad' => $actividad,
                    'inicio' => $inicio,
                    'gmail_message_id' => $correo['id'] ?? null,
                    'remitente' => isset($correo) ? mb_substr($correo['remitente'], 0, 255) : null,
                    'asunto' => isset($correo) ? mb_substr($correo['asunto'], 0, 255) : null,
                    // La hora en que el correo llegó a la bandeja (la de Gmail, no la del remitente)
                    // y cuánto esperó ahí hasta que este asesor lo tomó.
                    'fecha_recepcion_correo' => $recibido,
                    'espera_segundos' => SesionNoPresencial::desdeLaLlegada($recibido, $inicio),
                ]);
            });
        } catch (UniqueConstraintViolationException) {
            // Otro asesor lo tomó en el mismo instante.
            throw new BusinessRuleException('Otro asesor acaba de tomar este correo.', 'correo_en_atencion');
        }
    }

    private function exigirCorreoLibre(string $id): void
    {
        $previa = SesionNoPresencial::query()->with('asesor')->where('gmail_message_id', $id)->lockForUpdate()->first();
        if ($previa === null) {
            return;
        }

        throw $previa->fin === null
            ? new BusinessRuleException("Este correo lo está atendiendo {$previa->asesor->nombre_completo}.", 'correo_en_atencion')
            : new BusinessRuleException('Este correo ya fue atendido.', 'correo_atendido');
    }
}
