<?php

namespace App\Shared\Database;

use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;

/**
 * Borrado lógico (ADR-13): `delete()` marca el registro como eliminado (`deleted_at`) y
 * guarda quién lo hizo (`eliminado_por`); las consultas normales ya no lo ven. Se ve y se
 * restaura desde la Papelera; `forceDelete()` sí lo borra, pero la aplicación no lo usa.
 *
 * Un modelo puede guardar más columnas al eliminarlo (`columnasAlEliminar`) y devolverlas
 * al restaurarlo (`columnasAlRestaurar`), como `vigente` en los turnos.
 *
 * @property Carbon|null $deleted_at
 * @property int|null $eliminado_por
 */
trait BorradoLogico
{
    use SoftDeletes;

    public static function bootBorradoLogico(): void
    {
        static::restoring(function (self $modelo): void {
            $modelo->forceFill(['eliminado_por' => null, ...$modelo->columnasAlRestaurar()]);
        });
    }

    /**
     * @return array<string, mixed>
     */
    protected function columnasAlEliminar(): array
    {
        return [];
    }

    /**
     * @return array<string, mixed>
     */
    protected function columnasAlRestaurar(): array
    {
        return [];
    }

    /**
     * Como el de SoftDeletes, con quién lo eliminó y las columnas propias del modelo, en la
     * misma actualización.
     */
    protected function runSoftDelete(): void
    {
        $query = $this->setKeysForSaveQuery($this->newModelQuery());
        $time = $this->freshTimestamp();
        $columns = [
            $this->getDeletedAtColumn() => $this->fromDateTime($time),
            'eliminado_por' => Auth::id(),
            ...$this->columnasAlEliminar(),
        ];
        $this->forceFill([...$columns, $this->getDeletedAtColumn() => $time]);

        if ($this->usesTimestamps() && ! is_null($this->getUpdatedAtColumn())) {
            $this->{$this->getUpdatedAtColumn()} = $time;
            $columns[$this->getUpdatedAtColumn()] = $this->fromDateTime($time);
        }

        $query->update($columns);
        $this->syncOriginalAttributes(array_keys($columns));
        $this->fireModelEvent('trashed', false);
    }
}
