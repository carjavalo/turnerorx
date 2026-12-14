<?php

namespace App\Modules\Display\Actions;

use App\Modules\Display\Models\Multimedia;
use App\Shared\Exceptions\BusinessRuleException;
use Illuminate\Support\Facades\Storage;

/**
 * Saca una foto o un video de la Papelera; vuelve a la TV si sigue activo. El archivo se
 * conserva al eliminar, pero si alguien lo borró del disco ya no hay qué restaurar.
 */
final class RestaurarMultimedia
{
    public function __invoke(int $id): Multimedia
    {
        $multimedia = Multimedia::onlyTrashed()->findOrFail($id);
        if (! Storage::disk(Multimedia::DISCO)->exists($multimedia->archivo)) {
            throw new BusinessRuleException('No se puede restaurar: el archivo ya no está en el servidor. Súbalo de nuevo.', 'multimedia_sin_archivo');
        }
        $multimedia->restore();

        return $multimedia;
    }
}
