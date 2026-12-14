<?php

namespace App\Modules\NonPresencial\Gmail;

use App\Modules\NonPresencial\Models\GmailConexion;
use App\Shared\Exceptions\BusinessRuleException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/**
 * Buzón de Gmail del canal no presencial (F4-N02, F4-N03), solo lectura.
 *
 * Igual que `GmailService` de Fisiatría, pero con la API REST de Google por el cliente HTTP
 * de Laravel (sin `google/apiclient`) y verificando siempre TLS (DECISIONS: el heredado lo
 * apagaba en local). Los tokens se renuevan solos con el refresh token.
 */
final class ClienteGmail
{
    public const MAX_CORREOS = 30;

    private const AUTORIZAR = 'https://accounts.google.com/o/oauth2/v2/auth';

    private const TOKEN = 'https://oauth2.googleapis.com/token';

    private const API = 'https://gmail.googleapis.com/gmail/v1/users/me';

    private const CACHE_BANDEJA = 'gmail.bandeja';

    public function configurado(): bool
    {
        return filled(config('services.gmail.client_id')) && filled(config('services.gmail.client_secret')) && filled(config('services.gmail.redirect_uri'));
    }

    public function conectado(): bool
    {
        return GmailConexion::activa() !== null;
    }

    public function urlAutorizacion(string $estado): string
    {
        if (! $this->configurado()) {
            throw new BusinessRuleException('Faltan las credenciales de Gmail (GMAIL_CLIENT_ID y GMAIL_CLIENT_SECRET) en el .env.', 'gmail_sin_configurar');
        }

        return self::AUTORIZAR.'?'.http_build_query([
            'client_id' => config('services.gmail.client_id'),
            'redirect_uri' => config('services.gmail.redirect_uri'),
            'response_type' => 'code',
            'scope' => config('services.gmail.scope'),
            'access_type' => 'offline',
            'prompt' => 'consent select_account',
            'include_granted_scopes' => 'true',
            'state' => $estado,
        ], '', '&', PHP_QUERY_RFC3986);
    }

    /**
     * Cambia el código que devuelve Google por los tokens y deja ese buzón como el activo.
     */
    public function conectar(string $codigo, ?int $adminId): GmailConexion
    {
        $token = $this->pedirToken(['grant_type' => 'authorization_code', 'code' => $codigo, 'redirect_uri' => config('services.gmail.redirect_uri')]);
        $perfil = $this->leer(Http::withToken($token['access_token'])->get(self::API.'/profile'));
        $email = (string) ($perfil['emailAddress'] ?? '');

        return DB::transaction(function () use ($email, $token, $adminId): GmailConexion {
            $existente = GmailConexion::query()->where('email', $email)->first();
            $refresh = $token['refresh_token'] ?? $existente?->refresh_token;
            if (blank($refresh)) {
                throw new BusinessRuleException('Google no entregó el permiso permanente. Quite el acceso de la aplicación en la cuenta de Google y conecte otra vez.', 'gmail_sin_refresh');
            }
            GmailConexion::query()->where('activo', true)->update(['activo' => false]);
            Cache::forget(self::CACHE_BANDEJA);

            return GmailConexion::query()->updateOrCreate(['email' => $email], [
                'access_token' => $token['access_token'],
                'refresh_token' => $refresh,
                'expires_at' => $this->vence($token),
                'scope' => $token['scope'] ?? config('services.gmail.scope'),
                'conectado_por' => $adminId,
                'activo' => true,
            ]);
        });
    }

    public function desconectar(): void
    {
        GmailConexion::query()->where('activo', true)->update(['activo' => false]);
        Cache::forget(self::CACHE_BANDEJA);
    }

    /**
     * Correos recientes de la bandeja de entrada. Sin búsqueda se guardan 30 s en caché,
     * porque todos los asesores miran el mismo buzón.
     *
     * @return list<array{id: string, remitente: string, asunto: string, fecha: string, extracto: string, no_leido: bool}>
     */
    public function bandeja(?string $buscar = null, bool $refrescar = false): array
    {
        $traer = fn (): array => $this->traerBandeja($buscar);

        if (filled($buscar)) {
            return $traer();
        }
        if ($refrescar) {
            Cache::forget(self::CACHE_BANDEJA);
        }

        return Cache::remember(self::CACHE_BANDEJA, 30, $traer);
    }

