<?php

namespace App\Modules\Queue\Enums;

/**
 * Prioridad efectiva del turno (F0-03). La columna guarda 1-5 como el heredado (A-E):
 * desde 4 es prioritario. TURNERORX emite solo 3 (normal) o 5 (prioritaria).
 */
enum Prioridad: int
{
    case Normal = 3;
    case Prioritaria = 5;

    public const UMBRAL_PRIORITARIA = 4;

    public static function desdeValor(int $valor): self
    {
        return $valor >= self::UMBRAL_PRIORITARIA ? self::Prioritaria : self::Normal;
    }
}
