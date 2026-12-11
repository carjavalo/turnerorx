# Decisiones Arquitectónicas (ADR) — TURNERORX

Registro conciso de las decisiones clave derivadas de la auditoría de UBA y Fisiatría. Las referencias `[P-xx]` remiten a la tabla de decisiones de F0-02 en `ROADMAP.md`.

---

## ADR-01: Monolito Modular en Laravel 13 (PHP 8.3+) en lugar de microservicios o API+SPA separados
- **Contexto:** Ambas sedes operan sobre PHP/MySQL (XAMPP local o cPanel/Apache) con equipos pequeños.
- **Decisión:** Construir un monolito modular en `apps/turnero/` usando **Laravel 13** y **PHP 8.3+** (preferible 8.4+, validado en desarrollo con PHP 8.5.13 y MariaDB 10.11.19) [P-01].
- **Alternativas descartadas:** Mantener Laravel 12/PHP 8.2 (menor ventana de soporte); microservicios o API+SPA separados (sobrecomplejidad operativa).
- **Consecuencias:** Exige que los servidores destino cuenten con PHP 8.3+ antes del piloto; reutiliza experiencia del equipo y paquetes probados (`dompdf`, `phpspreadsheet`, `simple-qrcode`, `google/apiclient`).

## ADR-02: Inertia.js 3 + Vue 3 (TypeScript) para navegación/CRUD y JSON para kiosko, estación y pantallas públicas
- **Contexto:** La auditoría evidenció vistas Blade de 1,600 a 3,083 líneas (`tv/display.blade.php`, `asesor/llamar-turnos.blade.php`) con CSS/JS mezclados y alto riesgo de regresión.
- **Decisión:** Usar **Inertia.js 3** con Vue 3 + TypeScript + Tailwind CSS v4 para navegación y CRUD, y contratos **JSON** explícitos (`{success, data, message}`) para kiosko, estación del asesor y pantallas públicas (TV/Móvil) [P-01, P-05].
- **Alternativas descartadas:** Blade + JS inline; SPA desacoplada con tokens JWT.
- **Consecuencias:** Modulariza la UI en componentes y composables reutilizables (`useAudioQueue`, `usePolling`) con tipado estático, manteniendo sesión/CSRF nativos sin servidor Node en producción.

## ADR-03: Polling HTTP explícito y eventos de llamado con `id` incremental (sin puerto de broadcasting anticipado)
- **Contexto:** En UBA y Fisiatría, el backend intenta emitir a Pusher (`127.0.0.1:6001`) sin variables en `.env`, mientras el frontend usa un `window.Echo` simulado y depende realmente de polling HTTP. Además, `rellamarTurno` mutaba `fecha_llamado` sin un identificador monotónico.
- **Decisión:** Eliminar el andamiaje muerto de Pusher/Echo, formalizar endpoints de polling ligeros sin sesión (`no.session.api`), registrar cada llamado/rellamado con un **evento de `id` incremental** [P-06], y **no crear puerto de broadcasting ni carpeta `packages/` anticipados** [P-07].
- **Alternativas descartadas:** Mantener `TurnEventPublisher`/`BroadcastPort` sin uso inmediato; depender solo de `fecha_llamado` para deduplicar en TV.
- **Consecuencias:** Evita fallos silenciosos y sobreingeniería; la TV deduplica anuncios de forma determinista por `event_id`.

## ADR-04: Bloqueo pesimista en MySQL/MariaDB, secuencia por servicio y día, e inmutabilidad en transferencias
- **Contexto:** `Turno::siguienteNumero()` y `buscarTurnoConPesoProporcional()` operan sin transacciones ni `lockForUpdate()`, generando condiciones de carrera (`UBA-F-002`, `FIS-F-002`). En UBA, `transferirTurno` calcula `$nuevoNumero` pero luego lo ignora.
- **Decisión:** Envolver la emisión y el llamado en `DB::transaction()` con `lockForUpdate()`, mantener **secuencia por servicio y día**, **número y código inmutables** con **unicidad por servicio de origen** (`servicio_origen_id, fecha_operacion, numero`) y campo propio de orden (`orden_cola`) para `primero`/`ultimo` [P-02]. Probar la concurrencia en **MySQL/MariaDB** y dejar **SQLite** solo para pruebas rápidas [P-03].
- **Alternativas descartadas:** Confiar solo en SQLite en pruebas; renumerar turnos al transferir.
- **Consecuencias:** Elimina colisiones de numeración y fallos SQL silenciosos (`FIS-F-004`), preservando el ticket físico del paciente al transferir.