    /**
     * Un correo completo: cabeceras, cuerpo (HTML y texto) y adjuntos.
     *
     * @return array{id: string, remitente: string, destinatario: string, asunto: string, fecha: string, html: string|null, texto: string|null, adjuntos: list<array{parte: string, nombre: string, mime: string, tamano: int}>}
     */
    public function correo(string $id): array
    {
        $mensaje = $this->api("/messages/{$id}", ['format' => 'full']);
        $cabeceras = $this->cabeceras($mensaje['payload']['headers'] ?? []);
        $cuerpo = ['html' => null, 'texto' => null];
        $adjuntos = [];
        $this->recorrer($mensaje['payload'] ?? [], $cuerpo, $adjuntos);

        return [
            'id' => (string) $mensaje['id'],
            'remitente' => $cabeceras['from'] ?? 'Desconocido',
            'destinatario' => $cabeceras['to'] ?? '',
            'asunto' => $cabeceras['subject'] ?? '(Sin asunto)',
            'fecha' => $this->fecha($mensaje)->toIso8601String(),
            'html' => $cuerpo['html'],
            'texto' => $cuerpo['texto'],
            'adjuntos' => $adjuntos,
        ];
    }

    /**
     * Un adjunto, buscado por su parte del mensaje: Gmail cambia el id del adjunto en
     * cada lectura, la parte no cambia. Nombre y tipo salen del correo, no del navegador.
     *
     * @return array{contenido: string, nombre: string, mime: string}
     */
    public function adjunto(string $mensajeId, string $parte): array
    {
        $mensaje = $this->api("/messages/{$mensajeId}", ['format' => 'full']);
        $encontrada = $this->buscarParte($mensaje['payload'] ?? [], $parte);
        $adjuntoId = $encontrada['body']['attachmentId'] ?? null;
        if ($encontrada === null || $adjuntoId === null) {
            throw new BusinessRuleException('Ese adjunto ya no está en el correo.', 'adjunto_no_encontrado');
        }
        $datos = $this->api("/messages/{$mensajeId}/attachments/{$adjuntoId}");

        return [
            'contenido' => $this->base64Url((string) ($datos['data'] ?? '')),
            'nombre' => (string) ($encontrada['filename'] ?? 'adjunto'),
            'mime' => (string) ($encontrada['mimeType'] ?? 'application/octet-stream'),
        ];
    }

