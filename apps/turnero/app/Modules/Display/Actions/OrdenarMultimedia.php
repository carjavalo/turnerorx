<?php

namespace App\Modules\Display\Actions;

use App\Modules\Display\Models\Multimedia;
use Illuminate\Support\Facades\DB;

/**
 * Sube o baja un archivo una posición en la rotación (F4-D04).
 */
final class OrdenarMultimedia
{
    public function __invoke(Multimedia $multimedia, int $direccion): void
    {
        DB::transaction(function () use ($multimedia, $direccion): void {
            $lista = Multimedia::query()->orderBy('orden')->orderBy('id')->lockForUpdate()->get()->values();
            $posicion = $lista->search(fn (Multimedia $m) => $m->id === $multimedia->id);
            $destino = $posicion === false ? false : $posicion + ($direccion < 0 ? -1 : 1);

            if ($destino === false || $destino < 0 || $destino >= $lista->count()) {
                return;
            }

            $orden = $lista->all();
            [$orden[$posicion], $orden[$destino]] = [$orden[$destino], $orden[$posicion]];
            foreach ($orden as $i => $m) {
                if ($m->orden !== $i + 1) {
                    $m->update(['orden' => $i + 1]);
                }
            }
        });
    }
}
