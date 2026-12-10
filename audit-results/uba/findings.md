# Hallazgos — UBA (`Turnerouba`)

| ID | Área | Tipo | Severidad | Confianza | Ubicación |
|---|---|---|---|---|---|
| UBA-F-001 | seguridad | problema | crítica | alta | `app/Http/Middleware/VerifyCsrfToken.php:28-51` |
| UBA-F-002 | backend | riesgo | alta | alta | `app/Http/Controllers/AsesorController.php:324-519,656-680` y `app/Models/Turno.php:304-341` |
| UBA-F-003 | seguridad | riesgo | media | alta | `app/Providers/AppServiceProvider.php:40-51` y `config/broadcasting.php:46-49` |
| UBA-F-004 | integración | observación | media | alta | `resources/js/bootstrap.js:17-54` y `app/Broadcasting/TurneroBroadcaster.php` |
| UBA-F-005 | calidad | problema | media | alta | `app/Http/Controllers/AsesorController.php` y `resources/views/tv/display.blade.php` |
| UBA-F-006 | calidad | observación | baja | alta | `app/Http/Controllers/AsesorController.php:434-542` |
| UBA-F-007 | pruebas | riesgo | media | alta | `tests/Feature/TurnoHistorialTest.php` |

---

## UBA-F-001 — Omisión global de verificación CSRF en `VerifyCsrfToken::handle()`
- **Tipo:** problema
- **Severidad:** crítica
- **Confianza:** alta
- **Evidencia:** `app/Http/Middleware/VerifyCsrfToken.php:28-51` (`handle()` retorna `$next($request)` directamente sin invocar `parent::handle($request, $next)`).
- **Implementación observada:** Aunque `tokensMatch()` e `inExceptArray()` contienen validaciones para `app.env === 'local'`, `handle()` corta el flujo antes de que `VerifyCsrfToken` valide cualquier token.
- **Evaluación técnica:** Las rutas POST/PUT/DELETE que modifican estado (gestión de usuarios, reinicio de emergencia, acciones de asesor) quedan desprotegidas frente a CSRF en todos los entornos, incluida producción.
- **Impacto potencial:** seguridad
- **Limitaciones / verificación necesaria:** Inspección estática únicamente; verificar si existe un WAF externo que mitigue CSRF.

## UBA-F-002 — Condiciones de carrera en numeración de turnos y llamado concurrente
- **Tipo:** riesgo
- **Severidad:** alta
- **Confianza:** alta
- **Evidencia:** `app/Models/Turno.php:304-341` (`siguienteNumero`, `crear`); `app/Http/Controllers/AsesorController.php:446-519,656-680` (`buscarTurnoConPesoProporcional`, `responderConTurno`).
- **Implementación observada:** La numeración lee `max(numero) + 1` sin transacción ni restricción única, y `llamarSiguienteTurno` lee el siguiente turno `pendiente` y lo actualiza sin `DB::transaction()` ni `lockForUpdate()`.
- **Evaluación técnica:** Peticiones simultáneas en kiosko pueden generar números duplicados; asesores concurrentes en un mismo servicio pueden tomar y emitir el mismo turno al mismo tiempo.
- **Impacto potencial:** fiabilidad
- **Limitaciones / verificación necesaria:** Confirmado por inspección estática; no se ejecutaron pruebas de concurrencia en vivo.

## UBA-F-003 — Configuración insegura de cookies de sesión locales y verificación TLS
- **Tipo:** riesgo
- **Severidad:** media
- **Confianza:** alta
- **Evidencia:** `app/Providers/AppServiceProvider.php:40-51`; `config/broadcasting.php:46-49`.
- **Implementación observada:** Cuando `app.env === 'local'`, `AppServiceProvider` fija `session.same_site = 'none'` y `session.secure = false`. `config/broadcasting.php` desactiva la verificación SSL de host/certificado para Guzzle (`CURLOPT_SSL_VERIFYHOST => 0`, `CURLOPT_SSL_VERIFYPEER => 0`).
- **Evaluación técnica:** Los navegadores modernos rechazan cookies `SameSite=None` sin `Secure=true`, causando errores de sesión/419 en local; desactivar la verificación TLS expone las llamadas HTTP de Pusher a ataques MITM fuera de red local.
- **Impacto potencial:** seguridad / operabilidad
- **Limitaciones / verificación necesaria:** Ninguna.

