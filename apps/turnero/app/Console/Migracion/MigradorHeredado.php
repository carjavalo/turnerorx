<?php

namespace App\Console\Migracion;

use App\Modules\NonPresencial\Models\SesionNoPresencial;
use Illuminate\Database\Connection;
use Illuminate\Database\DatabaseManager;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Copia los datos de UBA o Fisiatría a TURNERORX (F5-04, ADR-08, ADR-10).
 *
 * - Idempotente: cada fila copiada queda en `migracion_heredada` y no se vuelve a crear.
 *   Los turnos ya copiados sí se actualizan (estado, asesor, fechas), para poder correrla
 *   una vez de ensayo y otra al cambiar de sistema.
 * - Lo que ya existe en TURNERORX con la misma clave natural (usuario, código de servicio,
 *   número de caja) se reutiliza sin sobrescribirlo.
 * - Solo lee el heredado. Escribe con el query builder (sin observadores), en orden de
 *   dependencias: usuarios, servicios, cajas, asignaciones, turnos, historial, canal no
 *   presencial y aviso de la TV.
 * - Transferencias del heredado: creaban un turno nuevo con el mismo código y número en el
 *   servicio de destino. Aquí un ticket es una fila (P-02): la copia actualiza el turno
 *   original y la transferencia queda en el historial, como las de TURNERORX.
 * - No copia multimedia (los archivos están en el disco del heredado) ni la conexión de
 *   Gmail (sus tokens se vuelven a autorizar).
 */
final class MigradorHeredado
{
    private const CODIGO_VALIDO = '/^[A-Z0-9]+(-[A-Z0-9]+)*$/';

    private const LOTE = 500;

    /** Campos que fija la emisión del turno y no cambian al actualizarlo. */
    private const FIJOS = ['codigo', 'numero', 'servicio_origen_id', 'fecha_operacion', 'fecha_creacion', 'created_at'];

    private Connection $viejo;

    private Connection $nuevo;

    /** @var array<string, array<int, int>> tabla => [id heredado => id nuevo] */
    private array $mapa = [];

    /** @var array<string, array<string, int>> */
    private array $conteo = [];

    /** @var list<string> */
    private array $avisos = [];

    public function __construct(private readonly DatabaseManager $db) {}

    /**
     * @return array{conteo: array<string, array<string, int>>, avisos: list<string>}
     */
    public function migrar(string $conexion, string $origen): array
    {
        $this->viejo = $this->db->connection($conexion);
        $this->nuevo = $this->db->connection();
        $this->conteo = [];
        $this->avisos = [];
        $this->cargarMapa($origen);

        $this->usuarios($origen);
        $this->servicios($origen);
        $this->cajas($origen);
        $this->asignaciones();
        $this->turnos($origen);
        $this->historial($origen);
        $this->noPresencial($origen);
        $this->avisoTv($origen);

        if ($this->viejo->getSchemaBuilder()->hasTable('multimedia')) {
            $n = $this->viejo->table('multimedia')->count();
            if ($n > 0) {
                $this->avisar("Multimedia: {$n} archivos del heredado no se copian; súbalos de nuevo en Pantalla TV.");
            }
        }

        return ['conteo' => $this->conteo, 'avisos' => $this->avisos];
    }

