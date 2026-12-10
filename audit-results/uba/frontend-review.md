# Revisión de Frontend — UBA (`Turnerouba`)

**Repositorio:** `c:\Users\jesalazar\Desktop\Projects HUV\Turnerouba`  
**Base de evidencia:** Inspección estática de `resources/js/app.js`, `resources/js/bootstrap.js` y vistas Blade en `resources/views/`.

---

## 1. Bootstrap, compilación y arquitectura de estado

- **Herramientas de build:** Vite 6 (`vite.config.js`) + Tailwind CSS v4 (`@tailwindcss/vite`) + Alpine.js `^3.14.9` + Axios `^1.8.2` (`resources/js/app.js`).
- **Cliente de tiempo real (`resources/js/bootstrap.js:17-54`):** Aunque `laravel-echo` y `pusher-js` figuran en `package.json`, `bootstrap.js` define un **stub simulado de `window.Echo`** que solo imprime en consola, indicando explícitamente: *"En lugar de usar WebSockets, usaremos polling."*
- **Arquitectura de UI:** Plantillas Blade renderizadas en servidor con extensos bloques `<style>` y `<script>` en línea que usan `fetch()` y `setInterval()` directamente en cada vista; no hay store de estado compartido, cliente API centralizado ni enrutador SPA.

---

## 2. Pantallas clave y responsabilidades

| Vista | Líneas | Rol | Mecanismo de consulta / actualización |
|---|---|---|---|
| `resources/views/turnos/menu.blade.php` | 435 | Kiosko / Atril de selección de servicios y subservicios | `fetch()` POST a `turnos.seleccionar` y `turnos.crear-con-prioridad`; muestra modal de prioridad si `requiere_priorizacion` es verdadero; redirige a `turnos.ticket`. |
| `resources/views/turnos/ticket.blade.php` | 216 | Ticket térmico imprimible + código QR | Vista Blade estilizada para impresora térmica EPSON TM-T20III con QR hacia `/movil?turno={id}`. |
| `resources/views/tv/display.blade.php` | 3,083 | Pantalla pública de TV y anunciador de voz | Consulta periódicamente `/api/tv-config` (5s), `/api/multimedia` (5s) y `/api/turnos-llamados` vía `fetch()`. Administra `colaAudio` y reproducción por Web Audio API (`AudioContext`) de `/audio/turnero/...mp3`, además de listener en `localStorage` (`repetir-audio-turno`) y lógica de recuperación/recarga 24/7 ante errores de audio. |
| `resources/views/mobile/display.blade.php` | 1,761 | Seguimiento móvil de cola (vía QR) | Consulta `/api/turno-status/{turno}` y `/api/turnos-llamados` para mostrar posición y estado en vivo. |
| `resources/views/asesor/llamar-turnos.blade.php` | 1,882 | Estación de trabajo del asesor | Consulta `api.asesor.servicios-estadisticas`, `asesor.verificar-turno-en-proceso` y `asesor.turnos-aplazados`. Envía `llamar-siguiente-turno`, `llamar-turno-especifico`, `rellamar-turno`, `marcar-atendido`, `aplazar-turno`, `volver-llamar-turno` y `transferir-turno` (consultando `/api/asesor/servicios-activos`). |
| `resources/views/admin/dashboard.blade.php` | 1,635 | Monitoreo y controles administrativos | Consulta endpoints `/api/admin/*` para usuarios activos, colas por servicio, limpieza de sesiones y reinicio de emergencia. |

---

## 3. Observaciones de calidad en Frontend

- **Vistas monolíticas:** `tv/display.blade.php` (3,083 líneas), `asesor/llamar-turnos.blade.php` (1,882 líneas), `mobile/display.blade.php` (1,761 líneas) y `admin/dashboard.blade.php` (1,635 líneas) mezclan HTML, CSS y JavaScript imperativo complejo en un solo archivo.
- **Restricciones de autoplay de audio en navegadores:** `tv/display.blade.php` (líneas 2793-2886) requiere interacción inicial del usuario (`habilitarAudioConInteraccion`) para desbloquear `AudioContext` e incluye recreación automática de `AudioContext` y recarga de página como respaldo para operación 24/7.
- **Cronómetro en cliente:** La duración de atención (`duracion_atencion`) se mide con un temporizador en el navegador y se envía a `marcar-atendido` / `aplazar-turno`, usando la diferencia desde `fecha_llamado` en servidor como respaldo.
