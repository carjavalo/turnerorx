<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Display\Actions\EliminarMultimedia;
use App\Modules\Display\Actions\OrdenarMultimedia;
use App\Modules\Display\Actions\SubirMultimedia;
use App\Modules\Display\Models\ConfiguracionTv;
use App\Modules\Display\Models\Multimedia;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Configuración de la TV: barra de avisos (F4-D03) y multimedia (F4-D04). Los cambios
 * llegan solos a las TV encendidas en la siguiente consulta.
 */
final class PantallaTvController extends Controller
{
    /** Formatos que Chrome reproduce sin complementos (mov y avi del heredado no siempre). */
    public const FORMATOS = 'jpg,jpeg,png,webp,gif,mp4,webm';

    /** Tope de tamaño en KB. El hosting también limita upload_max_filesize en php.ini. */
    public const MAX_KB = 51200;

    public function edit(): Response
    {
        $config = ConfiguracionTv::actual();

        return Inertia::render('Admin/Tv/Index', [
            // «barra» y no «aviso»: `aviso` es la prop compartida de mensajes de una sola vez.
            'barra' => [
                'activo' => $config->aviso_activo,
                'mensaje' => $config->aviso_mensaje,
                'velocidad' => $config->aviso_velocidad,
            ],
            'multimedia' => Multimedia::query()->orderBy('orden')->orderBy('id')->get()->map(fn (Multimedia $m) => [
                'id' => $m->id,
                'nombre' => $m->nombre,
                'tipo' => $m->tipo->value,
                'duracion' => $m->duracion,
                'activo' => $m->activo,
                'tamano' => $m->tamano,
                'url' => route('admin.tv.multimedia.ver', $m),
            ])->all(),
            'limites' => ['formatos' => self::FORMATOS, 'max_mb' => intdiv(self::MAX_KB, 1024)],
        ]);
    }

    public function avisos(Request $request): RedirectResponse
    {
        $datos = $request->validate([
            'activo' => ['required', 'boolean'],
            'mensaje' => ['required', 'string', 'max:2000'],
            'velocidad' => ['required', 'integer', 'min:10', 'max:300'],
        ]);

        ConfiguracionTv::actual()->update([
            'aviso_activo' => $datos['activo'],
            'aviso_mensaje' => trim($datos['mensaje']),
            'aviso_velocidad' => $datos['velocidad'],
        ]);
        Inertia::flash('exito', 'Barra de avisos guardada.');

        return back();
    }

    public function subir(Request $request, SubirMultimedia $subir): RedirectResponse
    {
        $datos = $request->validate([
            'archivo' => ['required', 'file', 'mimes:'.self::FORMATOS, 'max:'.self::MAX_KB],
            'nombre' => ['required', 'string', 'max:255'],
            'duracion' => ['required', 'integer', 'min:3', 'max:300'],
        ], [
            'archivo.mimes' => 'Use una imagen (JPG, PNG, WebP o GIF) o un video MP4 o WebM.',
            'archivo.max' => 'El archivo pasa de '.intdiv(self::MAX_KB, 1024).' MB.',
            'archivo.uploaded' => 'El servidor no aceptó el archivo; puede ser muy pesado para el hosting.',
        ]);

        $m = $subir($request->file('archivo'), trim($datos['nombre']), (int) $datos['duracion']);
        Inertia::flash('exito', "«{$m->nombre}» agregado a la TV.");

        return back();
    }

    public function actualizar(Request $request, Multimedia $multimedia): RedirectResponse
    {
        $datos = $request->validate([
            'nombre' => ['required', 'string', 'max:255'],
            'duracion' => ['required', 'integer', 'min:3', 'max:300'],
            'activo' => ['required', 'boolean'],
        ]);

        $multimedia->update(['nombre' => trim($datos['nombre']), 'duracion' => $datos['duracion'], 'activo' => $datos['activo']]);
        Inertia::flash('exito', "«{$multimedia->nombre}» actualizado.");

        return back();
    }

    public function ordenar(Request $request, Multimedia $multimedia, OrdenarMultimedia $ordenar): RedirectResponse
    {
        $datos = $request->validate(['direccion' => ['required', 'in:arriba,abajo']]);
        $ordenar($multimedia, $datos['direccion'] === 'arriba' ? -1 : 1);

        return back();
    }

    public function destroy(Multimedia $multimedia, EliminarMultimedia $eliminar): RedirectResponse
    {
        $eliminar($multimedia);
        Inertia::flash('exito', "«{$multimedia->nombre}» eliminado. Si fue un error, restáurelo desde la Papelera.");

        return back();
    }

    /**
     * Vista previa para el administrador, aunque esté inactivo.
     */
    public function ver(Multimedia $multimedia): BinaryFileResponse
    {
        $disco = Storage::disk(Multimedia::DISCO);
        abort_unless($disco->exists($multimedia->archivo), 404);

        return response()->file($disco->path($multimedia->archivo), ['Content-Type' => $multimedia->mime]);
    }
}
