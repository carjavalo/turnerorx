# Flujos Funcionales y de Integración — Fisiatría (`Turnerofisiatria`)

**Base de evidencia:** Trazado estático entre vistas Blade, `routes/web.php`, controladores, `GmailService` y modelos.

---

## Flujo 1 y Flujo 2: Generación en Kiosko y Llamado por Servicio

- **Kiosko (`TurnoController`)** y **Pantalla TV (`TvConfigController` + `tv/display.blade.php`)** siguen el mismo flujo base que UBA.

---

## Flujo 3: Vista previa y llamado de cola general (específico de Fisiatría)

1. **Acción del usuario:** El asesor abre su estación (`asesor/llamar-turnos.blade.php`) o pulsa "Llamar siguiente general".
2. **Polling frontend:** `resources/views/asesor/llamar-turnos.blade.php:893` consulta `GET /asesor/cola-turnos` (`AsesorController::getColaTurnos()`, líneas 1316-1349) para mostrar hasta 25 turnos pendientes de todos sus servicios asignados (`prioridad desc, numero asc`).
3. **Disparador de acción:** `llamar-turnos.blade.php:1606` envía POST a `POST /asesor/llamar-siguiente-general`.
4. **Backend:** `AsesorController::llamarSiguienteGeneral()` (`AsesorController.php:1261-1311`) recopila los servicios llamables vía `getServiciosLlamablesIds($user)`, ejecuta `buscarTurnoConPesoProporcional()` y responde mediante `responderConTurno()`.

---

## Flujo 4: Canal no presencial con bandeja Gmail OAuth (específico de Fisiatría)

```mermaid
sequenceDiagram
    participant Admin as Administrador
    participant GC as GmailController
    participant GS as GmailService
    participant DB as gmail_connections
    participant Asesor as Asesor (canal-no-presencial)
    participant AC as AsesorController

    Admin->>GC: GET /admin/gmail/connect
    GC->>GS: getAuthorizationUrl()
    GS-->>Admin: Consentimiento Google OAuth2
    Admin->>GC: GET /admin/gmail/callback?code=...
    GC->>GS: handleCallback() -> obtiene token + perfil
    GS->>DB: Guarda access_token y refresh_token cifrados
    Asesor->>AC: GET /asesor/canal-no-presencial
    Asesor->>AC: GET /asesor/canal-no-presencial/correos
    AC->>GS: Lista correos recientes (con caché)
    Asesor->>AC: POST /asesor/iniciar-canal-no-presencial (actividad, gmail_message_id, correo_remitente)
    AC->>DB: Actualiza User + CanalNoPresencialHistorial
    Asesor->>AC: POST /asesor/finalizar-canal-no-presencial
```

1. **Configuración OAuth por Admin:** `GmailController::connect()` -> Google OAuth2 -> `GmailController::callback()` -> `GmailService::handleCallback()` guarda tokens cifrados en `gmail_connections` (`GmailConnection.php:20-21`).
2. **Consulta de bandeja por Asesor:** `AsesorController::canalNoPresencial()`, `listarCorreosGmail()`, `verCorreoGmail()`, `descargarAdjuntoGmail()` (`AsesorController.php:560-728`) obtienen y muestran correos y adjuntos de Gmail.
3. **Registro de actividad:** `POST /asesor/iniciar-canal-no-presencial` (`AsesorController.php:729-837`) registra `actividad_canal_no_presencial`, `inicio_canal_no_presencial` y metadatos Gmail (`gmail_message_id`, `correo_remitente`, `asunto_correo`) en `User` y `CanalNoPresencialHistorial`, bloqueando el llamado de turnos presenciales hasta ejecutar `POST /asesor/finalizar-canal-no-presencial`.
