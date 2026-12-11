<?php

namespace App\Modules\Queue\Scheduling;

/**
 * Elige el siguiente turno con la regla 5:1 (F0-03, F4-Q05). Es puro: no consulta la base;
 * quien llama le pasa los pendientes y cuántos normales se llamaron desde el último
 * prioritario.
 *
 * 1. Sin prioritarios, el normal de menor orden; sin normales, el prioritario de menor orden.
 * 2. Si el primer prioritario va antes que el primer normal (orden menor o igual), sale él.
 * 3. Si no, el prioritario se adelanta cuando ya pasaron 5 normales seguidos; si no, sale
 *    el normal.
 *
 * Con varios servicios se compara el orden entre servicios (regla confirmada en F0-03).
 * Ante el mismo orden decide el id (el que se emitió antes).
 */
final class PriorityScheduler
{
    public const NORMALES_POR_PRIORITARIO = 5;

    /**
     * @param  iterable<CandidatoTurno>  $pendientes
     */
    public function elegir(iterable $pendientes, int $normalesDesdeUltimoPrioritario): ?CandidatoTurno
    {
        $primerNormal = null;
        $primerPrioritario = null;

        foreach ($pendientes as $candidato) {
            if ($candidato->prioritario) {
                $primerPrioritario = $this->primero($primerPrioritario, $candidato);
            } else {
                $primerNormal = $this->primero($primerNormal, $candidato);
            }
        }

        if ($primerPrioritario === null || $primerNormal === null) {
            return $primerNormal ?? $primerPrioritario;
        }

        if ($primerPrioritario->orden <= $primerNormal->orden) {
            return $primerPrioritario;
        }

        return $normalesDesdeUltimoPrioritario >= self::NORMALES_POR_PRIORITARIO ? $primerPrioritario : $primerNormal;
    }

    private function primero(?CandidatoTurno $actual, CandidatoTurno $otro): CandidatoTurno
    {
        if ($actual === null) {
            return $otro;
        }

        return [$otro->orden, $otro->id] < [$actual->orden, $actual->id] ? $otro : $actual;
    }
}
