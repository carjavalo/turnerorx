# Decisiones Arquitectónicas (ADR) — TURNERORX

Registro conciso de las decisiones clave derivadas de la auditoría de UBA y Fisiatría.

---

## ADR-01: Monolito Modular en Laravel 12 en lugar de microservicios o API+SPA separados
- **Contexto:** Ambas sedes operan sobre PHP/MySQL (XAMPP local o cPanel/Apache) con equipos pequeños.
- **Decisión:** Construir un monolito modular en `apps/turnero/` usando Laravel 12.
- **Justificación:** Minimiza la fricción de despliegue y mantenimiento, reutiliza la experiencia del equipo y paquetes probados (`dompdf`, `phpspreadsheet`, `simple-qrcode`, `google/apiclient`), y corrige el acoplamiento interno mediante límites de módulos (`app/Modules/`) en lugar de dividir en servicios distribuidos innecesarios.

## ADR-02: Inertia.js + Vue 3 (TypeScript) en lugar de Blade con JS inline o SPA desacoplada
- **Contexto:** La auditoría evidenció vistas Blade de 1,600 a 3,083 líneas (`tv/display.blade.php`, `asesor/llamar-turnos.blade.php`) con CSS/JS mezclados y alto riesgo de regresión.
- **Decisión:** Usar Inertia.js con Vue 3 + TypeScript + Tailwind CSS v4.
- **Justificación:** Permite modularizar la UI en componentes y composables reutilizables (ej. `useAudioQueue`, `usePolling`) con tipado estático, manteniendo autenticación por sesión/CSRF estándar de Laravel sin administrar tokens JWT ni servidores frontend separados.

## ADR-03: Estandarizar Polling HTTP explícito como transporte base (eliminar stub Pusher/Echo)
- **Contexto:** En UBA y Fisiatría, el backend intenta emitir a Pusher (`127.0.0.1:6001`) sin variables en `.env`, mientras el frontend usa un `window.Echo` simulado y depende realmente de polling HTTP.
- **Decisión:** Eliminar el andamiaje muerto de Pusher/Echo y formalizar endpoints de polling ligeros sin sesión (`no.session.api`), dejando la puerta abierta a WebSockets reales (Laravel Reverb) detrás de una interfaz `TurnEventPublisher` solo si la infraestructura de la sede lo soporta.
- **Justificación:** Evita fallos silenciosos en backend, reduce dependencias innecesarias y refleja el comportamiento real verificado en producción.

## ADR-04: Bloqueo pesimista y restricción única para numeración y llamado de turnos
- **Contexto:** `Turno::siguienteNumero()` y `buscarTurnoConPesoProporcional()` operan sin transacciones ni `lockForUpdate()`, generando condiciones de carrera ante kioskos o asesores simultáneos (`UBA-F-002`, `FIS-F-002`).
- **Decisión:** Envolver la creación y el llamado de turnos en `DB::transaction()` con `lockForUpdate()`, agregar fecha operativa e índice único `(servicio_id, fecha_operacion, numero)` en `turnos`, y alinear la columna `fecha_finalizacion` en el esquema base.
- **Justificación:** Garantiza integridad de cola bajo concurrencia y elimina el fallo SQL silencioso detectado en Fisiatría (`FIS-F-004`).

## ADR-05: Seguridad base no negociable (CSRF activo y TLS estricto)
- **Contexto:** Ambos repositorios anulan la verificación CSRF en `VerifyCsrfToken::handle()` (`UBA-F-001`), configuran `SameSite=None` sin `Secure` en local (`UBA-F-003`) y desactivan la verificación SSL en Guzzle (`FIS-F-003`).
- **Decisión:** Usar el middleware CSRF estándar de Laravel sin bypass, configurar cookies con `SameSite=Lax` por defecto y exigir verificación TLS usando CA bundle en entornos locales Windows/XAMPP cuando se integre Gmail.
- **Justificación:** Elimina vulnerabilidades críticas antes de escribir la primera línea de negocio.

## ADR-06: Base única parametrizable por sede mediante Feature Flags (`config/turnero.php`)
- **Contexto:** UBA posee `transferirTurno` y `rellamarTurno`; Fisiatría posee `llamarSiguienteGeneral`, `cola-turnos` y bandeja Gmail OAuth.
- **Decisión:** Unificar todas las capacidades en TURNERORX y controlarlas mediante banderas de configuración por sede (`turnero.features.transfer`, `turnero.features.recall`, `turnero.features.general_queue`, `turnero.features.gmail_inbox`).
- **Justificación:** Evita volver a bifurcar el código fuente por cada clínica u hospital, preservando trazabilidad y replicabilidad.
