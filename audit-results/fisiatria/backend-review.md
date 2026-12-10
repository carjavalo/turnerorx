# Revisión de Backend — Fisiatría (`Turnerofisiatria`)

**Repositorio:** `c:\Users\jesalazar\Desktop\Projects HUV\Turnerofisiatria`  
**Base de evidencia:** Inspección estática de `routes/web.php`, `bootstrap/app.php`, `app/Http/Controllers/`, `app/Http/Middleware/`, `app/Models/`, `app/Services/` y `tests/`.

---

## 1. Enrutamiento, middleware y límites de seguridad

- **Núcleo compartido:** Utiliza los mismos `bootstrap/app.php`, `AppServiceProvider`, `VerifyCsrfToken` (con el mismo bypass en `handle()` retornando `$next($request)` directamente), `EnsureSessionCompatibility`, `CheckAdminRole`, `CheckAsesorRole` y `NoSessionForApi` que UBA.
- **Adiciones en rutas (`routes/web.php:185-235`):**
  - Rutas OAuth de Gmail para Admin (`admin.gmail.connect`, `admin.gmail.callback`, `admin.gmail.disconnect`) protegidas con `['auth', 'admin.role']`.
  - Mejoras de cola para Asesor: `GET /asesor/siguiente-turno-preview`, `GET /asesor/cola-turnos`, `POST /asesor/llamar-siguiente-general`.
  - Espacio de trabajo Gmail para canal no presencial del Asesor: `GET /asesor/canal-no-presencial`, `GET /asesor/canal-no-presencial/correos`, `GET /asesor/canal-no-presencial/correos/{messageId}`, `GET /asesor/canal-no-presencial/correos/{messageId}/adjunto/{attachmentId}`.
- **Rutas ausentes respecto a UBA:** `/asesor/rellamar-turno` y `/asesor/transferir-turno` no están registradas en Fisiatría.

---

## 2. Controladores principales y divergencias frente a UBA

- **`AsesorController` (1,798 líneas):**
  - Conserva `llamarSiguienteTurno`, `buscarTurnoConPesoProporcional`, `llamarTurnoEspecifico`, `marcarAtendido`, `aplazarTurno`, `volverLlamarTurno` y métodos de estadísticas/historial.
  - **Agrega llamado general de cola:** `llamarSiguienteGeneral()` (líneas 1261-1311), `getColaTurnos()` (líneas 1316-1349, devuelve hasta 25 turnos pendientes ordenados por `prioridad desc`, `numero asc`) y `siguienteTurnoPreview()` (líneas 1354-1404).
  - **Extiende el canal no presencial con Gmail:** `canalNoPresencial()`, `listarCorreosGmail()`, `verCorreoGmail()`, `descargarAdjuntoGmail()` e `iniciarCanalNoPresencial()` (líneas 560-837) integran `GmailService` para asociar la actividad no presencial con un remitente/correo específico.
  - **Omite:** `transferirTurno()`, `getServiciosActivos()` y `rellamarTurno()`.
- **`GmailController` (`app/Http/Controllers/GmailController.php`, 56 líneas):** Gestiona la redirección OAuth2 (`connect`), intercambio de código por tokens (`callback`) y desconexión (`disconnect`) para un buzón único compartido.
- **`GmailService` (`app/Services/GmailService.php`, 316 líneas):**
  - Envuelve `Google\Client` y `Google\Service\Gmail` (scope por defecto `gmail.readonly`).
  - Almacena `access_token` y `refresh_token` cifrados en `GmailConnection` (tabla `gmail_connections`).
  - Cachea correos recientes de la bandeja (`gmail_inbox_recent_messages`).
  - Cuando `config('app.env') === 'local'`, desactiva la verificación SSL (`['verify' => false]` en cliente Guzzle, líneas 46-48) para compatibilidad con Windows/XAMPP.
- **`AdminController` (`app/Http/Controllers/AdminController.php`, 1,097 líneas) y `ReportesController`:**
  - `AdminController::dashboard()` pasa `$gmailConnection` y `$gmailConfigured` a `admin.dashboard`.
  - `ReportesController` y `CanalNoPresencialHistorial` incluyen metadatos de Gmail (`2026_12_10_000002_add_gmail_fields_to_canal_no_presencial_tables.php`).

---

## 3. Llamado de cola, concurrencia y persistencia

- Comparte los mismos `Turno::siguienteNumero()` (sin bloqueo en BD), `buscarTurnoConPesoProporcional()` (regla determinista 5:1 sin `DB::transaction()` ni `lockForUpdate()`) y respaldos automáticos por eventos Eloquent en `TurnoHistorial` que UBA.
- **Diferencia de esquema:** No incluye `2026_02_02_071057_add_fecha_finalizacion_to_turnos_table.php` (aunque `Turno::marcarComoAtendido()` mantiene el respaldo `try/catch`).
- **Compatibilidad PHP 8.5:** `config/database.php:61` usa `(PHP_VERSION_ID >= 80500 ? Pdo\Mysql::ATTR_SSL_CA : PDO::MYSQL_ATTR_SSL_CA)`.

---

## 4. Pruebas automatizadas

- Misma suite de pruebas que UBA (`TurnoHistorialTest.php`, `ExampleTest.php`, `Unit/ExampleTest.php`). No existen pruebas automatizadas para `GmailService`, `GmailController`, `llamarSiguienteGeneral`, `getColaTurnos` ni `AsesorController`.
