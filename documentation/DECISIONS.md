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
- **Consecuencias:** Requiere planificar `F5-04` con muestra anonimizada antes del piloto. Soporte y el panel de voz tienen tareas propias (`F4-A03`, `F4-V03`); el panel de voz vive en `Voice` y el módulo dueño de Soporte se decide al iniciar `F4-A03` (requiere actualizar la matriz de dependencias si es un módulo nuevo).

## ADR-09: Despliegue en cPanel con los mismos supuestos que UBA y Fisiatría
- **Contexto:** UBA y Fisiatría están desplegados en cPanel (UBA en `https://turnero.huv.gov.co`, según `switch-env.sh`). El repositorio de UBA muestra cómo: `.htaccess` en la raíz que redirige a `public/` porque el dominio no apunta a esa carpeta, ajustes de subida por `php_value` (solo válidos con `mod_php`), una ruta propia para servir multimedia "cuando el symlink no funciona" (`routes/web.php:250`, `Multimedia.php:45-58`) y limpieza de cajas vencidas por middleware (`CleanExpiredBoxes`), sin tareas programadas. Las exportaciones `turnero_huv_final.sql` indican `MariaDB 10.4.32`; la versión de PHP del hosting no está confirmada.
- **Decisión:**
  1. **PHP:** antes de F6-04, confirmar en *cPanel > MultiPHP Manager* que el dominio puede usar PHP 8.3 o superior. Si el hosting solo ofrece 8.2, pedir la versión al proveedor; volver a Laravel 12 es el último recurso (ADR-01).
  2. **Base de datos:** confirmar la versión de MariaDB/MySQL del hosting y repetir las pruebas de concurrencia (P-03) contra esa misma versión.
  3. **Sin dependencias de consola en producción:** `vendor/` y los assets de Vite se construyen fuera del servidor y se suben listos; no se asume SSH, Composer, Node ni `storage:link`.
  4. **Sin procesos permanentes:** nada depende de `queue:work` ni de WebSockets. Los vencimientos (sesión, caja) se calculan por marca de tiempo al consultar, como hoy. Si se usa `schedule:run`, es solo para limpieza y vía cron de cPanel, nunca para la regla de negocio.
  5. **Multimedia sin symlink:** los archivos subidos se sirven por una ruta controlada (F4-D04), no por `public/storage`.
  6. **Límites de PHP** (subidas de video, memoria) se documentan para *MultiPHP INI Editor* o `.user.ini`, no solo con `php_value`.
  7. **Raíz del dominio:** se sube solo `apps/turnero/`. Lo ideal es apuntar el dominio a `public/`; si no se puede, se usa un `.htaccess` raíz equivalente al de UBA, con bloqueo de `.env`, `vendor/`, `storage/` y demás carpetas internas.
  8. **Carga por polling:** los intervalos de TV y móvil son configurables y las respuestas son ligeras, para no agotar los límites de procesos del hosting compartido.
- **Alternativas descartadas:** Asumir un VPS con SSH y supervisor; WebSockets (Reverb) en cPanel.
- **Consecuencias:** Laravel 13 es viable en cPanel si el hosting ofrece PHP 8.3+; el único dato bloqueante es esa versión (P-01). F6-04 incluye una lista de verificación de cPanel con estos 8 puntos.

## ADR-10: Esquema compatible con el heredado y unificación de lo mejor de cada sede
- **Contexto:** Las dos sedes comparten el mismo esquema base (16 tablas idénticas en `turnero_huv_final.sql`) pero divergen en detalles.
- **Decisión:**
  - **Nombres:** conservar los nombres de tablas y columnas heredados (`turnos`, `servicios`, `cajas`, `turno_historial`, `user_servicio`, `users`, `tv_configs`, `multimedia`) y añadir solo los campos nuevos (`fecha_operacion`, `servicio_origen_id`, `orden_cola`, eventos de llamado), para que F5-04 sea una copia casi directa.
  - **Zona horaria:** `America/Bogota`, como en ambos sistemas (`config/app.php:68`); define la fecha operativa de la numeración diaria. Se aplica en F1-01.
  - **De UBA:** columna `fecha_finalizacion`, estilos de ticket EPSON TM-T20III, transferencia y rellamado (activables por sede).
  - **De Fisiatría:** cola general multiservicio con vista previa, integración Gmail (`GmailService` + `GmailConnection`), parseo de código con `strrpos` (admite guiones) y compatibilidad PHP 8.5 en `config/database.php` (`Pdo\Mysql::ATTR_SSL_CA`).
