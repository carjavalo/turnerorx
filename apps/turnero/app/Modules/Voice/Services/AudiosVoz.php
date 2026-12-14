<?php

namespace App\Modules\Voice\Services;

use App\Shared\Exceptions\BusinessRuleException;
use Illuminate\Http\UploadedFile;

/**
 * Revisión y reemplazo de los audios del anuncio (F4-V03, panel de voz del heredado).
 *
 * El heredado generaba los audios con eSpeak-NG desde el servidor; en cPanel no hay
 * programas externos, así que aquí el administrador sube el .mp3 grabado (o generado en
 * otro equipo) con el nombre que falta. Solo se aceptan los nombres que usa el anuncio:
 * nunca un archivo fuera de public/audio/voz.
 */
final class AudiosVoz
{
    /** frases/<nombre>, letras/<A-Z> o numeros/<1-9999>. */
    public const RUTA_VALIDA = '#^(frases/[a-z0-9-]{1,40}|letras/[A-Z]|numeros/[1-9][0-9]{0,3})\.mp3$#';

    public function __construct(
        private readonly SecuenciaVoz $voz,
        private readonly ?string $raiz = null,
    ) {}

    /**
     * Audios que faltan para anunciar los turnos 1..$hasta de cada código y cada caja.
     *
     * @param  list<string>  $codigos
     * @param  list<int>  $cajas
     * @return list<string>
     */
    public function faltantes(array $codigos, array $cajas, int $hasta): array
    {
        $cajas = $cajas === [] ? [1] : $cajas;
        $faltantes = [];
        foreach ($codigos as $codigo) {
            foreach (range(1, max(1, $hasta)) as $numero) {
                array_push($faltantes, ...$this->voz->faltantes($codigo, $numero, $cajas[0]));
            }
        }
        foreach ($cajas as $caja) {
            array_push($faltantes, ...$this->voz->faltantes($codigos[0] ?? 'A', 1, $caja));
        }
        $faltantes = array_values(array_unique($faltantes));
        sort($faltantes, SORT_NATURAL);

        return $faltantes;
    }

    /**
     * Cuántos .mp3 hay por carpeta.
     *
     * @return array{frases: int, letras: int, numeros: int}
     */
    public function conteo(): array
    {
        $contar = fn (string $carpeta): int => count(glob($this->raiz()."/{$carpeta}/*.mp3") ?: []);

        return ['frases' => $contar('frases'), 'letras' => $contar('letras'), 'numeros' => $contar('numeros')];
    }

    /**
     * Guarda (o reemplaza) un audio. Devuelve si ya existía.
     */
    public function guardar(UploadedFile $archivo, string $ruta): bool
    {
        if (preg_match(self::RUTA_VALIDA, $ruta) !== 1) {
            throw new BusinessRuleException('El nombre no corresponde a un audio del anuncio.', 'ruta_voz_invalida', 422);
        }

        $destino = $this->raiz().'/'.$ruta;
        $existia = is_file($destino);
        $archivo->move(dirname($destino), basename($destino));

        return $existia;
    }

    private function raiz(): string
    {
        return $this->raiz ?? public_path(SecuenciaVoz::CARPETA);
    }
}