    private function usuarios(string $origen): void
    {
        /** @var array<string, int> $existentes */
        $existentes = $this->nuevo->table('users')->pluck('id', 'nombre_usuario')->all();
        $cedulas = array_flip(array_map('strval', array_filter($this->nuevo->table('users')->pluck('cedula')->all())));
        $correos = array_flip(array_map(fn ($c) => strtolower((string) $c), array_filter($this->nuevo->table('users')->pluck('correo_electronico')->all())));

        foreach ($this->viejo->table('users')->orderBy('id')->get() as $u) {
            $id = (int) $u->id;
            if (isset($this->mapa['users'][$id])) {
                $this->contar('users', 'existentes');

                continue;
            }

            $usuario = $this->nombreUsuario($u);
            if (isset($existentes[$usuario])) {
                $this->registrar($origen, 'users', $id, (int) $existentes[$usuario]);
                $this->contar('users', 'existentes');
                $this->avisar("Usuario «{$usuario}» ya existía en TURNERO: se usa ese y no se cambia.");

                continue;
            }

            $cedula = $this->texto($u->cedula ?? null);
            if ($cedula !== null && isset($cedulas[$cedula])) {
                $this->avisar("Usuario «{$usuario}»: la cédula se repite con otro usuario; quedó vacía.");
                $cedula = null;
            }
            $correo = $this->texto($u->correo_electronico ?? null) ?? $this->texto($u->email ?? null);
            if ($correo !== null && (! filter_var($correo, FILTER_VALIDATE_EMAIL) || isset($correos[strtolower($correo)]))) {
                $this->avisar("Usuario «{$usuario}»: el correo está repetido o no es válido; quedó vacío.");
                $correo = null;
            }

            // Los hashes bcrypt del heredado sirven tal cual: cada quien entra con su clave de siempre.
            $clave = (string) $u->password;
            if (preg_match('/^\$(2[aby]|argon2i|argon2id)\$/', $clave) !== 1) {
                $clave = bcrypt(Str::random(40));
                $this->avisar("Usuario «{$usuario}»: la contraseña no estaba cifrada; el administrador debe asignarle una nueva.");
            }

            $nuevoId = (int) $this->nuevo->table('users')->insertGetId([
                'nombre_completo' => $this->texto($u->nombre_completo ?? null) ?? $this->texto($u->name ?? null) ?? $usuario,
                'correo_electronico' => $correo,
                'rol' => in_array($u->rol ?? null, ['Administrador', 'Asesor'], true) ? $u->rol : 'Asesor',
                'cedula' => $cedula,
                'nombre_usuario' => $usuario,
                'password' => $clave,
                'created_at' => $u->created_at ?? Carbon::now(),
                'updated_at' => $u->updated_at ?? Carbon::now(),
            ]);
            $existentes[$usuario] = $nuevoId;
            if ($cedula !== null) {
                $cedulas[$cedula] = true;
            }
            if ($correo !== null) {
                $correos[strtolower($correo)] = true;
            }
            $this->registrar($origen, 'users', $id, $nuevoId);
            $this->contar('users', 'nuevos');
        }
    }

    private function servicios(string $origen): void
    {
        /** @var array<string, int> $porCodigo */
        $porCodigo = $this->nuevo->table('servicios')->whereNotNull('codigo')->pluck('id', 'codigo')->all();
        // Primero los principales: los subservicios necesitan a su padre.
        $ordenados = $this->viejo->table('servicios')->orderBy('id')->get()
            ->sortBy(fn (object $s) => $s->servicio_padre_id === null ? 0 : 1)->values();

        foreach ($ordenados as $s) {
            $id = (int) $s->id;
            if (isset($this->mapa['servicios'][$id])) {
                $this->contar('servicios', 'existentes');

                continue;
            }

            $codigo = $this->texto($s->codigo ?? null);
            $codigo = $codigo === null ? null : strtoupper($codigo);
            if ($codigo !== null && isset($porCodigo[$codigo])) {
                $this->registrar($origen, 'servicios', $id, (int) $porCodigo[$codigo]);
                $this->contar('servicios', 'existentes');

                continue;
            }
            if ($codigo !== null && (strlen($codigo) > 10 || preg_match(self::CODIGO_VALIDO, $codigo) !== 1)) {
                $this->avisar("Servicio «{$s->nombre}»: el código «{$codigo}» no es válido en TURNERO (letras, números y guion, hasta 10); quedó sin código.");
                $codigo = null;
            }

            $padre = null;
            if ($s->servicio_padre_id !== null) {
                $padre = $this->mapa['servicios'][(int) $s->servicio_padre_id] ?? null;
                if ($padre === null) {
                    $this->avisar("Servicio «{$s->nombre}»: su servicio principal no existe en el heredado; se omitió.");
                    $this->contar('servicios', 'omitidos');

                    continue;
                }
            }

            $nuevoId = (int) $this->nuevo->table('servicios')->insertGetId([
                'nombre' => (string) $s->nombre,
                'descripcion' => $this->recortar($s->descripcion ?? null, 500),
                'nivel' => $padre === null ? 'servicio' : 'subservicio',
                'servicio_padre_id' => $padre,
                'estado' => ($s->estado ?? 'activo') === 'inactivo' ? 'inactivo' : 'activo',
                'codigo' => $codigo,
                'orden' => max(0, (int) ($s->orden ?? 0)),
                'ocultar_turno' => (bool) ($s->ocultar_turno ?? false),
                'requiere_priorizacion' => (bool) ($s->requiere_priorizacion ?? false),
                'created_at' => $s->created_at ?? Carbon::now(),
                'updated_at' => $s->updated_at ?? Carbon::now(),
            ]);
            if ($codigo !== null) {
                $porCodigo[$codigo] = $nuevoId;
            }
            $this->registrar($origen, 'servicios', $id, $nuevoId);
            $this->contar('servicios', 'nuevos');
        }
    }

