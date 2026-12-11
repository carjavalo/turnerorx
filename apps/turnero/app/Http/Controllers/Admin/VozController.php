<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Catalog\Enums\EstadoServicio;
use App\Modules\Catalog\Models\Caja;
use App\Modules\Catalog\Models\Servicio;
use App\Modules\Voice\Services\AudiosVoz;
use App\Modules\Voice\Services\SecuenciaVoz;
use App\Shared\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Panel de voz (F4-V03): qué audios faltan para anunciar los turnos de la sede, escuchar
 * un anuncio de prueba y subir el .mp3 que falte o se quiera cambiar.
 */
final class VozController extends Controller
{
    public const HASTA_DEFECTO = 300;

    public const MAX_KB = 1024;

    public function index(Request $request, AudiosVoz $audios): Response
    {
        $hasta = min(999, max(1, (int) $request->query('hasta', (string) self::HASTA_DEFECTO)));
        $codigos = $this->codigos();
        $cajas = $this->cajas();

        return Inertia::render('Admin/Voz/Index', [
            'hasta' => $hasta,
            'codigos' => $codigos,
            'cajas' => $cajas,
            'faltantes' => $audios->faltantes($codigos, $cajas, $hasta),
            'conteo' => $audios->conteo(),
            'maxKb' => self::MAX_KB,
        ]);
    }

    /**
     * Secuencia de audios de un anuncio de prueba.
     */
    public function anuncio(Request $request, SecuenciaVoz $voz): JsonResponse
    {
        $datos = $request->validate([
            'codigo' => ['required', 'string', 'max:10', 'regex:/^[A-Za-z0-9-]+$/'],
            'numero' => ['required', 'integer', 'min:1', 'max:9999'],
            'caja' => ['required', 'integer', 'min:1', 'max:9999'],
        ]);
        $args = [(string) $datos['codigo'], (int) $datos['numero'], (int) $datos['caja']];

        return ApiResponse::success(['audio' => $voz->anuncio(...$args), 'faltantes' => $voz->faltantes(...$args)]);
    }

    public function subir(Request $request, AudiosVoz $audios): RedirectResponse
    {
        $datos = $request->validate([
            'ruta' => ['required', 'string', 'regex:'.AudiosVoz::RUTA_VALIDA],
            // finfo reconoce el MP3 como audio/mpeg (a veces audio/mp3 o, sin etiquetas, application/octet-stream con extensión mp3).
            'archivo' => ['required', 'file', 'extensions:mp3', 'mimetypes:audio/mpeg,audio/mp3,audio/mpeg3,application/octet-stream', 'max:'.self::MAX_KB],
        ], [
            'ruta.regex' => 'Use un nombre como letras/A.mp3, numeros/125.mp3 o frases/turno.mp3.',
            'archivo.extensions' => 'Suba un archivo .mp3.',
            'archivo.mimetypes' => 'Suba un archivo .mp3.',
            'archivo.max' => 'El audio pasa de '.intdiv(self::MAX_KB, 1024).' MB.',
        ]);

        $reemplazo = $audios->guardar($request->file('archivo'), $datos['ruta']);
        Inertia::flash('exito', $reemplazo ? "Se reemplazó {$datos['ruta']}." : "Se agregó {$datos['ruta']}.");

        return back();
    }

    /**
     * @return list<string>
     */
    private function codigos(): array
    {
        /** @var list<string> */
        return Servicio::query()->where('estado', EstadoServicio::Activo->value)->whereNotNull('codigo')->orderBy('codigo')->pluck('codigo')->unique()->values()->all();
    }

    /**
     * @return list<int>
     */
    private function cajas(): array
    {
        return Caja::query()->orderBy('numero_caja')->pluck('numero_caja')->map(fn ($n): int => (int) $n)->values()->all();
    }
}
