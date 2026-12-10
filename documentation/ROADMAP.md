# Roadmap de Implementación — TURNERORX

Plan incremental por etapas. Cada etapa produce un incremento verificable con pruebas automatizadas antes de avanzar a la siguiente.

---

## Etapa 0: Fundación del proyecto y línea base de seguridad
- **Objetivo:** Inicializar `apps/turnero/` con Laravel 12, Inertia + Vue 3 + TypeScript + Tailwind v4, Laravel Pint y PHPUnit.
- **Alcance:**
  - Configuración limpia de `.env.example`, `config/turnero.php` (feature flags) y manejo de errores de conexión BD.
  - Módulo `Auth` completo: login por `nombre_usuario`, sesión única activa, middleware de roles (`Admin`, `Asesor`) y **CSRF estándar activo**.
- **Criterio de salida:** Login/logout, control de sesión única y pruebas `Feature` de autenticación/CSRF pasando.

## Etapa 1: Catálogo operativo (`Catalog`)
- **Objetivo:** Gestionar la configuración estructural del turnero.
- **Alcance:**
  - Modelos, migraciones y CRUD para `Servicio` (2 niveles, `ocultar_turno`, `requiere_priorizacion`), `Caja` (timeout 15 min, liberación automática) y asignación `user_servicio`.
  - Panel administrativo base para usuarios, cajas, servicios y asignaciones.
- **Criterio de salida:** Pruebas de asignación de servicios, bloqueo/liberación de cajas y permisos de administrador.

## Etapa 2: Motor de colas y Kiosko (`Queue` + `Kiosk`)
- **Objetivo:** Implementar el núcleo transaccional de emisión y gestión de turnos.
- **Alcance:**
  - Emisión de turnos desde Kiosko (`/turnos/menu`, selector de prioridad, ticket térmico EPSON TM-T20III + QR).
  - `PriorityScheduler` (regla 5:1 verificada), numeración diaria atómica (`lockForUpdate` + índice único), llamado por servicio, llamado general (flag), aplazamiento, re-llamado (flag), transferencia (flag) y `TurnoHistorial` automático.
- **Criterio de salida:** Pruebas unitarias de `PriorityScheduler` y pruebas `Feature` de ciclo completo de turno y concurrencia.

## Etapa 3: Pantallas públicas y Voz (`Display` + `Voice`)
- **Objetivo:** Entregar la experiencia de sala de espera (TV y Móvil) con audio confiable.
- **Alcance:**
  - `TvConfig`, gestión de `Multimedia`, endpoints `no.session.api` para TV y seguimiento móvil (`/movil?turno={id}`).
  - `VoiceService` y composables `useAudioQueue.ts` + `usePolling.ts` en Vue 3 para reproducción secuencial de MP3 y recuperación 24/7 sin recargas innecesarias.
- **Criterio de salida:** Pantallas TV y Móvil operativas sobre polling limpio y pruebas de contratos JSON.

## Etapa 4: Canal No Presencial e Integración Gmail (`NonPresencial`)
- **Objetivo:** Soportar atención no presencial trazable con integración opcional de correo.
- **Alcance:**
  - Sesiones de canal no presencial (`CanalNoPresencialHistorial`) con bloqueo mutuo frente a llamado presencial.
  - Adaptador opcional `GmailService` + `GmailConnection` (tokens cifrados, OAuth2 admin, bandeja dividida para asesor) activable por feature flag.
- **Criterio de salida:** Pruebas con mock de `GmailService` y verificación de flujo manual cuando Gmail está desconectado.

## Etapa 5: Analítica, Reportes y Endurecimiento (`Reporting`)
- **Objetivo:** Completar observabilidad operativa y preparar despliegue piloto.
- **Alcance:**
  - Dashboards en vivo e históricos, exportación PDF (`dompdf`) y Excel (`phpspreadsheet`).
  - Revisión de rendimiento de consultas, limpieza de activos, documentación de despliegue por sede y pruebas de regresión completas.
- **Criterio de salida:** Suite de pruebas en verde, verificación estática (Pint + TypeScript) limpia y aprobación para piloto en sede.