- **Alternativas descartadas:** Esquema nuevo con nombres en inglés (complica la migración); elegir una sede como base y descartar la otra.
- **Consecuencias:** Cada tarea que toque una de estas piezas parte de la versión indicada y la reescribe con las reglas de calidad de TURNERORX.

## ADR-11: Fuentes heredadas como referencia externa de solo lectura
- **Contexto:** `Turnerouba` y `Turnerofisiatria` están en la carpeta hermana de `turnerorx` y contienen archivos sensibles (`.env`, `cookies.txt`, exportaciones `turnero_huv_final.sql` versionadas en git).
- **Decisión:** Se consultan en su ubicación original, sin copiarlos ni enlazarlos dentro de `turnerorx`. No se copian `.env`, cookies, exportaciones ni datos reales; F5-04 usa una muestra anonimizada.
- **Consecuencias:** `sources/*/README.md` documentan la ruta y estas reglas.

## ADR-12: Calidad verificada por herramienta (Pint, Larastan nivel 6, ArchitectureTest)
- **Contexto:** La auditoría encontró controladores de ~1,800 líneas y ninguna prueba útil; las reglas solo documentales no se cumplieron.
- **Decisión:** `composer check` (validación, Pint en modo verificación, Larastan nivel 6 y PHPUnit, incluido `ArchitectureTest`) debe pasar para cerrar cualquier tarea. Sin `baseline` ni `@phpstan-ignore`. El nivel de Larastan se reevalúa al terminar F1.
- **Alternativas descartadas:** Solo Pint y PHPUnit; revisión manual de dependencias.
- **Consecuencias:** Los errores de tipo y de acoplamiento se detectan antes de revisar el código.

## ADR-13: Borrado lógico y Papelera
- **Contexto:** Eliminar un usuario, un servicio, una caja, una foto de la TV o un turno (el reinicio de emergencia) lo borraba de la base. Ante un error o un incidente no había forma de recuperarlo ni de saber quién lo hizo.
- **Decisión:**
  - **Qué:** `users`, `servicios`, `cajas`, `multimedia` y `turnos` usan `SoftDeletes` (trait `App\Shared\Database\BorradoLogico`). `deleted_at` es el «está eliminado» (nulo = vigente) y además dice cuándo; `eliminado_por` dice quién. Nada se borra con `forceDelete`.
  - **Consultas:** las normales no ven lo eliminado. Las relaciones hacia el pasado (`Turno::servicio`, `TurnoHistorial::caja`, `SesionNoPresencial::asesor`, etc.) y los nombres de los reportes sí lo incluyen, para que el historial siga diciendo quién y qué.
  - **Validación:** `exists` excluye lo eliminado (no se puede elegir un servicio en la papelera). `UnicoConPapelera` mantiene ocupados los valores únicos de lo eliminado y pide restaurarlo en lugar de crear un duplicado.
  - **Turnos:** el índice de numeración diaria incluye `vigente` (1 o nulo), así un turno eliminado deja libre su número y el reinicio vuelve a empezar en 1. Restaurar solo vale para turnos de hoy cuyo número siga libre; uno llamado vuelve como pendiente.
  - **Lo que hacía la base:** al eliminar un usuario se cierran sus sesiones, se sueltan sus cajas y se cierra su actividad no presencial (evento `UsuarioEliminado`). Las asignaciones a servicios y los archivos de la TV se conservan para poder restaurar.
  - **Papelera** (`/admin/papelera`, solo administrador): lista por tipo con quién y cuándo, y botón Restaurar. Un subservicio necesita a su padre vigente; una foto, su archivo.
  - Se mantienen las reglas de negocio de antes (no eliminar con turnos, con subservicios, al último administrador ni a sí mismo).
- **Alternativas descartadas:** Una columna booleana `is_deleted` (no dice cuándo ni quién y Laravel no la filtra sola); tablas de respaldo aparte (duplican el esquema).
- **Consecuencias:** Toda consulta nueva sobre estas tablas debe decidir si incluye lo eliminado. Vaciar la papelera, si algún día hace falta, será una tarea aparte con su propia confirmación.
