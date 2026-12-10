# Caracterización del Sistema — UBA (`Turnerouba`)

**Repositorio:** `c:\Users\jesalazar\Desktop\Projects HUV\Turnerouba` (rama `main`, commit `7382e6e`)  
**Base de evidencia:** Inspección estática de código fuente, rutas, bootstrap, configuración y migraciones.

---

## 1. Arquitectura y puntos de entrada

UBA es una **aplicación web monolítica en Laravel 12** (PHP `^8.2`) que sirve múltiples interfaces de usuario desde una única base de código:
- **Entrada HTTP:** `bootstrap/app.php` carga `routes/web.php` y `routes/console.php`, registra el health check `/up`, reemplaza el middleware `VerifyCsrfToken` de Laravel por `App\Http\Middleware\VerifyCsrfToken`, agrega `App\Http\Middleware\EnsureSessionCompatibility` al grupo `web` y configura renderizado personalizado de excepciones para errores de conexión a base de datos (`SQLSTATE[HY000]` códigos `2002`, `1045`, `1049`) devolviendo `errors.database-connection` o JSON `503`.
- **Bootstrap de Service Provider:** `App\Providers\AppServiceProvider::boot()` (`app/Providers/AppServiceProvider.php:20-67`) sobrescribe dinámicamente `app.url`, `session.domain`, `session.secure`, `session.same_site` y `session.http_only` en cada petición HTTP (fuera de consola) e inicializa `App\Broadcasting\TurneroBroadcaster::init()`.
- **Enrutamiento (`routes/web.php`):** 293 líneas que definen:
  - Autenticación pública (`/`, `/login`, `/admin`, `/logout`, `/api/auth-check`, `/api/csrf-token`, `/debug/csrf` en entorno `local`).
  - Panel administrativo (`auth`, `admin.role`, `update.user.activity`, `clean.expired.boxes`): dashboard, usuarios, cajas, servicios, asignación de servicios, turnos, tv-config/multimedia, limpieza de sesiones, turnos de emergencia, gráficos/estadísticas, reportes, soporte y panel de voz.
  - Panel de asesor (`auth`, `asesor.role`, `update.user.activity`, `clean.expired.boxes`): selección de caja, dashboard, llamar/marcar atendido/aplazar/volver a llamar/rellamar/transferir turnos, historial y canal no presencial.
  - Kiosko/Atril público (`/turnos`, `/turnos/menu`, `/turnos/seleccionar`, `/turnos/crear-con-prioridad`, `/turnos/ticket/{turno}`, `/atril`).
  - Pantallas públicas de TV y móvil (`/tv`, `/movil`, `/multimedia/serve/{encodedPath}`, y endpoints `no.session.api` `/api/tv-config`, `/api/multimedia`, `/api/turnos-llamados`, `/api/turno-status/{turno}`).

---

## 2. Límites Frontend / Backend y unidades de ejecución

- **Backend:** PHP 8.2+ / Laravel 12 con `14` controladores (`app/Http/Controllers/`), `10` clases de middleware (`app/Http/Middleware/`), `8` modelos Eloquent (`app/Models/`), `App\Services\VoiceService`, `App\Events\TurnoLlamado`, `App\Broadcasting\TurneroBroadcaster` y `4` comandos Artisan (`CleanExpiredSessions`, `SwitchEnvironment`, `TestOcultarTurno`, `UpdatePusherConfig`).
- **Frontend:** Plantillas Blade renderizadas en servidor (`resources/views/`) con Tailwind CSS v4 (`@tailwindcss/vite`), Vite (`vite.config.js`), Alpine.js (`^3.14.9`), Axios (`^1.8.2`) y `laravel-echo` / `pusher-js`.
- **Tiempo real y audio:**
  - `TurneroBroadcaster` dispara eventos Pusher (`turno-llamado` en canal público) usando `config/broadcasting.php` (por defecto `127.0.0.1:6001` si faltan variables `PUSHER_*`).
  - `VoiceService` ensambla URLs de clips `.mp3` pre-generados en `public/audio/turnero/voice/{frases,letras,numeros}/` (generados offline mediante scripts Python/Piper en la raíz del repo).