    private function cajas(string $origen): void
    {
        /** @var array<int, int> $porNumero */
        $porNumero = $this->nuevo->table('cajas')->pluck('id', 'numero_caja')->all();

        foreach ($this->viejo->table('cajas')->orderBy('id')->get() as $c) {
            $id = (int) $c->id;
            $numero = (int) $c->numero_caja;
            if (isset($this->mapa['cajas'][$id])) {
                $this->contar('cajas', 'existentes');

                continue;
            }
            if (isset($porNumero[$numero])) {
                $this->registrar($origen, 'cajas', $id, (int) $porNumero[$numero]);
                $this->contar('cajas', 'existentes');

                continue;
            }
            if ($numero < 1) {
                $this->avisar("Caja «{$c->nombre}»: número {$numero} no válido; se omitió.");
                $this->contar('cajas', 'omitidos');

                continue;
            }

            $nuevoId = (int) $this->nuevo->table('cajas')->insertGetId([
                'nombre' => (string) $c->nombre,
                'descripcion' => $this->recortar($c->descripcion ?? null, 500),
                'estado' => ($c->estado ?? 'activa') === 'inactiva' ? 'inactiva' : 'activa',
                'ubicacion' => $this->texto($c->ubicacion ?? null),
                'numero_caja' => $numero,
                'created_at' => $c->created_at ?? Carbon::now(),
                'updated_at' => $c->updated_at ?? Carbon::now(),
            ]);
            $porNumero[$numero] = $nuevoId;
            $this->registrar($origen, 'cajas', $id, $nuevoId);
            $this->contar('cajas', 'nuevos');
        }
    }

    private function asignaciones(): void
    {
        foreach ($this->viejo->table('user_servicio')->get() as $a) {
            $usuario = $this->mapa['users'][(int) $a->user_id] ?? null;
            $servicio = $this->mapa['servicios'][(int) $a->servicio_id] ?? null;
            if ($usuario === null || $servicio === null) {
                $this->contar('user_servicio', 'omitidos');

                continue;
            }
            $nueva = $this->nuevo->table('user_servicio')->insertOrIgnore([
                'user_id' => $usuario, 'servicio_id' => $servicio, 'created_at' => Carbon::now(), 'updated_at' => Carbon::now(),
            ]);
            $this->contar('user_servicio', $nueva > 0 ? 'nuevos' : 'existentes');
        }
    }

    private function turnos(string $origen): void
    {
        /** @var array<string, int> $codigos */
        $codigos = $this->nuevo->table('servicios')->whereNotNull('codigo')->pluck('id', 'codigo')->all();
        $finalizacion = $this->viejo->getSchemaBuilder()->hasColumn('turnos', 'fecha_finalizacion');
        // Un turno nuevo puede venir de varios viejos (original y copia transferida): manda el último.
        $ultimoViejo = [];
        foreach ($this->mapa['turnos'] ?? [] as $viejo => $nuevo) {
            $ultimoViejo[$nuevo] = max($ultimoViejo[$nuevo] ?? 0, $viejo);
        }

        $this->viejo->table('turnos')->orderBy('id')->chunk(self::LOTE, function ($lote) use ($origen, $codigos, $finalizacion, &$ultimoViejo): void {
            foreach ($lote as $t) {
                $this->turno($origen, $t, $codigos, $finalizacion, $ultimoViejo);
            }
        });
    }

