# Caracterización del Sistema — Fisiatría (`Turnerofisiatria`)

**Repositorio:** `c:\Users\jesalazar\Desktop\Projects HUV\Turnerofisiatria` (rama `feature-gmail-service`, commit `0d81d1a`)  
**Base de evidencia:** Inspección estática de código fuente, rutas, bootstrap, configuración y migraciones.

---

## 1. Arquitectura y puntos de entrada

Fisiatría es una **aplicación web monolítica en Laravel 12** (PHP `^8.2`) construida sobre el mismo esqueleto arquitectónico que UBA, extendida con **integración OAuth de Gmail** para el canal no presencial y endpoints adicionales de llamado en cola para asesores:
- **Entrada HTTP:** `bootstrap/app.php` configura `routes/web.php`, `routes/console.php`, `/up`, el middleware personalizado `VerifyCsrfToken`, `EnsureSessionCompatibility`, alias de middleware de roles/sesión y el renderizado de excepciones MySQL/XAMPP (`errors.database-connection` / JSON `503`).
- **Bootstrap de Service Provider:** `App\Providers\AppServiceProvider::boot()` sobrescribe dinámicamente `app.url` y `session.*` por cada petición HTTP e invoca `TurneroBroadcaster::init()`.
- **Enrutamiento (`routes/web.php`):** 305 líneas. Además de todas las rutas base (Auth, Admin, Asesor, Turnos/Kiosko, TV/Móvil, Voz, APIs públicas):
  - **OAuth Gmail para Admin (`routes/web.php:186-190`):** `/admin/gmail/connect`, `/admin/gmail/callback`, `/admin/gmail/disconnect` vía `GmailController`.
  - **Rutas extendidas de cola y Gmail para Asesor (`routes/web.php:212-235`):** `GET /asesor/siguiente-turno-preview`, `GET /asesor/cola-turnos`, `POST /asesor/llamar-siguiente-general`, `GET /asesor/canal-no-presencial`, `GET /asesor/canal-no-presencial/correos`, `GET /asesor/canal-no-presencial/correos/{messageId}`, `GET /asesor/canal-no-presencial/correos/{messageId}/adjunto/{attachmentId}`.
  - Nota: `/asesor/rellamar-turno` y `/asesor/transferir-turno` presentes en UBA no existen en `Turnerofisiatria/routes/web.php`.

---

## 2. Límites Frontend / Backend y unidades de ejecución

- **Backend:** PHP 8.2+ / Laravel 12 (`15` controladores en `app/Http/Controllers/`, incluyendo `GmailController`), `10` clases de middleware, `9` modelos Eloquent (`app/Models/`, incluyendo `GmailConnection`), `App\Services\VoiceService`, `App\Services\GmailService` (con `google/apiclient ^2.20`), `App\Events\TurnoLlamado`, `App\Broadcasting\TurneroBroadcaster` y `4` comandos Artisan.
- **Frontend:** Plantillas Blade renderizadas en servidor (`resources/views/`) incluyendo `resources/views/asesor/canal-no-presencial.blade.php` (espacio de trabajo dedicado para canal no presencial y bandeja Gmail), Tailwind CSS v4, Vite, Alpine.js, Axios y `laravel-echo` / `pusher-js`.
- **Integraciones externas:**
  - **Pusher / WebSockets:** Mismo mecanismo `TurneroBroadcaster` que UBA.
  - **Google Gmail API (OAuth2):** `GmailService` (`app/Services/GmailService.php`) gestiona la autorización OAuth2 (scope por defecto `gmail.readonly`), almacenamiento/refresco de tokens en `gmail_connections`, caché de bandeja (`Cache`), lectura de correos y descarga de adjuntos.
- **Scripts operativos/despliegue en raíz:** Mismos scripts batch/shell/PowerShell/Python TTS y volcados SQL que UBA, además de `documentation/Guia_Completa_Flujos_Roles_y_Funcionalidades.md`.

---

## 3. Almacenes de datos y modelos

- **Base de datos principal:** MySQL / SQLite configurado vía variables `DB_*` (`config/database.php`, actualizado con compatibilidad PHP 8.5 para `Pdo\Mysql::ATTR_SSL_CA`), con `29` archivos de migración en `database/migrations/`.
- **Entidades principales (`app/Models/`):**
  - Modelos compartidos: `User`, `Caja`, `Servicio`, `Turno`, `TurnoHistorial`, `CanalNoPresencialHistorial`, `TvConfig`, `Multimedia`.
  - **Modelo específico de Fisiatría:** `GmailConnection` (`app/Models/GmailConnection.php`) que almacena `email`, `access_token` y `refresh_token` cifrados (cast `'encrypted'`), `expires_at`, `scope`, `connected_by`, `is_active`.
  - **Adiciones de esquema (`2026_12_10_000001`, `2026_12_10_000002`):** Tabla `gmail_connections` y campos relacionados con Gmail agregados a `canal_no_presencial_historial` / `users`.
  - **Diferencia de esquema vs UBA:** No incluye `2026_02_02_071057_add_fecha_finalizacion_to_turnos_table.php`.

---

## 4. Claves de entorno y configuración (solo nombres)

Observadas en `.env` (valores redactados):
- Todas las claves estándar de Laravel/App/DB/Session/Redis/Mail/AWS/Vite iguales a UBA, **más:**
  - `GMAIL_CLIENT_ID`
  - `GMAIL_CLIENT_SECRET`
  - `GMAIL_REDIRECT_URI`
  - `GMAIL_SCOPE`
- `config/services.php:38-43` mapea estas variables en `services.gmail`.