## UBA-F-004 — Infraestructura WebSocket sin uso; el tiempo real depende de polling del cliente
- **Tipo:** observación
- **Severidad:** media
- **Confianza:** alta
- **Evidencia:** `resources/js/bootstrap.js:17-54` (stub `window.Echo`); `app/Broadcasting/TurneroBroadcaster.php`; `resources/views/tv/display.blade.php:1671,1727,1793`.
- **Implementación observada:** El backend dispara eventos Pusher a `127.0.0.1:6001` (con claves `PUSHER_*` ausentes en `.env`), mientras el frontend simula `window.Echo` y realiza polling sobre `/api/turnos-llamados`, `/api/tv-config` y `/api/multimedia`.
- **Evaluación técnica:** El backend asume sobrecarga por disparos fallidos/locales a Pusher y mantiene dependencias sin uso real (`pusher-php-server`, `laravel-echo`, `pusher-js`), mientras las actualizaciones dependen de los intervalos de polling.
- **Impacto potencial:** mantenibilidad / operabilidad
- **Limitaciones / verificación necesaria:** Verificado en código fuente.

## UBA-F-005 — Controladores y vistas Blade monolíticas (alto acoplamiento)
- **Tipo:** problema
- **Severidad:** media
- **Confianza:** alta
- **Evidencia:** `app/Http/Controllers/AsesorController.php` (1,793 líneas), `app/Http/Controllers/AdminController.php` (1,085 líneas), `resources/views/tv/display.blade.php` (3,083 líneas), `resources/views/asesor/llamar-turnos.blade.php` (1,882 líneas), `resources/views/mobile/display.blade.php` (1,761 líneas), `resources/views/admin/dashboard.blade.php` (1,635 líneas).
- **Implementación observada:** La lógica de negocio, validación, formato HTTP/JSON y estilos/scripts de UI están concentrados en archivos de miles de líneas.
- **Evaluación técnica:** Incrementa el riesgo de regresiones, dificulta el desarrollo en paralelo e impide probar de forma aislada las reglas de cola.
- **Impacto potencial:** mantenibilidad
- **Limitaciones / verificación necesaria:** Ninguna.

## UBA-F-006 — Desalineación entre documentación y código y helper muerto en priorización
- **Tipo:** observación
- **Severidad:** baja
- **Confianza:** alta
- **Evidencia:** `app/Http/Controllers/AsesorController.php:434-542`.
- **Implementación observada:** El docstring de `buscarTurnoConPesoProporcional` describe pesos porcentuales (`40%/30%/20%/7%/3%`) y define `seleccionarPrioridadPonderada()` debajo, pero `buscarTurnoConPesoProporcional` aplica una regla determinista 5:1 y `seleccionarPrioridadPonderada()` nunca se invoca.
- **Evaluación técnica:** Induce a error sobre el comportamiento real del algoritmo de priorización.
- **Impacto potencial:** mantenibilidad
- **Limitaciones / verificación necesaria:** Ninguna.

## UBA-F-007 — Cobertura mínima de pruebas automatizadas para flujos centrales
- **Tipo:** riesgo
- **Severidad:** media
- **Confianza:** alta
- **Evidencia:** `tests/Feature/TurnoHistorialTest.php` (único archivo de pruebas funcionales; cubre eventos de modelo `TurnoHistorial`).
- **Implementación observada:** El llamado de turnos, creación en kiosko, autenticación, middleware de roles y endpoints de TV carecen de pruebas automatizadas.
- **Evaluación técnica:** Cualquier cambio en reglas de cola o manejo de sesiones no puede validarse automáticamente.
- **Impacto potencial:** fiabilidad / mantenibilidad
- **Limitaciones / verificación necesaria:** La suite de pruebas se inspeccionó estáticamente, no se ejecutó.