    /**
     * @param  array<string, int>  $codigos
     * @param  array<int, int>  $ultimoViejo
     */
    private function turno(string $origen, object $t, array $codigos, bool $finalizacion, array &$ultimoViejo): void
    {
        $id = (int) $t->id;
        $servicio = $this->mapa['servicios'][(int) $t->servicio_id] ?? null;
        if ($servicio === null) {
            $this->avisar("Turno {$t->codigo}-{$t->numero} (id {$id}): su servicio no se migró; se omitió.");
            $this->contar('turnos', 'omitidos');

            return;
        }
        $fila = $this->filaTurno($t, $servicio, $codigos, $finalizacion);
        $cambiables = array_diff_key($fila, array_flip(self::FIJOS));

        if (isset($this->mapa['turnos'][$id])) {
            $nuevoId = $this->mapa['turnos'][$id];
            if (($ultimoViejo[$nuevoId] ?? $id) === $id) {
                $this->nuevo->table('turnos')->where('id', $nuevoId)->update($cambiables);
                $this->contar('turnos', 'actualizados');
            } else {
                $this->contar('turnos', 'existentes');
            }

            return;
        }

        $existente = $this->nuevo->table('turnos')
            ->where('servicio_origen_id', $fila['servicio_origen_id'])
            ->where('fecha_operacion', $fila['fecha_operacion'])
            ->where('numero', $fila['numero'])
            ->first();

        if ($existente === null) {
            $nuevoId = (int) $this->nuevo->table('turnos')->insertGetId($fila);
            $this->registrar($origen, 'turnos', $id, $nuevoId);
            $ultimoViejo[$nuevoId] = $id;
            $this->contar('turnos', 'nuevos');

            return;
        }

        if (! str_starts_with((string) ($t->observaciones ?? ''), 'Transferido desde')) {
            $this->avisar("Turno {$t->codigo}-{$t->numero} del {$fila['fecha_operacion']} (id {$id}) repite código y número de otro; se omitió.");
            $this->contar('turnos', 'omitidos');

            return;
        }

        // Copia de una transferencia: el turno sigue siendo el mismo, ahora en el destino.
        $this->nuevo->table('turnos')->where('id', $existente->id)->update($cambiables);
        if ($existente->asesor_id !== null) {
            $this->nuevo->table('turno_historial')->insert([
                'turno_original_id' => $existente->id,
                'codigo' => $existente->codigo,
                'numero' => $existente->numero,
                'servicio_id' => $servicio,
                'servicio_origen_id' => $existente->servicio_origen_id,
                'fecha_operacion' => $existente->fecha_operacion,
                'caja_id' => $existente->caja_id,
                'asesor_id' => $existente->asesor_id,
                'estado' => 'pendiente',
                'prioridad' => $existente->prioridad,
                'fecha_creacion' => $existente->fecha_creacion,
                'fecha_llamado' => $existente->fecha_llamado,
                'observaciones' => $fila['observaciones'],
                'fecha_backup' => $fila['created_at'],
                'tipo_backup' => 'actualizacion',
                'datos_adicionales' => json_encode([
                    'transferencia' => [
                        'desde' => (int) $existente->servicio_id,
                        'hacia' => $servicio,
                        'asesor_id' => (int) $existente->asesor_id,
                        'caja_id' => $existente->caja_id === null ? null : (int) $existente->caja_id,
                        'posicion' => 'heredado',
                        'duracion' => (int) ($existente->duracion_atencion ?? 0),
                    ],
                    'heredado' => ['origen' => $origen, 'id' => $id],
                ]),
                'created_at' => Carbon::now(),
                'updated_at' => Carbon::now(),
            ]);
        }
        $this->registrar($origen, 'turnos', $id, (int) $existente->id);
        $ultimoViejo[(int) $existente->id] = $id;
        $this->contar('turnos', 'transferencias');
    }

    /**
     * @param  array<string, int>  $codigos
     * @return array<string, mixed>
     */
    private function filaTurno(object $t, int $servicio, array $codigos, bool $finalizacion): array
    {
        $codigo = strtoupper(trim((string) $t->codigo));
        $creado = Carbon::parse($t->fecha_creacion);
        $estado = in_array($t->estado, ['pendiente', 'llamado', 'atendido', 'aplazado', 'cancelado'], true) ? $t->estado : 'cancelado';
        $atencion = $t->fecha_atencion ?? null;
        // Sin fecha_finalizacion (Fisiatría), el heredado marcaba fecha_atencion al terminar.
        $fin = $finalizacion ? ($t->fecha_finalizacion ?? null) : ($estado === 'atendido' ? $atencion : null);

        return [
            'codigo' => Str::limit($codigo, 20, ''),
            'numero' => max(0, (int) $t->numero),
            'servicio_id' => $servicio,
            'servicio_origen_id' => $codigos[$codigo] ?? $servicio,
            'fecha_operacion' => $creado->toDateString(),
            'orden_cola' => (int) $t->numero,
            'caja_id' => $t->caja_id === null ? null : ($this->mapa['cajas'][(int) $t->caja_id] ?? null),
            'asesor_id' => $t->asesor_id === null ? null : ($this->mapa['users'][(int) $t->asesor_id] ?? null),
            'estado' => $estado,
            'prioridad' => $this->prioridad($t->prioridad ?? null),
            'fecha_creacion' => $creado,
            'fecha_llamado' => $t->fecha_llamado ?? null,
            'fecha_atencion' => $atencion,
            'fecha_finalizacion' => $fin,
            'duracion_atencion' => $t->duracion_atencion === null ? null : max(0, (int) $t->duracion_atencion),
            'observaciones' => $t->observaciones ?? null,
            'created_at' => $t->created_at ?? $creado,
            'updated_at' => $t->updated_at ?? $creado,
        ];
    }

