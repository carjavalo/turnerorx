<?php

namespace App\Modules\Voice\Services;

/**
 * Arma la lista de audios .mp3 que anuncia un turno (F4-V01):
 * «Turno» + letras del código + número + «por favor diríjase a la caja número» + caja.
 *
 * Mejoras sobre el heredado (una sola letra y números hasta 100):
 * - Códigos de varias letras se deletrean (AC -> «A», «C»).
 * - Un número sin audio propio se arma con centenas: 137 -> «cien» + «treinta y siete»
 *   (no hay «ciento»; se entiende). Si aun así falta un audio, queda en el informe.
 * - Nunca devuelve un archivo que no existe: lo omite y queda en el informe de validación.
 *
 * Los audios viven en public/audio/voz/{frases,letras,numeros}.
 */
final class SecuenciaVoz
{
    public const CARPETA = 'audio/voz';

    /** Frases que usa el anuncio. */
    public const FRASES = ['turno', 'dirigirse-caja-numero'];

    public function __construct(private readonly ?string $raiz = null) {}

    /**
     * Rutas públicas (relativas a la raíz web, con «/» inicial) en orden de reproducción.
     *
     * @return list<string>
     */
    public function anuncio(string $codigoServicio, int $numero, int $caja): array
    {
        return array_values(array_filter(
            array_map(fn (string $archivo) => $this->existe($archivo) ? '/'.self::CARPETA.'/'.$archivo : null, $this->archivos($codigoServicio, $numero, $caja)),
        ));
    }

    /**
     * Archivos que harían falta para anunciar este turno (vacío si están todos).
     *
     * @return list<string>
     */
    public function faltantes(string $codigoServicio, int $numero, int $caja): array
    {
        return array_values(array_filter($this->archivos($codigoServicio, $numero, $caja), fn (string $a) => ! $this->existe($a)));
    }

    /**
     * @return list<string>
     */
    private function archivos(string $codigoServicio, int $numero, int $caja): array
    {
        $archivos = ['frases/turno.mp3'];

        foreach (str_split(strtoupper($codigoServicio)) as $caracter) {
            if (ctype_alpha($caracter)) {
                $archivos[] = "letras/{$caracter}.mp3";
            } elseif ($caracter !== '0' && ctype_digit($caracter)) {
                $archivos[] = "numeros/{$caracter}.mp3";
            }
        }

        return [...$archivos, ...$this->numero($numero), 'frases/dirigirse-caja-numero.mp3', ...$this->numero($caja)];
    }

    /**
     * @return list<string>
     */
    private function numero(int $numero): array
    {
        $centenas = intdiv($numero, 100) * 100;
        $resto = $numero % 100;

        if ($this->existe("numeros/{$numero}.mp3") || $numero <= 100 || $resto === 0) {
            return ["numeros/{$numero}.mp3"];
        }

        return ["numeros/{$centenas}.mp3", "numeros/{$resto}.mp3"];
    }

    private function existe(string $archivo): bool
    {
        return is_file(($this->raiz ?? public_path(self::CARPETA)).'/'.$archivo);
    }
}