- **Scripts operativos/despliegue en raíz:** `.htaccess` (Apache/cPanel), `start-local-server.bat/.sh`, `start-server-local.bat`, `start-server-network.bat`, `switch-env.bat/.sh`, `clear-sessions.bat`, `fix-session-419.bat`, `test-session-config.bat`, `download_piper.ps1`, `setup_piper.ps1`, `install_piper_simple.ps1`, `generate_*.py`, `regenerate_voice_louder.py`, `cookies.txt`, `test.wav`, `turnero_huv_final.sql`.

---

## 3. Almacenes de datos y modelos

- **Base de datos principal:** MySQL / SQLite configurado vía variables `DB_*` (`config/database.php`), con `28` archivos de migración en `database/migrations/`.
- **Entidades principales (`app/Models/`):**
  - `User`: roles (`Administrador`, `Asesor`), seguimiento de sesión (`session_id`, `session_start`, `last_activity`, `last_ip`), estado del asesor (`estado_asesor`), canal no presencial (`actividad_canal_no_presencial`, `inicio_canal_no_presencial`), relación muchos a muchos `servicios()`.
  - `Caja`: módulos/ventanillas de atención (`numero_caja`, `estado`, `asesor_activo_id`, `session_id`, `fecha_asignacion`, `ip_asesor`), timeout de ocupación de 15 minutos (`Caja::estaOcupada()`).
  - `Servicio`: servicios jerárquicos (`nivel`: `servicio` | `subservicio`, `servicio_padre_id`, `codigo`, `orden`, `ocultar_turno`, `requiere_priorizacion`).
  - `Turno`: turnos de cola (`codigo`, `numero`, `servicio_id`, `caja_id`, `asesor_id`, `estado`, `prioridad` entero, `fecha_creacion`, `fecha_llamado`, `fecha_atencion`, `fecha_finalizacion`, `duracion_atencion`, `observaciones`). Eventos Eloquent (`created`, `updated`, `deleting`) registran copias automáticas en `TurnoHistorial`.
  - `TurnoHistorial`: bitácora/respaldo del ciclo de vida de `Turno`.
  - `CanalNoPresencialHistorial`: registro de actividades en canal no presencial del asesor.
  - `TvConfig` y `Multimedia`: configuración de pantalla TV y lista de reproducción multimedia.

---

## 4. Claves de entorno y configuración (solo nombres)

Observadas en `.env` (valores redactados):
- Aplicación: `APP_NAME`, `APP_ENV`, `APP_KEY`, `APP_DEBUG`, `APP_URL`, `APP_LOCALE`, `APP_FALLBACK_LOCALE`, `APP_FAKER_LOCALE`, `APP_MAINTENANCE_DRIVER`, `PHP_CLI_SERVER_WORKERS`, `BCRYPT_ROUNDS`
- Logs: `LOG_CHANNEL`, `LOG_STACK`, `LOG_DEPRECATIONS_CHANNEL`, `LOG_LEVEL`
- Base de datos: `DB_CONNECTION`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`
- Sesión / Caché / Colas / Broadcast / Archivos: `SESSION_DRIVER`, `SESSION_LIFETIME`, `SESSION_ENCRYPT`, `SESSION_PATH`, `SESSION_DOMAIN`, `SESSION_SECURE_COOKIE`, `SESSION_SAME_SITE`, `BROADCAST_CONNECTION`, `FILESYSTEM_DISK`, `QUEUE_CONNECTION`, `CACHE_STORE`, `MEMCACHED_HOST`, `REDIS_CLIENT`, `REDIS_HOST`, `REDIS_PASSWORD`, `REDIS_PORT`
- Correo / AWS / Vite: `MAIL_*`, `AWS_*`, `VITE_APP_NAME`
- Nota: Las claves `PUSHER_*` están referenciadas en `config/broadcasting.php` (`PUSHER_APP_KEY`, `PUSHER_APP_SECRET`, `PUSHER_APP_ID`, `PUSHER_HOST`, `PUSHER_PORT`, `PUSHER_SCHEME`, `PUSHER_USE_TLS`, `PUSHER_APP_CLUSTER`) con valores locales por defecto, y no figuran en `.env`.