    private function historial(string $origen): void
    {
        /** @var array<string, int> $codigos */
        $codigos = $this->nuevo->table('servicios')->whereNotNull('codigo')->pluck('id', 'codigo')->all();
        $finalizacion = $this->viejo->getSchemaBuilder()->hasColumn('turno_historial', 'fecha_finalizacion');

        $this->viejo->table('turno_historial')->orderBy('id')->chunk(self::LOTE, function ($lote) use ($origen, $codigos, $finalizacion): void {
            foreach ($lote as $h) {
                $id = (int) $h->id;
                if (isset($this->mapa['turno_historial'][$id])) {
                    $this->contar('turno_historial', 'existentes');

                    continue;
                }
                $servicio = $this->mapa['servicios'][(int) $h->servicio_id] ?? null;
                if ($servicio === null) {
                    $this->contar('turno_historial', 'omitidos');

                    continue;
                }
                $fila = $this->filaTurno($h, $servicio, $codigos, $finalizacion);
                $datos = is_string($h->datos_adicionales ?? null) ? json_decode($h->datos_adicionales, true) : null;
                unset($fila['orden_cola']);

                $nuevoId = (int) $this->nuevo->table('turno_historial')->insertGetId([
                    ...$fila,
                    'turno_original_id' => $h->turno_original_id === null ? null : ($this->mapa['turnos'][(int) $h->turno_original_id] ?? null),
                    'fecha_backup' => $h->fecha_backup ?? $fila['fecha_creacion'],
                    'tipo_backup' => in_array($h->tipo_backup ?? null, ['creacion', 'actualizacion', 'eliminacion'], true) ? $h->tipo_backup : 'actualizacion',
                    // Lo que traía el heredado va aparte, para no confundirlo con los datos de TURNERO.
                    'datos_adicionales' => json_encode([...(is_array($datos) ? ['anterior' => $datos] : []), 'heredado' => ['origen' => $origen, 'id' => $id]]),
                ]);
                $this->registrar($origen, 'turno_historial', $id, $nuevoId);
                $this->contar('turno_historial', 'nuevos');
            }
        });
    }

    private function noPresencial(string $origen): void
    {
        $esquema = $this->viejo->getSchemaBuilder();
        if (! $esquema->hasTable('canal_no_presencial_historial')) {
            return;
        }
        $gmail = $esquema->hasColumn('canal_no_presencial_historial', 'gmail_message_id');

        foreach ($this->viejo->table('canal_no_presencial_historial')->orderBy('id')->get() as $n) {
            $id = (int) $n->id;
            if (isset($this->mapa['canal_no_presencial'][$id])) {
                $this->contar('canal_no_presencial', 'existentes');

                continue;
            }
            $usuario = $this->mapa['users'][(int) $n->user_id] ?? null;
            if ($usuario === null) {
                $this->contar('canal_no_presencial', 'omitidos');

                continue;
            }
            $mensaje = $gmail ? $this->texto($n->gmail_message_id ?? null) : null;
            if ($mensaje !== null && $this->nuevo->table('sesiones_no_presenciales')->where('gmail_message_id', $mensaje)->exists()) {
                $mensaje = null;
            }
            $inicio = Carbon::parse($n->inicio);
            $fin = $n->fin === null ? null : Carbon::parse($n->fin);
            $duracion = match (true) {
                $fin === null => 0,
                $n->duracion_minutos !== null => (int) $n->duracion_minutos * 60,
                default => max(0, (int) $inicio->diffInSeconds($fin)),
            };

            $recibido = $gmail && ($n->fecha_recepcion_correo ?? null) !== null ? Carbon::parse($n->fecha_recepcion_correo) : null;
            $nuevoId = (int) $this->nuevo->table('sesiones_no_presenciales')->insertGetId([
                'user_id' => $usuario,
                'actividad' => (string) $n->actividad,
                'inicio' => $inicio,
                // Una actividad que quedó abierta en el heredado se cierra al migrar.
                'fin' => $fin ?? $inicio,
                'duracion_segundos' => $duracion,
                'gmail_message_id' => $mensaje,
                'remitente' => $gmail ? $this->recortar($n->remitente ?? null, 250) : null,
                'asunto' => $gmail ? $this->recortar($n->asunto ?? null, 250) : null,
                'fecha_recepcion_correo' => $recibido,
                'espera_segundos' => SesionNoPresencial::desdeLaLlegada($recibido, $inicio),
                'resolucion_segundos' => SesionNoPresencial::desdeLaLlegada($recibido, $fin ?? $inicio),
                'created_at' => $n->created_at ?? $inicio,
                'updated_at' => $n->updated_at ?? $inicio,
            ]);
            $this->registrar($origen, 'canal_no_presencial', $id, $nuevoId);
            $this->contar('canal_no_presencial', 'nuevos');
        }
    }

