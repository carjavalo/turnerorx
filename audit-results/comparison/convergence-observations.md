# Observaciones de Convergencia y Restricciones — UBA y Fisiatría

**Propósito:** Registrar áreas verificadas de convergencia, divergencia y restricciones arquitectónicas para fundamentar el futuro diseño de TURNERORX sin prescribir una solución prematura.

---

## 1. Base compartida (alta convergencia)

1. **Entidades de dominio núcleo:** Ambos sistemas comparten definiciones y semántica idénticas para `Servicio` (jerarquía de 2 niveles: `servicio` / `subservicio`, `ocultar_turno`, `requiere_priorizacion`), `Caja` (ocupación con timeout de 15 minutos), `Turno` (numeración secuencial diaria por servicio, prioridades enteras `1..5` mapeadas a Normal/Prioritario), `TurnoHistorial` (respaldo automático por eventos en crear/actualizar/eliminar), `TvConfig`, `Multimedia` y `User` (`Administrador` / `Asesor`, control de sesión única).
2. **Regla de priorización de cola:** Ambos sistemas implementan exactamente la misma regla determinista de 5 turnos normales por cada 1 prioritario en `AsesorController::buscarTurnoConPesoProporcional()` (pese al nombre y docstring engañosos).
3. **Modelo de entrega en Kiosko, Ticket y TV:** Ambos utilizan el mismo flujo de kiosko (`TurnoController`), ticket térmico + código QR (`/movil?turno={id}`) y polling en TV + concatenación de MP3 por Web Audio API (`VoiceService` + `tv/display.blade.php`).

---

## 2. Divergencias verificadas (preservar como capacidades configurables)

| Capacidad | UBA | Fisiatría | Observación para TURNERORX |
|---|---|---|---|
| **Transferencia de turno (`transferir-turno`)** | Implementada | Ausente | Evaluarse como capacidad configurable/opcional del flujo en lugar de código rígido. |
| **Re-llamado explícito (`rellamar-turno`)** | Implementado | Ausente (tiene `volverLlamarTurno` para aplazados) | Aclarar la distinción clínica entre `rellamar` (`llamado` activo) y `volverLlamar` (`aplazado`). |
| **Vista previa y llamado de cola general (`cola-turnos`, `llamar-siguiente-general`)** | Ausente | Implementada | Patrón útil para asesores multi-servicio; debería compartir un servicio de cola unificado con el llamado por servicio. |
| **Canal no presencial + Gmail OAuth** | Solo texto manual | Bandeja Gmail en vista dividida + tokens OAuth cifrados | `GmailService` + `GmailConnection` demuestran un patrón limpio de servicio/modelo digno de preservar como módulo de integración opcional. |
| **Estilos de impresión térmica y esquema (`fecha_finalizacion`)** | Últimos estilos EPSON TM-T20III y columna `fecha_finalizacion` | Estilos anteriores y sin migración `fecha_finalizacion` | Reconciliar esquema y plantillas de impresión para evitar desfase entre modelos y migraciones. |

---

## 3. Restricciones técnicas y deuda a resolver en TURNERORX

1. **Línea base de seguridad:** No se debe heredar el bypass en `VerifyCsrfToken::handle()` ni `SameSite=None` sin `Secure` en `AppServiceProvider`.
2. **Control de concurrencia:** La numeración de turnos (`siguienteNumero`) y la asignación de turnos (`buscarTurnoConPesoProporcional` + `marcarComoLlamado`) requieren transacciones en BD / bloqueo de filas (`lockForUpdate`) o secuencias atómicas.
3. **Decisión de transporte en tiempo real:** La base actual mantiene dependencias de Pusher/Echo junto con un `window.Echo` simulado y polling HTTP. TURNERORX deberá elegir explícitamente un mecanismo (polling, SSE o WebSockets reales) y eliminar abstracciones muertas.
4. **Separación de responsabilidades:** Extraer la programación de colas, el ciclo de vida del turno y la lógica de audio/notificaciones fuera de controladores de 1,800 líneas y vistas Blade de 3,000 líneas es indispensable para lograr testabilidad.
