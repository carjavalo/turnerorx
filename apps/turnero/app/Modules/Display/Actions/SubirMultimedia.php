<?php

namespace App\Modules\Display\Actions;

use App\Modules\Display\Enums\TipoMultimedia;
use App\Modules\Display\Models\Multimedia;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * Guarda un archivo de la TV (F4-D04) al final de la rotación. El tipo sale del contenido
 * del archivo (mime real), no de la extensión que mandó el navegador.
 */
final class SubirMultimedia
{
    public function __invoke(UploadedFile $archivo, string $nombre, int $duracion): Multimedia
    {
        $mime = (string) $archivo->getMimeType();
        $ruta = $archivo->store(Multimedia::CARPETA, Multimedia::DISCO);

        return DB::transaction(fn () => Multimedia::query()->create([
            'nombre' => $nombre,
            'archivo' => (string) $ruta,
            'tipo' => str_starts_with($mime, 'video/') ? TipoMultimedia::Video : TipoMultimedia::Imagen,
            'mime' => $mime,
            'orden' => (int) Multimedia::query()->lockForUpdate()->max('orden') + 1,
            'duracion' => $duracion,
            'activo' => true,
            'tamano' => (int) $archivo->getSize(),
        ]));
    }
}