## ADR-05: Seguridad base no negociable (CSRF activo, TLS estricto y HTTPS por sede o excepción LAN)
- **Contexto:** Ambos repositorios anulan la verificación CSRF en `VerifyCsrfToken::handle()` (`UBA-F-001`), configuran `SameSite=None` sin `Secure` en local (`UBA-F-003`) y desactivan la verificación SSL en Guzzle (`FIS-F-003`).
- **Decisión:** Usar el middleware CSRF estándar de Laravel sin bypass, configurar cookies con `SameSite=Lax`, exigir **HTTPS por sede o excepción explícita documentada para red local** (`Secure` parametrizado por entorno) [P-08], y exigir verificación TLS usando CA bundle en entornos Windows/XAMPP cuando se integre Gmail.
- **Alternativas descartadas:** Excluir rutas de CSRF; forzar `Secure=true` sin excepción en HTTP local.
- **Consecuencias:** Elimina vulnerabilidades críticas sin bloquear despliegues en red local sin certificado.

## ADR-06: Base única parametrizable por sede mediante Feature Flags (`config/turnero.php`)
- **Contexto:** UBA posee `transferirTurno` y `rellamarTurno`; Fisiatría posee `llamarSiguienteGeneral`, `cola-turnos` y bandeja Gmail OAuth.
- **Decisión:** Unificar todas las capacidades en TURNERORX y controlarlas mediante banderas de configuración por sede (`turnero.features.transfer`, `turnero.features.recall`, `turnero.features.general_queue`, `turnero.features.gmail_inbox`).
- **Alternativas descartadas:** Mantener un repositorio o rama por sede; condicionales por nombre de sede dispersos en el código.
- **Consecuencias:** Evita volver a bifurcar el código fuente por cada clínica u hospital; exige probar cada capacidad con su bandera activa e inactiva (`F5-03`).

## ADR-07: Matriz de dependencias entre módulos y contrato de disponibilidad del asesor [P-04]
- **Contexto:** En los sistemas heredados, modelos y controladores mutan libremente estado de otros dominios (`AsesorController` muta `Caja`, `Turno` y `CanalNoPresencialHistorial`).
- **Decisión:** Definir una matriz acíclica de dependencias entre módulos (`app/Modules/*`) verificada por prueba automatizada (`ArchitectureTest`) y desacoplar `Queue` de `NonPresencial` mediante `AsesorAvailabilityContract` en `Shared`.
- **Alternativas descartadas:** Dependencia directa entre `Queue` y `NonPresencial`; límites solo documentales sin prueba.
- **Consecuencias:** Impide regresiones de acoplamiento al crecer el monolito.

## ADR-08: Alcance de migración heredada y funciones operativas complementarias
- **Contexto:** Existen datos en producción en UBA y Fisiatría, además de módulos auxiliares (`SoporteController`, panel TTS).
- **Decisión:** Mantener activa la migración idempotente de usuarios, catálogo, cajas e historial (`F5-04`), unificar el timeout de sesión/caja en 15 min sin renovación por polling, mantener `PriorityScheduler` con comparación por `numero` y `getColaTurnos` con prioritarios arriba, e incluir Soporte persistido en BD y panel/validación de voz.
- **Alternativas descartadas:** Arrancar con catálogo vacío; excluir Soporte/TTS.
- **Consecuencias:** Requiere planificar `F5-04` con muestra anonimizada antes del piloto.