    /**
     * @return list<array{id: string, remitente: string, asunto: string, fecha: string, extracto: string, no_leido: bool}>
     */
    private function traerBandeja(?string $buscar): array
    {
        $lista = $this->api('/messages', array_filter(['labelIds' => 'INBOX', 'maxResults' => self::MAX_CORREOS, 'q' => $buscar]));
        $ids = array_map(fn (array $m): string => (string) $m['id'], $lista['messages'] ?? []);
        if ($ids === []) {
            return [];
        }

        $token = $this->token();
        // Varias cabeceras van repetidas en la URL (metadataHeaders=From&metadataHeaders=…).
        $metadatos = '?format=metadata&metadataHeaders=From&metadataHeaders=Subject&metadataHeaders=Date';
        $respuestas = $this->conRed(fn () => Http::pool(fn (Pool $pool) => array_map(
            fn (string $id) => $pool->as($id)->withToken($token)->timeout(15)->get(self::API."/messages/{$id}{$metadatos}"),
            $ids,
        )));

        $correos = [];
        foreach ($ids as $id) {
            $respuesta = $respuestas[$id] ?? null;
            if (! $respuesta instanceof Response || $respuesta->failed()) {
                continue;
            }
            /** @var array<string, mixed> $m */
            $m = $respuesta->json();
            $cabeceras = $this->cabeceras($m['payload']['headers'] ?? []);
            $correos[] = [
                'id' => $id,
                'remitente' => $cabeceras['from'] ?? 'Desconocido',
                'asunto' => $cabeceras['subject'] ?? '(Sin asunto)',
                'fecha' => $this->fecha($m)->toIso8601String(),
                'extracto' => html_entity_decode((string) ($m['snippet'] ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8'),
                'no_leido' => in_array('UNREAD', $m['labelIds'] ?? [], true),
            ];
        }

        return $correos;
    }

    /**
     * GET a la API de Gmail con el token vigente.
     *
     * @param  array<string, mixed>  $consulta
     * @return array<string, mixed>
     */
    private function api(string $ruta, array $consulta = []): array
    {
        $token = $this->token();

        return $this->leer($this->conRed(fn () => Http::withToken($token)->timeout(15)->get(self::API.$ruta, $consulta)));
    }

    /**
     * Token de acceso del buzón activo; si venció, lo renueva con el refresh token.
     */
    private function token(): string
    {
        $conexion = GmailConexion::activa()
            ?? throw new BusinessRuleException('El buzón de Gmail no está conectado. Pídale al administrador que lo conecte.', 'gmail_desconectado');

        if ($conexion->expires_at !== null && $conexion->expires_at->isFuture()) {
            return $conexion->access_token;
        }

        try {
            $nuevo = $this->pedirToken(['grant_type' => 'refresh_token', 'refresh_token' => $conexion->refresh_token]);
        } catch (BusinessRuleException) {
            throw new BusinessRuleException('Google cerró el acceso al buzón de Gmail. El administrador debe conectarlo otra vez.', 'gmail_vencido');
        }
        $conexion->update(['access_token' => $nuevo['access_token'], 'expires_at' => $this->vence($nuevo)]);

        return $nuevo['access_token'];
    }

    /**
     * @param  array<string, mixed>  $datos
     * @return array{access_token: string, refresh_token?: string, expires_in?: int, scope?: string}
     */
    private function pedirToken(array $datos): array
    {
        $respuesta = $this->conRed(fn () => Http::asForm()->timeout(15)->post(self::TOKEN, [
            ...$datos,
            'client_id' => config('services.gmail.client_id'),
            'client_secret' => config('services.gmail.client_secret'),
        ]));
        $token = $respuesta->json();
        if ($respuesta->failed() || ! is_array($token) || blank($token['access_token'] ?? null)) {
            throw new BusinessRuleException('Google no aceptó la autorización. Intente conectar el buzón otra vez.', 'gmail_autorizacion');
        }

        /** @var array{access_token: string, refresh_token?: string, expires_in?: int, scope?: string} $token */
        return $token;
    }

    /**
     * @return array<string, mixed>
     */
    private function leer(Response $respuesta): array
    {
        if ($respuesta->status() === 404) {
            throw new BusinessRuleException('Ese correo ya no está en el buzón.', 'correo_no_encontrado');
        }
        if ($respuesta->failed()) {
            throw new BusinessRuleException('Gmail no respondió como se esperaba. Intente de nuevo en un momento.', 'gmail_error');
        }
        $json = $respuesta->json();

        return is_array($json) ? $json : [];
    }

    /**
     * @template T
     *
     * @param  callable(): T  $peticion
     * @return T
     */
    private function conRed(callable $peticion): mixed
    {
        try {
            return $peticion();
        } catch (ConnectionException) {
            throw new BusinessRuleException('No hay conexión con Gmail. Revise la red e intente de nuevo.', 'gmail_sin_red');
        }
    }

    /**
     * @param  array{expires_in?: int}  $token
     */
    private function vence(array $token): Carbon
    {
        return Carbon::now()->addSeconds(max(60, (int) ($token['expires_in'] ?? 3600) - 60));
    }

    /**
     * @param  array<int, mixed>  $cabeceras
     * @return array<string, string>
     */
    private function cabeceras(array $cabeceras): array
    {
        $resultado = [];
        foreach ($cabeceras as $c) {
            if (is_array($c) && isset($c['name'], $c['value'])) {
                $resultado[strtolower((string) $c['name'])] = (string) $c['value'];
            }
        }

        return $resultado;
    }

    /**
     * @param  array<string, mixed>  $mensaje
     */
    private function fecha(array $mensaje): Carbon
    {
        $ms = $mensaje['internalDate'] ?? null;

        // `internalDate` es la hora en que Gmail recibió el correo, en milisegundos UTC. Se pasa a la
        // zona de la sede: guardada en UTC, la base la leería como hora local (5 horas corrida).
        return is_numeric($ms) ? Carbon::createFromTimestampMs((int) $ms)->setTimezone((string) config('app.timezone')) : Carbon::now();
    }

    /**
     * @param  array<string, mixed>  $parte
     * @param  array{html: string|null, texto: string|null}  $cuerpo
     * @param  list<array{parte: string, nombre: string, mime: string, tamano: int}>  $adjuntos
     */
    private function recorrer(array $parte, array &$cuerpo, array &$adjuntos): void
    {
        $mime = (string) ($parte['mimeType'] ?? '');
        $body = is_array($parte['body'] ?? null) ? $parte['body'] : [];

        if (filled($parte['filename'] ?? null) && isset($body['attachmentId'])) {
            $adjuntos[] = [
                'parte' => (string) ($parte['partId'] ?? ''),
                'nombre' => (string) $parte['filename'],
                'mime' => $mime !== '' ? $mime : 'application/octet-stream',
                'tamano' => (int) ($body['size'] ?? 0),
            ];
        } elseif (isset($body['data'])) {
            if ($mime === 'text/html' && $cuerpo['html'] === null) {
                $cuerpo['html'] = $this->base64Url((string) $body['data']);
            } elseif ($mime === 'text/plain' && $cuerpo['texto'] === null) {
                $cuerpo['texto'] = $this->base64Url((string) $body['data']);
            }
        }

        foreach ($parte['parts'] ?? [] as $sub) {
            if (is_array($sub)) {
                $this->recorrer($sub, $cuerpo, $adjuntos);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $parte
     * @return array<string, mixed>|null
     */
    private function buscarParte(array $parte, string $id): ?array
    {
        if ((string) ($parte['partId'] ?? '') === $id) {
            return $parte;
        }
        foreach ($parte['parts'] ?? [] as $sub) {
            if (is_array($sub) && ($encontrada = $this->buscarParte($sub, $id)) !== null) {
                return $encontrada;
            }
        }

        return null;
    }

    private function base64Url(string $datos): string
    {
        return base64_decode(strtr($datos, '-_', '+/'), false) ?: '';
    }
}
