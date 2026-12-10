# Revisión de Backend — UBA (`Turnerouba`)

**Repositorio:** `c:\Users\jesalazar\Desktop\Projects HUV\Turnerouba`  
**Base de evidencia:** Inspección estática de `routes/web.php`, `bootstrap/app.php`, `app/Http/Controllers/`, `app/Http/Middleware/`, `app/Models/`, `app/Services/`, `app/Broadcasting/` y `tests/`.

---

## 1. Enrutamiento, middleware y límites de seguridad

- **Registro de rutas (`routes/web.php`, 293 líneas):** Todas las rutas HTTP (vistas web y APIs JSON) están definidas en `routes/web.php` sin un archivo `routes/api.php` separado ni guard de tokens API.
- **Middleware de sesión y CSRF (`bootstrap/app.php:16-34`, `app/Http/Middleware/VerifyCsrfToken.php:28-74`):**
  - `AppServiceProvider::boot()` (`app/Providers/AppServiceProvider.php:23-61`) reescribe dinámicamente `app.url` y `session.*` en cada petición; en `APP_ENV=local`, fija `session.same_site = 'none'` con `session.secure = false`.
  - **Hallazgo crítico:** `App\Http\Middleware\VerifyCsrfToken::handle()` (`VerifyCsrfToken.php:28-51`) retorna `$next($request)` directamente sin llamar a `parent::handle($request, $next)`, omitiendo la validación de tokens CSRF en todos los entornos.
- **Autenticación y control de roles (`AuthController.php`, `CheckAdminRole.php`, `CheckAsesorRole.php`):**
  - El login autentica contra `nombre_usuario` + `password` con hash (`AuthController::login`, líneas 73-75) y exige sesión única activa por usuario (`tieneSessionActiva()` / `esDiferenteSession()`).
  - Los grupos protegidos usan `auth`, `admin.role` o `asesor.role`, `update.user.activity` y `clean.expired.boxes`.
  - Los endpoints públicos de polling de TV/móvil (`/api/tv-config`, `/api/multimedia`, `/api/turnos-llamados`, `/api/turno-status/{turno}`) usan `no.session.api` (`NoSessionForApi`) para evitar crear filas de sesión PHP en cada consulta.

---

## 2. Controladores principales y lógica de negocio

| Controlador | Responsabilidades | Observaciones |
|---|---|---|
| `TurnoController` (242 líneas) | Menú de kiosko (`inicio`, `menu`), selección de servicio (`seleccionarServicio`), creación con prioridad (`crearTurnoConPrioridad`), visualización de ticket (`mostrarTicket`), repetición de audio (`repetirAudioTurno`). | `seleccionarServicio` valida `Servicio::requiere_priorizacion`; si es falso, crea `Turno` con prioridad por defecto `3`. |
| `AsesorController` (1,793 líneas) | Selección de caja (`seleccionarCaja`, `cambiarCaja`), llamado en cola (`llamarSiguienteTurno`, `llamarTurnoEspecifico`, `volverLlamarTurno`, `rellamarTurno`), transiciones de estado (`marcarAtendido`, `aplazarTurno`, `transferirTurno`), canal no presencial (`iniciarCanalNoPresencial`, `finalizarCanalNoPresencial`), estadísticas/historial. | Controlador monolítico ("God controller"). Incluye `transferirTurno` y `rellamarTurno` (no presentes en Fisiatría). |
| `AdminController` (1,085 líneas) | Dashboard administrativo, CRUD de usuarios, limpieza de sesiones (`cleanExpiredSessions`, `cleanAllSessions`, `cleanUserSession`), `emergencyTurnos`, APIs de estadísticas en tiempo real, turnos del día. | Mezcla vistas HTML con endpoints API JSON. |
| `TvConfigController` (465 líneas) | Renderizado de TV/móvil, configuración de ticker, carga/orden/activación de multimedia, `getTurnosLlamados` (top 5 del día con `ocultar_turno = false`). | `storeMultimedia` ajusta `ini_set` hasta 600M/600s en línea y permite cargas de hasta 500MB. |
| `GraficosController` y `ReportesController` | Gráficos en vivo e históricos, exportaciones PDF (`barryvdh/laravel-dompdf`) y Excel (`phpoffice/phpspreadsheet`). | Consulta `turnos`, `turno_historial` y `canal_no_presencial_historial`. |
| `VoiceController` y `VoiceService` | Gestiona clips de voz `.mp3` pre-generados (`public/audio/turnero/voice/`). | `VoiceService::generateTurnCallAudio()` construye URLs para `turno`, letra, número, `dirigirse-caja-numero` y número de caja. |

---

## 3. Llamado de cola, concurrencia y persistencia

- **Numeración (`Turno::siguienteNumero`, `app/Models/Turno.php:304-315`):** Consulta el máximo `numero` para `servicio_id` en `Carbon::today()` e incrementa en 1 sin bloqueo en base de datos ni restricción única diaria.
- **Selección de cola por prioridad (`AsesorController::buscarTurnoConPesoProporcional`, líneas 446-519):**
  - Pese a su nombre y docstring que describen pesos porcentuales (`40%/30%/20%/7%/3%`) y a un helper sin usar `seleccionarPrioridadPonderada()` (líneas 527-542), el algoritmo implementado es determinista:
    1. Separa turnos pendientes del día en normales (`prioridad < 4`) y prioritarios (`prioridad >= 4`), ordenados ascendentemente por `numero`.
    2. Si `primerPrioritario->numero <= primerNormal->numero`, selecciona `primerPrioritario`.
    3. De lo contrario, cuenta turnos normales llamados/atendidos desde el último prioritario; si `>= 5`, adelanta `primerPrioritario`, si no, selecciona `primerNormal`.
- **Concurrencia:** `llamarSiguienteTurno` -> `buscarTurnoConPesoProporcional` -> `responderConTurno` (`Turno::marcarComoLlamado`) se ejecuta **sin `DB::transaction()` ni `lockForUpdate()`**, lo que genera una condición de carrera si dos asesores atienden el mismo servicio simultáneamente.
- **Respaldo de auditoría (`Turno::boot`, `app/Models/Turno.php:13-36`):** Inserta automáticamente instantáneas en `turno_historial` ante eventos `created`, `updated` y `deleting`.
- **Esquema específico de UBA:** Incluye `fecha_finalizacion` en `turnos` (`2026_02_02_071057_add_fecha_finalizacion_to_turnos_table.php`), con respaldo `try/catch` en `Turno::marcarComoAtendido()` (`Turno.php:247-261`) por si la columna faltara.

---

## 4. Broadcasting en tiempo real

- `TurneroBroadcaster::notificarTurnoLlamado()` (`app/Broadcasting/TurneroBroadcaster.php:62-106`) dispara eventos Pusher en `127.0.0.1:6001` (o variables `PUSHER_*`).
- Sin embargo, las claves `PUSHER_*` no están en `.env` y el frontend reemplaza `window.Echo` con un stub (`resources/js/bootstrap.js:17-52`), por lo que la actualización en tiempo real depende de polling HTTP del cliente y no de WebSockets.

---

## 5. Pruebas automatizadas

- `tests/Feature/TurnoHistorialTest.php` (213 líneas) prueba los respaldos automáticos de `TurnoHistorial` al crear, actualizar, eliminar y limpiar por emergencia.
- `tests/Feature/ExampleTest.php` y `tests/Unit/ExampleTest.php` son pruebas base de Laravel. No existen pruebas para algoritmos de cola en `AsesorController`, `TurnoController`, `AuthController` ni `VerifyCsrfToken`.
