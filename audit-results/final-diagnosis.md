# Diagnóstico Técnico y Arquitectónico — UBA y Fisiatría

**Fecha de auditoría:** 2026-12-10  
**Workspace objetivo:** `c:\Users\jesalazar\Desktop\Projects HUV\turnerorx`

---

## 1. Resumen ejecutivo

Tanto **UBA (`Turnerouba`)** como **Fisiatría (`Turnerofisiatria`)** son aplicaciones monolíticas en **Laravel 12 / PHP 8.2+** que comparten una misma base de código ancestral, esquema de base de datos y stack frontend (**Blade + Tailwind CSS v4 + Alpine.js + Vite 6**). No se trata de dos arquitecturas distintas, sino de dos ramas ligeramente divergentes de la misma plataforma de turnero:
- **UBA** incluye transferencia de turnos (`transferirTurno`), re-llamado de turno activo (`rellamarTurno`), la migración `fecha_finalizacion` y estilos actualizados de impresión para EPSON TM-T20III.
- **Fisiatría** agrega vista previa y llamado de cola general multi-servicio (`getColaTurnos`, `llamarSiguienteGeneral`, `siguienteTurnoPreview`) e **integración OAuth2 con Gmail** (`GmailService`, `GmailController`, `GmailConnection`) para su canal no presencial.

Ambos repositorios comparten riesgos críticos de seguridad y fiabilidad heredados de su base común —en particular un **bypass global de CSRF** en `VerifyCsrfToken::handle()`, **condiciones de carrera sin transacción** en numeración y llamado concurrente de turnos, **andamiaje Pusher/Echo sin uso** junto a polling HTTP en cliente, y **controladores/vistas monolíticas** (hasta 1,798 líneas en `AsesorController` y 3,083 líneas en `tv/display.blade.php`) con cobertura mínima de pruebas automatizadas.

---

## 2. Alcance, método y limitaciones

- **Método:** Inspección estática en modo solo lectura sobre código fuente, rutas, bootstrap/middleware, modelos Eloquent, migraciones, vistas, manifiestos y pruebas en `Turnerouba` (rama `main`, `7382e6e`) y `Turnerofisiatria` (rama `feature-gmail-service`, `0d81d1a`).
- **Limitaciones:** No se realizó ejecución en tiempo de ejecución, conexión a base de datos, corrida de PHPUnit ni pruebas en vivo contra OAuth o Pusher. No se leyeron ni expusieron valores de `.env` ni secretos. `kiosko-config-uba` y `mis` en la carpeta padre quedaron fuera del alcance.

---

## 3. Inventario de repositorios y entregables detallados

Todos los artefactos de auditoría se encuentran en `turnerorx/audit-results/`:
- Fase 0 — Inventario: [inventory.md](file:///c:/Users/jesalazar/Desktop/Projects%20HUV/turnerorx/audit-results/inventory.md)
- **UBA:**
  - [system-characterization.md](file:///c:/Users/jesalazar/Desktop/Projects%20HUV/turnerorx/audit-results/uba/system-characterization.md)
  - [backend-review.md](file:///c:/Users/jesalazar/Desktop/Projects%20HUV/turnerorx/audit-results/uba/backend-review.md)
  - [frontend-review.md](file:///c:/Users/jesalazar/Desktop/Projects%20HUV/turnerorx/audit-results/uba/frontend-review.md)
  - [flows.md](file:///c:/Users/jesalazar/Desktop/Projects%20HUV/turnerorx/audit-results/uba/flows.md)
  - [findings.md](file:///c:/Users/jesalazar/Desktop/Projects%20HUV/turnerorx/audit-results/uba/findings.md)
- **Fisiatría:**
  - [system-characterization.md](file:///c:/Users/jesalazar/Desktop/Projects%20HUV/turnerorx/audit-results/fisiatria/system-characterization.md)
  - [backend-review.md](file:///c:/Users/jesalazar/Desktop/Projects%20HUV/turnerorx/audit-results/fisiatria/backend-review.md)
  - [frontend-review.md](file:///c:/Users/jesalazar/Desktop/Projects%20HUV/turnerorx/audit-results/fisiatria/frontend-review.md)
  - [flows.md](file:///c:/Users/jesalazar/Desktop/Projects%20HUV/turnerorx/audit-results/fisiatria/flows.md)
  - [findings.md](file:///c:/Users/jesalazar/Desktop/Projects%20HUV/turnerorx/audit-results/fisiatria/findings.md)
- **Análisis comparativo:**
  - [matrix.md](file:///c:/Users/jesalazar/Desktop/Projects%20HUV/turnerorx/audit-results/comparison/matrix.md)
  - [convergence-observations.md](file:///c:/Users/jesalazar/Desktop/Projects%20HUV/turnerorx/audit-results/comparison/convergence-observations.md)

---

## 4. Riesgos clave y conclusiones para TURNERORX

1. **No clonar ninguno de los dos repositorios tal cual:** Ambos arrastran `UBA-F-001`/`FIS-F-001` (bypass global de CSRF), `UBA-F-002`/`FIS-F-002` (condiciones de carrera en numeración y toma concurrente de turnos) y alto acoplamiento entre controladores y vistas.
2. **Preservar el comportamiento de dominio probado:** La jerarquía de 2 niveles en `Servicio` (`ocultar_turno`, `requiere_priorizacion`), la regla determinista 5:1 de priorización, la bitácora automática en `TurnoHistorial`, el timeout de ocupación de 15 minutos en `Caja`, la concatenación offline de voz MP3 (`VoiceService`) y el aislamiento limpio de `GmailService`/`GmailConnection` son activos de dominio bien definidos para trasladar de forma ordenada a TURNERORX.
3. **Siguiente paso (cuando se autorice):** Utilizar estos hallazgos respaldados por evidencia para definir los límites de dominio, la línea base de seguridad y la arquitectura modular de TURNERORX antes de escribir código de aplicación en `apps/` y `packages/`.
