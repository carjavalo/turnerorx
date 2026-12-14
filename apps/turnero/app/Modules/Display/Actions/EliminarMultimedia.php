<?php

namespace App\Modules\Display\Actions;

use App\Modules\Display\Models\Multimedia;

final class EliminarMultimedia
{
    public function __invoke(Multimedia $multimedia): void
    {
        // Pasa a la Papelera (ADR-13): el archivo se conserva para poder restaurarlo.
        $multimedia->delete();
    }
}
