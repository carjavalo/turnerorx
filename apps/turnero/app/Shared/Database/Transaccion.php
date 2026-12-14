<?php

namespace App\Shared\Database;

use Closure;
use Illuminate\Support\Facades\DB;

/**
 * Transacción de las operaciones que compiten entre asesores, kioscos y cajas (F6-01).
 *
 * Con varios asesores llamando a la vez, MySQL/InnoDB puede cancelar una transacción por
 * interbloqueo (error 1213, "try restarting transaction"): los `lockForUpdate()` sobre un
 * rango de turnos también bloquean los huecos del índice. Laravel la repite sola si se le
 * dan intentos; sin esto el asesor recibiría un error 500. La prueba de concurrencia
 * (`ConcurrenciaTest`, MySQL) lo reprodujo.
 *
 * El cierre debe ser repetible: solo trabajo en la base, sin efectos externos (correo,
 * HTTP, archivos), porque puede correr más de una vez.
 */
final class Transaccion
{
    public const INTENTOS = 3;

    /**
     * @template T
     *
     * @param  Closure(): T  $trabajo
     * @return T
     */
    public static function conReintentos(Closure $trabajo): mixed
    {
        return DB::transaction($trabajo, self::INTENTOS);
    }
}
