# Hallazgos — Fisiatría (`Turnerofisiatria`)

| ID | Área | Tipo | Severidad | Confianza | Ubicación |
|---|---|---|---|---|---|
| FIS-F-001 | seguridad | problema | crítica | alta | `app/Http/Middleware/VerifyCsrfToken.php:28-51` |
| FIS-F-002 | backend | riesgo | alta | alta | `app/Http/Controllers/AsesorController.php:326-520,1261-1311` y `app/Models/Turno.php` |
| FIS-F-003 | seguridad | riesgo | media | alta | `app/Services/GmailService.php:45-48` y `app/Providers/AppServiceProvider.php:40-51` |
| FIS-F-004 | datos | riesgo | media | alta | `app/Models/Turno.php:247-261` vs `database/migrations/` |
| FIS-F-005 | integración | fortaleza | informativa | alta | `app/Services/GmailService.php`, `app/Models/GmailConnection.php` |
| FIS-F-006 | calidad | problema | media | alta | `app/Http/Controllers/AsesorController.php` (1,798 líneas), `resources/views/tv/display.blade.php` |
| FIS-F-007 | pruebas | riesgo | media | alta | `tests/Feature/TurnoHistorialTest.php` |

---

## FIS-F-001 — Omisión global de verificación CSRF en `VerifyCsrfToken::handle()`
- **Tipo:** problema
- **Severidad:** crítica
- **Confianza:** alta
- **Evidencia:** `app/Http/Middleware/VerifyCsrfToken.php:28-51` (idéntico a UBA-F-001).
- **Implementación observada:** `handle()` retorna `$next($request)` directamente sin invocar `parent::handle($request, $next)`.
- **Evaluación técnica:** Todas las rutas que modifican estado —incluyendo `/admin/gmail/disconnect`, gestión de usuarios y acciones de asesor— carecen de protección CSRF.
- **Impacto potencial:** seguridad
- **Limitaciones / verificación necesaria:** Inspección estática únicamente.

## FIS-F-002 — Condiciones de carrera en numeración de turnos y llamado concurrente
- **Tipo:** riesgo
- **Severidad:** alta
- **Confianza:** alta
- **Evidencia:** `app/Models/Turno.php` (`siguienteNumero`, `crear`); `app/Http/Controllers/AsesorController.php` (`llamarSiguienteTurno`, `llamarSiguienteGeneral`, `responderConTurno`).
- **Implementación observada:** Misma lógica no transaccional de `max(numero) + 1` y selección/actualización sin bloqueo que UBA-F-002, extendida a `llamarSiguienteGeneral()`.
- **Evaluación técnica:** Asesores concurrentes pueden tomar simultáneamente el mismo turno entre servicios compartidos.
- **Impacto potencial:** fiabilidad
- **Limitaciones / verificación necesaria:** Inspección estática únicamente.

## FIS-F-003 — Verificación TLS desactivada en entorno `local` para Google API y Pusher
- **Tipo:** riesgo
- **Severidad:** media
- **Confianza:** alta
- **Evidencia:** `app/Services/GmailService.php:45-48` (`new \GuzzleHttp\Client(['verify' => false])` cuando `app.env === 'local'`); `config/broadcasting.php:46-49`; `app/Providers/AppServiceProvider.php:40-51`.
- **Implementación observada:** Deshabilita la verificación de certificados SSL para peticiones a la API de Gmail en `local` y fija `SameSite=None` sin `Secure` en `local`.
- **Evaluación técnica:** Práctico para XAMPP sin CA bundle, pero debilita la seguridad de transporte si se deja `APP_ENV=local` en un entorno desplegado.
- **Impacto potencial:** seguridad / operabilidad
- **Limitaciones / verificación necesaria:** Ninguna.

## FIS-F-004 — Divergencia esquema/modelo en `turnos.fecha_finalizacion`
- **Tipo:** riesgo
- **Severidad:** media
- **Confianza:** alta
- **Evidencia:** `app/Models/Turno.php:49,247-261` vs `database/migrations/` (carece de `2026_02_02_071057_add_fecha_finalizacion_to_turnos_table.php` presente en UBA).
- **Implementación observada:** `Turno::marcarComoAtendido()` intenta actualizar `fecha_finalizacion` dentro de un bloque `try/catch` y recurre al `update` sin ese campo cuando falla la consulta SQL.
- **Evaluación técnica:** Cada finalización de turno provoca una excepción SQL fallida antes de completar el respaldo, generando sobrecarga innecesaria en BD y ruido en logs.
- **Impacto potencial:** fiabilidad / mantenibilidad
- **Limitaciones / verificación necesaria:** Verificado comparando migraciones y `Turno.php`.

## FIS-F-005 — Aislamiento limpio de servicio y almacenamiento cifrado de tokens para Gmail
- **Tipo:** fortaleza
- **Severidad:** informativa
- **Confianza:** alta
- **Evidencia:** `app/Services/GmailService.php`, `app/Models/GmailConnection.php:19-24`, `app/Http/Controllers/GmailController.php`.
- **Implementación observada:** El intercambio de tokens OAuth2, refresco, caché de bandeja y descarga de adjuntos están encapsulados en `GmailService`, y `access_token`/`refresh_token` usan el cast `'encrypted'` de Laravel.
- **Evaluación técnica:** Buena separación de responsabilidades frente al resto de la base de código; ofrece un patrón de referencia sólido para integraciones externas en TURNERORX.
- **Impacto potencial:** mantenibilidad / seguridad
- **Limitaciones / verificación necesaria:** No se ejecutó el flujo OAuth en tiempo de ejecución.

## FIS-F-006 — `AsesorController` y vistas Blade monolíticas
- **Tipo:** problema
- **Severidad:** media
- **Confianza:** alta
- **Evidencia:** `app/Http/Controllers/AsesorController.php` (1,798 líneas), `resources/views/asesor/llamar-turnos.blade.php` (1,909 líneas), `resources/views/tv/display.blade.php`.
- **Implementación observada:** Misma estructura monolítica de controlador y vistas que UBA, con `AsesorController` absorbiendo además los endpoints de bandeja Gmail (`listarCorreosGmail`, `verCorreoGmail`, `descargarAdjuntoGmail`).
- **Evaluación técnica:** El alto acoplamiento y tamaño dificultan el mantenimiento y las pruebas.
- **Impacto potencial:** mantenibilidad
- **Limitaciones / verificación necesaria:** Ninguna.

## FIS-F-007 — Sin pruebas automatizadas para funcionalidades específicas de Fisiatría
- **Tipo:** riesgo
- **Severidad:** media
- **Confianza:** alta
- **Evidencia:** `tests/Feature/TurnoHistorialTest.php`.
- **Implementación observada:** Ni `GmailService`/`GmailController` ni `llamarSiguienteGeneral`/`getColaTurnos` cuentan con pruebas automatizadas.
- **Evaluación técnica:** La confianza ante regresiones en los flujos propios de Fisiatría depende exclusivamente de pruebas manuales.
- **Impacto potencial:** fiabilidad / mantenibilidad
- **Limitaciones / verificación necesaria:** Inspección estática únicamente.