    private function avisoTv(string $origen): void
    {
        if (! $this->viejo->getSchemaBuilder()->hasTable('tv_configs') || isset($this->mapa['tv_configs'])) {
            return;
        }
        $tv = $this->viejo->table('tv_configs')->orderBy('id')->first();
        if ($tv === null) {
            return;
        }
        $datos = [
            'aviso_mensaje' => Str::limit((string) $tv->ticker_message, 2000, ''),
            'aviso_velocidad' => min(600, max(5, (int) $tv->ticker_speed)),
            'aviso_activo' => (bool) $tv->ticker_enabled,
            'updated_at' => Carbon::now(),
        ];
        $actual = $this->nuevo->table('configuracion_tv')->orderBy('id')->value('id');
        if ($actual === null) {
            $actual = $this->nuevo->table('configuracion_tv')->insertGetId([...$datos, 'created_at' => Carbon::now()]);
        } else {
            $this->nuevo->table('configuracion_tv')->where('id', $actual)->update($datos);
        }
        $this->registrar($origen, 'tv_configs', (int) $tv->id, (int) $actual);
        $this->contar('tv_configs', 'nuevos');
    }

    private function nombreUsuario(object $u): string
    {
        $base = $this->texto($u->nombre_usuario ?? null)
            ?? Str::before((string) ($this->texto($u->email ?? null) ?? $this->texto($u->correo_electronico ?? null)), '@');
        $limpio = Str::limit((string) preg_replace('/[^A-Za-z0-9._-]/', '', Str::ascii($base)), 50, '');

        return $limpio !== '' ? $limpio : "usuario{$u->id}";
    }

    private function prioridad(mixed $valor): int
    {
        if (is_numeric($valor)) {
            return min(5, max(1, (int) $valor));
        }

        return $valor === 'prioritaria' ? 5 : 3;
    }

    private function texto(mixed $valor): ?string
    {
        $t = is_scalar($valor) ? trim((string) $valor) : '';

        return $t === '' ? null : $t;
    }

    private function recortar(mixed $valor, int $largo): ?string
    {
        $t = $this->texto($valor);

        return $t === null ? null : Str::limit($t, $largo, '');
    }

    private function cargarMapa(string $origen): void
    {
        $this->mapa = [];
        foreach ($this->nuevo->table('migracion_heredada')->where('origen', $origen)->get(['tabla', 'id_heredado', 'id_nuevo']) as $m) {
            $this->mapa[(string) $m->tabla][(int) $m->id_heredado] = (int) $m->id_nuevo;
        }
    }

    private function registrar(string $origen, string $tabla, int $viejo, int $nuevo): void
    {
        $this->nuevo->table('migracion_heredada')->insert([
            'origen' => $origen, 'tabla' => $tabla, 'id_heredado' => $viejo, 'id_nuevo' => $nuevo,
            'created_at' => Carbon::now(), 'updated_at' => Carbon::now(),
        ]);
        $this->mapa[$tabla][$viejo] = $nuevo;
    }

    private function contar(string $tabla, string $tipo): void
    {
        $this->conteo[$tabla] ??= ['nuevos' => 0, 'existentes' => 0, 'actualizados' => 0, 'omitidos' => 0, 'transferencias' => 0];
        $this->conteo[$tabla][$tipo]++;
    }

    private function avisar(string $aviso): void
    {
        $this->avisos[] = $aviso;
    }
}
