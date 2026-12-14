<?php

namespace App\Shared\Validation;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\DB;

/**
 * Como `unique`, pero sabe del borrado lógico (ADR-13): un valor que tiene un registro en la
 * Papelera sigue ocupado (el índice único de la base lo cuenta), y el mensaje dice que se
 * restaure ese registro en lugar de crear otro igual.
 */
final class UnicoConPapelera implements ValidationRule
{
    public function __construct(
        private readonly string $tabla,
        private readonly string $columna,
        private readonly ?int $ignorar = null,
    ) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value === null || $value === '') {
            return;
        }
        $fila = DB::table($this->tabla)
            ->where($this->columna, $value)
            ->when($this->ignorar !== null, fn ($q) => $q->where('id', '!=', $this->ignorar))
            ->first(['id', 'deleted_at']);

        if ($fila === null) {
            return;
        }

        if ($fila->deleted_at === null) {
            $fail('validation.unique')->translate();

            return;
        }
        $fail('Ya existe un registro con ese :attribute en la Papelera. Restáurelo en lugar de crear otro.');
    }
}
