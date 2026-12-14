<?php

namespace App\Modules\Display\Actions;

use App\Modules\Display\Models\Multimedia;
use Illuminate\Support\Facades\Storage;

final class EliminarMultimedia
{
    public function __invoke(Multimedia $multimedia): void
    {
        $multimedia->delete();
        Storage::disk(Multimedia::DISCO)->delete($multimedia->archivo);
    }
}
