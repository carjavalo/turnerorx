# Arquitectura de TURNERORX

**Estado:** Aprobada (F0-02); el estado de cada tarea se lleva en `ROADMAP.md`  
**Basado en:** Auditoría técnica de UBA (`Turnerouba`, `7382e6e`) y Fisiatría (`Turnerofisiatria`, `0d81d1a`)

---

## 1. Estilo arquitectónico y stack tecnológico

TURNERORX adopta un **Monolito Modular** sobre **Laravel 13 (PHP 8.3+, preferible 8.4+)** con **Inertia.js 3 + Vue 3 (TypeScript) + Tailwind CSS v4** compilado con **Vite** y base de datos **MySQL / MariaDB** (SQLite solo para pruebas rápidas).

- **Por qué Monolito Modular:** Las sedes hospitalarias despliegan en servidores PHP/MySQL estándar (XAMPP local o Apache/Nginx/cPanel). Un único artefacto desplegable evita la complejidad operativa de microservicios, CORS o múltiples procesos de servidor, mientras impone límites estrictos entre dominios mediante módulos desacoplados.
- **Por qué Inertia.js + Vue 3 + TypeScript:** Elimina las vistas Blade monolíticas de hasta 3,083 líneas con JavaScript inline detectadas en la auditoría, permite componentes reutilizables y tipado de contratos sin requerir un servidor Node.js en producción ni autenticación por tokens separada.

---

## 2. Estructura concreta de carpetas (`turnerorx/`)

```text
turnerorx/
├── documentation/                  # ARCHITECTURE.md, DECISIONS.md, ROADMAP.md
├── audit-results/                  # Evidencia histórica de UBA y Fisiatría (solo lectura)
├── sources/                        # Referencias a sistemas heredados (solo lectura)
└── apps/
    └── turnero/                    # Aplicación principal Laravel 13 + Inertia 3
        ├── app/
        │   ├── Modules/            # Módulos de dominio y aplicación (núcleo del negocio)
        │   │   ├── Auth/           # Autenticación, sesión única, roles (Admin/Asesor)
        │   │   ├── Catalog/        # Servicios (2 niveles), Cajas (timeout 15m), asignación
        │   │   ├── Queue/          # Turnos, numeración atómica, PriorityScheduler (5:1), historial
        │   │   ├── Display/        # TVConfig, Multimedia, endpoints delta de pantalla TV/Móvil
        │   │   ├── Voice/          # VoiceService (concatenación MP3 offline / Piper TTS)
        │   │   ├── NonPresencial/  # Sesiones no presenciales y adaptador opcional Gmail OAuth
        │   │   └── Reporting/      # Métricas en vivo, historial, exportación PDF/Excel
        │   ├── Shared/             # Contratos transversales, excepciones de dominio, traits
        │   └── Http/
        │       ├── Controllers/    # Controladores delgados (solo HTTP/Inertia <-> Casos de uso)
        │       ├── Requests/       # FormRequests de validación estricta
        │       └── Middleware/     # CSRF estándar, roles, actividad y limpieza de cajas
        ├── config/
        │   └── turnero.php         # Feature flags por sede (transferencia, cola general, gmail)
        ├── database/
        │   ├── migrations/
        │   └── seeders/
        ├── resources/
        │   └── js/
        │       ├── app.ts          # Bootstrap Inertia + Vue 3
        │       ├── types/          # Interfaces TypeScript alineadas con DTOs backend
        │       ├── composables/    # Lógica reutilizable (polling, audioQueue, cronómetro)
        │       ├── components/     # UI compartida (modales, tablas, badges, ticket QR)
        │       └── pages/          # Pantallas por rol: Auth/, Kiosk/, Tv/, Mobile/, Asesor/, Admin/ (y Dev/ solo en local)
        └── tests/
            ├── Unit/               # Reglas puras (PriorityScheduler, numeración, estados)
            └── Feature/            # Flujos HTTP, concurrencia, CSRF, roles, integraciones
```

---

## 3. Módulos y responsabilidades

| Módulo | Responsabilidad principal | Capacidades conservadas / mejoradas |
|---|---|---|
| **Auth** | Login por `nombre_usuario`, control de sesión única activa y roles (`Administrador`, `Asesor`). | CSRF nativo de Laravel sin bypass; cookies de sesión seguras sin `SameSite=None` inseguro en local. |
| **Catalog** | CRUD de `Servicio` (padre/subservicio, `ocultar_turno`, `requiere_priorizacion`) y `Caja` (ocupación con timeout de 15 min). | Desacopla la asignación `user_servicio` y la liberación automática de cajas expiradas. |
| **Queue** | Generación de turnos, numeración diaria atómica, llamado por servicio/general, transferencia, aplazamiento, re-llamado, eventos de llamado y `TurnoHistorial`. | Transacciones con `lockForUpdate()` para evitar colisiones; número y código inmutables con `orden_cola` propio; `PriorityScheduler` puro y testeable; capacidades `transferir`, `rellamar` y `llamarGeneral` activables por configuración. |
| **Display** | Configuración de ticker TV, gestión de multimedia y entrega de estado de turnos para TV y Móvil (QR). | Endpoints ligeros sin sesión (`no.session.api`) con respuesta optimizada para polling; la TV deduplica anuncios por `event_id`. |
| **Voice** | Resolución de secuencia de audios `.mp3` para llamado de turnos y validación de activos faltantes. | Extrae la cola de reproducción y recuperación de `AudioContext` al composable `useAudioQueue.ts` en frontend. |
| **NonPresencial** | Registro de tiempo/actividad fuera de ventanilla e integración opcional con buzón Gmail OAuth2. | Conserva el patrón limpio `GmailService` + `GmailConnection` (tokens cifrados) desacoplado de `AsesorController`. |
| **Reporting** | Consultas agregadas para gráficos y generación de reportes PDF/Excel. | Consultas encapsuladas en servicios de lectura, sin lógica SQL en controladores ni vistas. |

---

## 4. Reglas de organización, dependencias y estándares

1. **Dirección de dependencias:** `Http/Controllers` -> `Modules/*/Actions` (casos de uso) -> `Modules/*/Domain` / `Models`. Los controladores **no** contienen consultas Eloquent complejas ni lógica de negocio; los módulos **no** importan controladores ni vistas.
2. **Comunicación Frontend-Backend:**
   - Navegación y vistas protegidas vía **Inertia** con props tipadas.
   - Acciones asíncronas y polling de pantallas públicas (TV/Móvil) vía JSON con contratos explícitos (`{ success, data, message }`) y tipos TypeScript en `resources/js/types/`.
   - **Contrato JSON (F1-03):** éxito `{ success: true, data, message }`; error `{ success: false, data: null, message, code, errors? }`, con `code` estable para el frontend (`validation_failed`, `unauthenticated`, `forbidden`, `not_found`, `session_expired`, `service_unavailable`, `server_error` o el de la regla de negocio, p. ej. `session_active`). Se construye con `App\Shared\Http\ApiResponse`; las reglas de negocio lanzan `App\Shared\Exceptions\BusinessRuleException` (409 por defecto, no se registran en el log). Sin base de datos la app responde 503 (JSON o página) sin detalle SQL.
   - **Tiempo real:** Polling HTTP explícito con intervalos configurables (sin stubs falsos de `window.Echo` ni puerto de broadcasting anticipado; los llamados emiten eventos con `id` incremental para deduplicación).
3. **Matriz de dependencias entre módulos (P-04):**
   - `Shared`: sin dependencias de otros módulos (contiene contratos, p. ej. `AsesorAvailabilityContract`, y excepciones de dominio).
   - `Auth`: depende solo de `Shared`.
   - `Catalog`: depende de `Shared` y `Auth` (usuario asesor).
   - `NonPresencial`: depende de `Shared` y `Auth`; implementa `AsesorAvailabilityContract`.
   - `Queue`: depende de `Shared`, `Catalog` y `AsesorAvailabilityContract` (no importa `NonPresencial` directamente).
   - `Voice`: depende de `Shared` (y lee códigos/cajas vía DTOs o argumentos primitivos).
   - `Display`: depende de `Shared`, `Queue` (eventos/estado de llamado), `Catalog` y `Voice`.
   - `Reporting`: solo lectura sobre `Shared`, `Auth`, `Catalog`, `Queue` y `NonPresencial`.
   - `Support`: solicitudes de soporte (F4-A03); depende de `Shared` y `Auth`.
   - **Verificación automática (F0-07):** `tests/Unit/ArchitectureTest.php` contiene esta matriz y falla si un archivo de `app/Modules/<Módulo>` o `app/Shared` referencia otro espacio `App\` no permitido (incluidos `App\Http`, `App\Models` y `App\Providers`), si hay ciclos, o si existe una carpeta de módulo no declarada. Cambiar la matriz exige actualizar esta sección. Los imports agrupados sobre `App\Modules` no están permitidos (un `use` por clase).
4. **Estándares de código y calidad:**
   - Controladores < 200 líneas (orientativo); acciones/servicios de caso de uso con responsabilidad única.
   - Componentes Vue < 300 líneas (orientativo); lógica de temporizadores, polling y audio aislada en `composables/`.
   - Toda mutación crítica de cola o numeración debe ejecutarse dentro de `DB::transaction()`.
   - Todo nuevo módulo o regla de negocio requiere pruebas `Unit` o `Feature` en PHPUnit.
   - Formato obligatorio con **Laravel Pint** (PHP, preset `laravel`) y **ESLint / TypeScript** (Frontend, desde F2-01: `npm run check` = `vue-tsc` + ESLint con reglas tipadas + `vite build`). Sistema visual en `documentation/DESIGN.md`. `ApiResponse::esperada()` decide entre el contrato JSON y la página: las visitas Inertia (XHR con `X-Inertia`) reciben páginas y redirecciones, nunca el JSON de la API. En el frontend, las páginas y formularios usan Inertia; los endpoints JSON (polling, kiosko, acciones) usan `resources/js/lib/api.ts`, que tipa el contrato (`types/api.ts`), envía CSRF, nunca lanza por errores HTTP y lleva al login ante un 401 de sesión. `composables/usePolling.ts` consulta sin solapar, pausa con la pestaña oculta y espera más tras errores (×2 hasta 60 s). Pruebas de frontend con Vitest (`npm run test`).
   - Análisis estático con **Larastan** (nivel 6) sobre `app`, `config`, `database`, `routes` y `tests`, sin `baseline` ni supresiones `@phpstan-ignore`.
   - `composer check` agrupa validación de `composer.json`, Pint en modo verificación, Larastan y PHPUnit; es el criterio de "limpio" de la definición de terminado.

---

## 5. Entorno y reglas operativas verificadas (F0-01, F0-03 y F0-04)

> **Fuente:** Verificación local y lectura directa de `Turnerouba` (`7382e6e`) y `Turnerofisiatria` (`0d81d1a`).

### 5.0 Inventario de entorno y servidores destino (F0-01)

| Entorno | PHP | Composer / Node / npm | Base de datos | Servidor web / HTTPS |
|---|---|---|---|---|
| **Desarrollo local** | `8.5.13` (`C:\xampp\php\php.exe`; el `php` del `PATH` es `herd-lite` 8.5.13, usado para crear `apps/turnero`; `pdo_mysql`, `pdo_sqlite`, `gd`, `zip`, `openssl`, `mbstring`, `curl`; sin `intl` ni `imagick`) | Composer `2.11.3`, Node `v26.14.0`, npm `11.21.3` (`npm.cmd`) | `MariaDB 10.11.19` | `Apache/2.4.71 (Win64)`; HTTPS local **DESCONOCIDO** |
| **UBA (destino, cPanel)** | **DESCONOCIDO** (código exige `^8.2`; confirmar en MultiPHP Manager) | N/A en producción | `MariaDB 10.4.32` según `turnero_huv_final.sql` (**sin confirmar** que sea el servidor de producción) | cPanel; `https://turnero.huv.gov.co` (`switch-env.sh`), `.htaccess` raíz hacia `public/` |
| **Fisiatría (destino, cPanel)** | **DESCONOCIDO** (código exige `^8.2`; confirmar en MultiPHP Manager) | N/A en producción | Misma exportación que UBA (**sin confirmar**) | cPanel; URL **DESCONOCIDA** |

Restricciones de despliegue en cPanel y su mitigación: ADR-09.

*Observación (F1-02):* en este equipo, el puerto `3306` lo atiende un servicio **MySQL** (`MySQL2610`, con protocolo X en `33060` y autenticación `caching_sha2_password`), no la MariaDB de XAMPP registrada arriba. Las pruebas `composer test:mysql` corren contra ese servidor; producción usaría MariaDB 10.4 (ADR-09, punto 2).

### 5.1 Reglas de cola, numeración y estados (F0-03)

- **Estados del turno:** `pendiente`, `llamado`, `atendido`, `aplazado`, `cancelado` (`2025_06_24_create_turnos_table.php:21`).
- **Transiciones válidas:**
  - Emisión (kiosko): `-> pendiente` (`Turno.php:339`).
  - Llamar siguiente / específico: `pendiente -> llamado` (`AsesorController.php:417`, `784`). *Nota:* en heredado `llamarTurnoEspecifico` no bloquea `estado === 'llamado'`, lo cual es bug de concurrencia a corregir.
  - Atender: `llamado -> atendido` (`AsesorController.php:877`, `Turno.php:248`).
  - Aplazar: `llamado -> aplazado` (`AsesorController.php:975`, `Turno.php:293`).
  - Volver a llamar (aplazados): `aplazado -> llamado` (`AsesorController.php:1629`, `1637`).
  - Rellamar (solo UBA): `llamado -> llamado` (actualiza `fecha_llamado` para reanunciar en TV sin cambiar estado; `AsesorController.php:1748-1757`).
  - Transferir (solo UBA): turno origen (`llamado` o `atendido`) -> `atendido` + nuevo turno en servicio destino con `estado = 'pendiente'`, conservando `codigo`, `numero` y `prioridad` originales (`AsesorController.php:1034`, `1098-1127`). *Decisión TURNERORX (P-02):* `codigo` y `numero` son inmutables con unicidad por `(servicio_origen_id, fecha_operacion, numero)` y un campo propio de orden (`orden_cola`) para posicionar `primero`/`ultimo`.
- **Prioridades:** Solo 2 niveles efectivos: Normal (`3`, incluye compatibilidad `A/B/C`) y Prioritario/Alta (`5`, incluye `D/E`). Se considera prioritario si `prioridad >= 4` (`Turno.php:146-148`, `345-358`).
- **Numeración y formato:** Secuencia única por `(servicio_id, fecha_creacion::date)` sin importar prioridad; formato `{codigo}-{numero:03d}` (ej. `CP-001`) (`Turno.php:140`, `304-315`). *Diferencia:* UBA parsea con `explode('-', ...)` (falla si el código tiene guion); Fisiatría usa `strrpos(..., '-')` (`Turno.php:361-380`).
- **Regla 5:1 (`buscarTurnoConPesoProporcional`):**
  1. Solo evalúa turnos `pendiente` del día dentro de `$serviciosIds` (excluye `aplazado` y servicios con `ocultar_turno = true`).
  2. Si no hay prioritarios, toma el normal con menor `numero`; si no hay normales, el prioritario con menor `numero`.
  3. Si `primerPrioritario.numero <= primerNormal.numero`, llama al prioritario (orden natural).
  4. Si `primerPrioritario.numero > primerNormal.numero`, cuenta turnos normales (`prioridad < 4`, `estado in ['atendido', 'llamado']`, del día, en `$serviciosIds`) posteriores al `fecha_llamado` del último prioritario llamado/atendido (o todos si no hay). Si el conteo es `>= 5`, adelanta al prioritario; de lo contrario, llama al normal (`AsesorController.php:446-519`).
  5. *Regla confirmada para multi-servicio (F0-03):* se mantiene la comparación por `numero` entre servicios en `PriorityScheduler` y la vista previa `getColaTurnos()` con `prioridad DESC, numero ASC` (prioritarios arriba).

**Casos de prueba base (F0-03):**
1. *Numeración diaria:* emitir Normal y Prioritario en servicio `CP` el mismo día -> `CP-001` y `CP-002`; al día siguiente reinicia en `CP-001`.
2. *Orden natural 5:1:* pendientes `N-001`, `P-002`, `N-003` -> llama `N-001`; luego `P-002` tiene `numero <= N-003` -> llama `P-002` sin esperar 5.
3. *Adelanto 5:1:* pendientes `N-001..N-006` y `P-007`, con 0 normales previos -> llama `N-001..N-005` (5 seguidos); al 6.º llamado, conteo `>= 5` -> adelanta `P-007` antes que `N-006`.
4. *Aplazado y rellamado:* turno `llamado` -> `aplazar` -> `aplazado` (no sale en `llamarSiguiente`) -> `volverLlamar` -> `llamado`. Rellamar solo acepta `llamado`.

### 5.2 Reglas de sesión, cajas, no presencial, administración, TV y voz (F0-04)

- **Sesión única:** Al hacer login, si `tieneSessionActiva()` es verdadero y `session_id !== currentSessionId`, rechaza el nuevo login (`AuthController.php:79-83`). Si otra petición detecta `user->session_id !== currentSessionId` con sesión almacenada existente, cierra la sesión actual (`UpdateUserActivity.php:47-60`). Timeout de sesión de usuario: **15 min** (`User.php:182-193`).
- **Cajas:** Un asesor requiere `caja_seleccionada` para llamar turnos. Ocupación exclusiva (`asesor_activo_id`, `session_id`, `fecha_asignacion`). `Caja::estaOcupada()` y `scopeDisponibles()` usan timeout de **15 min** (`Caja.php:73-79`, `141`), pero `CleanExpiredBoxes` liberaba a los **30 min** (`CleanExpiredBoxes.php:43`). *Regla confirmada (F0-04):* timeout unificado en **15 min** tanto para sesión como para caja, renovado solo por acciones humanas (el polling no renueva). Al hacer `logout()`, se liberan las cajas del usuario (`AuthController.php:126-131`).
- **Canal no presencial:** Activar `iniciarCanalNoPresencial` marca `estado_asesor = 'no_disponible'` (`User.php:309-316`) y bloquea `llamarSiguienteTurno`, `llamarTurnoEspecifico` y `llamarSiguienteGeneral` (`AsesorController.php:346`, `722`, `1280`). Al finalizar, registra `CanalNoPresencialHistorial` (`AsesorController.php:625-631`). En Fisiatría, si Gmail está conectado, exige `gmail_message_id` y bloquea por transacción (`lockForUpdate`) que dos asesores atiendan el mismo correo o reabran uno ya atendido (`AsesorController.php:754-805`).
- **Reinicio de emergencia (`emergencyTurnos`):** Solo `Administrador`. Opciones: `pending` (borra `pendiente` y `aplazado` de hoy), `today` (borra todos los turnos de hoy) o `service` (borra turnos de hoy de un `servicio_id`). Conserva `turno_historial` intacto (`AdminController.php:530-609`).
- **TV y Voz:** `TvConfigController::getTurnosLlamados()` retorna últimos **5** turnos `llamado`/`atendido` de hoy con `ocultar_turno = false`, ordenados por `fecha_llamado DESC` (`TvConfigController.php:439-447`). `VoiceService::generateTurnCallAudio()` concatena MP3 en `public/audio/turnero/voice/` (`frases/turno.mp3`, `letras/{letra}.mp3`, `numeros/{numero}.mp3`, `frases/dirigirse-caja-numero.mp3`, `numeros/{caja}.mp3`), limitado hoy a 1 letra (`[A-Z]`) y números `1..100` (`VoiceController.php:24-26`, `VoiceService.php:21-41`, `78-96`). *Alcance TURNERORX:* se incluye validación de activos MP3 para códigos multi-letra/números > 100 y panel de administración de voz/soporte.
- **Soporte (`SoporteController`):** Formulario admin que en el heredado solo escribía en `laravel.log` (`SoporteController.php:36-53`). *Regla confirmada (F0-04):* se incluye en TURNERORX con persistencia en base de datos.

*Implementación TURNERORX (F4-A01 a F4-A03, F4-V03):*
- **Sesiones (`/admin/sesiones`):** lista quién tiene la sesión abierta, con su caja o actividad no presencial, y marca las vencidas. El administrador puede cerrar una, limpiar las vencidas o cerrar todas menos la suya (`CerrarSesionDeUsuario`, en `Auth`). Cerrar borra la sesión registrada: ese equipo sale en su siguiente petición con `session_replaced`. Además emite `Logout` para que, sin esperar esa petición, `Catalog` suelte la caja y `NonPresencial` cierre la actividad. La propia sesión no se cierra desde aquí (`sesion_propia`). La pantalla no se actualiza sola, para no mantener viva la sesión del administrador.
- **Turnos de hoy (`/admin/turnos`):** filtros por estado, servicio y código («AC-12», «ac12» o «12»), conteos por estado y 50 por página.
- **Reinicio de emergencia (`ReiniciarTurnosDelDia`, en `Queue`):** alcances `pendientes` (en espera y aplazados), `servicio` y `todos`, como `emergencyTurnos`. Exige escribir «REINICIAR». Borra turno por turno, así el observador deja en `turno_historial` una copia de cada uno con `datos_adicionales.reinicio` (alcance y administrador). La numeración sigue el máximo de los turnos que quedan: si se borran todos los de un servicio, vuelve a 1, como en el heredado. Los turnos borrados ya no cuentan en reportes ni en la TV.
- **Soporte (`/admin/soporte`, módulo `Support`):** el mismo formulario del heredado (tipo, prioridad, asunto, descripción, pasos y comportamiento esperado), guardado en `solicitudes_soporte` con autor, IP y navegador, más estado (abierta, en proceso, resuelta), respuesta y fecha de resolución. Borrar al autor no borra la solicitud.
- **Voz (`/admin/voz`, `AudiosVoz` en `Voice`):** revisa que estén los audios para anunciar los turnos 1 a N (300 por defecto, hasta 999) de cada código activo y cada caja (lo mismo que `voz:validar`), permite escuchar un anuncio de prueba en el navegador y subir un .mp3 (hasta 1 MB) con un nombre del anuncio (`letras/A.mp3`, `numeros/125.mp3`, `frases/turno.mp3`); si ya existe, lo reemplaza. El heredado generaba los audios con eSpeak-NG desde el servidor; en cPanel no hay programas externos, así que se graban o generan en otro equipo. Los audios subidos quedan en `public/audio/voz`: hay que respaldarlos o agregarlos al repositorio para que un despliegue no los pise. Con los audios actuales, los números del 600 al 900 de a cien no tienen audio propio (`numeros/600.mp3` a `numeros/900.mp3`), así que los turnos 600 a 999 se anuncian incompletos.

*Implementación TURNERORX (F1-05 a F1-08):* `App\Modules\Auth` (modelo `User`, enum `Rol`, servicio `SesionUnica`, acciones `IniciarSesion` y `CerrarSesion`) y middlewares `sesion.unica` / `sesion.unica:polling` y `rol:<Rol>`. Diferencias con el heredado: decide solo con `users.session_id` y `users.last_activity` (no consulta la tabla `sessions`, sirve con cualquier driver); regenera el id de sesión al entrar (evita fijación de sesión); limita a 5 intentos fallidos por usuario e IP; si la cuenta se abre en otro equipo o un administrador la cierra, la sesión vieja se cierra en su siguiente petición (`session_replaced`, 401) sin borrar la nueva; la inactividad responde `session_timeout`. Además, el login verifica y registra la sesión dentro de una transacción con `lockForUpdate()` sobre el usuario (dos logins simultáneos no pasan ambos) y tarda lo mismo exista o no el usuario. La liberación de cajas (F4-C04) escucha `Illuminate\Auth\Events\Logout`, para que `Auth` no dependa de `Catalog`: ese evento solo se emite al cerrar la sesión registrada (logout o inactividad); al cerrar una sesión reemplazada se emite `CurrentDeviceLogout`, para no liberar la caja que ocupa la sesión nueva.

*Implementación TURNERORX (F4-C01 a F4-C03):* el catálogo vive en `App\Modules\Catalog` (modelos `Servicio` y `Caja`; acciones `GuardarServicio`, `EliminarServicio` y `GuardarCaja`) y los usuarios en `App\Modules\Auth` (`GuardarUsuario`, `EliminarUsuario`). Las pantallas están en `/admin/servicios`, `/admin/cajas` y `/admin/usuarios`: listado en tabla, formularios en modal y avisos con `Inertia::flash`. Las tablas conservan los nombres del heredado. Reglas:
- **Servicios:** hay dos niveles; un subservicio cuelga de un servicio principal y no puede tener hijos. Un servicio con subservicios no puede volverse subservicio ni eliminarse. Con subservicios activos, el padre no pregunta prioridad (la preguntan sus subservicios). El código se guarda en mayúsculas, es único y admite letras, números y guion. Sin orden, el servicio va al final de sus hermanos.
- **Cajas:** el número es único (es el que anuncian la voz y la TV); el nombre se puede repetir.
- **Usuarios:** la contraseña es obligatoria al crear (mínimo 8 caracteres; el heredado admitía una vacía) y al editar, si se deja vacía, no cambia. La cédula y el correo son opcionales pero únicos, también en la base. Cambiar la contraseña, el rol o el usuario de otra persona cierra su sesión abierta. Nadie puede quitarse a sí mismo el rol de administrador ni eliminarse, y siempre debe quedar al menos un administrador.
- **Validación:** mensajes en español en `lang/es/validation.php`.
- **Con turnos (F4-Q01):** un servicio, una caja o un usuario con turnos, vivos o en el historial, no se elimina (`servicio_con_turnos`, `caja_con_turnos`, `usuario_con_turnos`); servicios y cajas se desactivan.

*Implementación TURNERORX (F4-C04 y F4-C05):*
- **Ocupación de cajas:** la caja guarda quién la tomó (`asesor_activo_id`, `session_id`, `fecha_asignacion`, `ip_asesor`, nombres del heredado). Una caja está en uso solo mientras siga viva la sesión que la tomó: su `session_id` coincide con `users.session_id` y esa sesión no venció por inactividad (15 min; el polling no renueva). Se calcula al consultar (`OcupacionCajas::ocupante()`), así que no hace falta la tarea `CleanExpiredBoxes` del heredado ni dos tiempos distintos (15 y 30 min).
- **Reglas:** `OcuparCaja` bloquea la fila con `lockForUpdate()` y rechaza una caja inactiva (`caja_inactiva`) o en uso por otro (`caja_ocupada`, con el nombre del asesor). Un asesor tiene una sola caja: al tomar otra suelta la anterior. La caja se libera al salir o vencer la sesión (listener `LiberarCajasAlCerrarSesion` sobre `Logout`), cuando el asesor la suelta o cuando un administrador la libera desde `/admin/cajas`. No se puede eliminar ni desactivar una caja en uso.
- **Estación del asesor (`/asesor`):** sin caja muestra las cajas activas con su estado; con caja, la caja, sus servicios y el espacio de la cola (F4-Q06). Rutas `POST` y `DELETE /asesor/caja`.
- **Servicios del asesor:** tabla `user_servicio` (como el heredado). La relación se declara en `Servicio::asesores()` y no en `User`, para que `Auth` no dependa de `Catalog`. `AsignarServicios` reemplaza la lista completa (`PUT /admin/usuarios/{id}/servicios`), solo para el rol Asesor y solo con servicios activos. Elegir un servicio que agrupa subservicios equivale a elegir sus subservicios activos (el heredado también los asignaba en bloque); se guardan los subservicios, porque los turnos se emiten en servicios sin hijos.

*Implementación TURNERORX (F4-Q01):*
- **Tablas `turnos` y `turno_historial`** con los nombres del heredado (`codigo` guarda el código del servicio, "AC"; el ticket muestra `codigo_completo`, "AC-007"), más `servicio_origen_id`, `fecha_operacion` (día operativo en America/Bogota) y `orden_cola` (posición en la cola; al emitir es el número). Si la emisión no los indica, el modelo los deduce: día de la hora de emisión, servicio actual y número.
- **Un ticket es una fila (P-02):** `codigo` y `numero` no cambian y son únicos por `(servicio_origen_id, fecha_operacion, numero)`. Por eso transferir (F4-Q11) mueve el mismo turno (cambian `servicio_id` y `orden_cola`) en lugar de crear otro como el heredado; la atención en el servicio de origen queda en el historial. Consecuencia para F5-04: los pares de turnos transferidos del heredado se unen en uno.
- **Historial:** `RegistrarHistorialTurno` (observador del modelo) guarda una copia al crear, cambiar o eliminar, con `tipo_backup` y `datos_adicionales` (`cambios`, `valores_anteriores`) como el heredado. Las acciones de cola deben guardar con Eloquent (las actualizaciones masivas no pasan por el observador). Borrar un servicio ya no borra su historial.
- **Prioridad:** la columna conserva 1-5; desde 4 es prioritario (`Prioridad::desdeValor`). TURNERORX emite 3 o 5.
- **Sin acoplar módulos:** `turnos.asesor_id` es un id sin relación (Queue no depende de Auth). Catalog y Auth preguntan si algo tiene turnos con el contrato `App\Shared\Contracts\UsoEnTurnos`, que implementa Queue y se registra en `AppServiceProvider`. Las claves foráneas restringen el borrado como respaldo.

*Implementación TURNERORX (F4-Q02, F4-Q03, F4-Q05):*
- **Numeración (`EmitirTurno`):** dentro de una transacción se bloquea la fila del servicio (`lockForUpdate()`) y se toma el mayor número del día de ese servicio de origen + 1; el índice único es el respaldo. Normal y prioritario comparten secuencia. Solo se emite en servicios activos, sin subservicios activos y con código (`servicio_inactivo`, `servicio_con_subservicios`, `servicio_sin_codigo`); si el servicio no pregunta prioridad, el turno es normal.
- **Kiosko (`/kiosko`, público):** muestra los servicios donde se puede pedir turno (con código, o que agrupan subservicios con código); una pregunta por paso (servicio, opción, tipo de atención) y el ticket en pantalla durante 12 s. Se reinicia tras 45 s sin uso. La emisión es `POST /kiosko/turnos` (JSON, limitado a 30 por minuto por IP). La impresión y el QR llegan con F4-Q04.
- **`PriorityScheduler`** (`Queue\Scheduling`): función pura con la regla 5:1 sobre `CandidatoTurno` (`id`, `orden` = `orden_cola`, `prioritario`); ante el mismo orden gana el id menor. Quien lo use (F4-Q06) le pasa los pendientes y cuántos normales se llamaron desde el último prioritario.

*Implementación TURNERORX (F4-Q04, F4-Q06, F4-Q07):*
- **Ticket y QR (F4-Q04):** al emitir, el kiosko recibe una URL firmada de seguimiento (`/seguimiento/{turno}`, vence al terminar el día del turno; cambiar el número invalida la firma) y su QR en SVG generado en el servidor con `bacon/bacon-qr-code` (sin servicios externos). Con `TURNERO_KIOSKO_IMPRIMIR=true` (por defecto) llama a `window.print()`; al imprimir solo sale el bloque de 80 mm. En el equipo del kiosko, Chrome con `--kiosk-printing` imprime sin diálogo. La página de seguimiento muestra el estado al abrirla; el polling llega con F4-D05.
- **Eventos de llamado (P-06):** tabla `turno_llamados` con id incremental, una fila por anuncio (`llamado`, `volver_a_llamar`; `rellamado` queda para F4-Q10) con el código y la caja anunciados. La TV (F4-D01) leerá desde el último id visto.
- **Llamar siguiente (`LlamarSiguiente`):** bloquea la caja del asesor (serializa sus clics) y los pendientes del día de los servicios pedidos; elige con `PriorityScheduler`, contando los normales llamados o atendidos desde el último prioritario en esos servicios. Un asesor no puede tener dos turnos llamados (`turno_en_curso`), ni cambiar o soltar la caja con uno en curso. Solo llama servicios asignados, activos y sin `ocultar_turno` (`servicio_no_asignado`); sin caja en esta sesión responde `sin_caja`.
- **Atender, aplazar, volver a llamar (F4-Q07):** atender y aplazar exigen que el turno esté llamado por ese asesor (`turno_no_disponible`) y guardan `duracion_atencion` en segundos desde el llamado. Aplazar conserva `fecha_llamado`, caja y asesor (el heredado borraba la hora). Cualquier asesor del servicio puede volver a llamar un aplazado del día, que se anuncia otra vez.
- **Estación del asesor:** `EstadoEstacion` arma turno en curso, cola agrupada por servicio padre (un «Llamar siguiente» por grupo), aplazados y atendidos de hoy. Lo entregan la página, cada acción JSON (`/asesor/turnos/...`) y el polling `GET /asesor/estado` (`sesion.unica:polling`, no renueva la sesión).

*Implementación TURNERORX (F4-Q08, F4-Q10, F4-V01, F4-V02, F4-D01, F4-D02):*
- **Llamar turno específico (`LlamarEspecifico`):** el asesor escribe el código del ticket («AC-7», «ac 007»). Solo turnos del día de sus servicios, pendientes o aplazados; bloquea la fila, así que no se puede quitar un turno ya llamado en otra caja (bug del heredado). No pasa por la regla 5:1. Errores: `codigo_invalido`, `turno_no_encontrado`, `turno_no_disponible`.
- **Rellamar (`Rellamar`, bandera `recall`):** solo el turno propio llamado; deja un evento `rellamado` sin cambiar estado ni `fecha_llamado`. Mínimo 10 s entre anuncios del mismo turno (`rellamado_reciente`). La ruta usa `feature:recall` (404 si la sede no la tiene).
- **Voz (`Voice\Services\SecuenciaVoz`):** «turno» + letras del código deletreadas + número + «diríjase a la caja número» + caja. Números > 100 sin audio propio se arman con centenas (137 = «cien» + «treinta y siete»). Un audio que falta se omite. Los .mp3 se copiaron del heredado a `public/audio/voz/` (sin los de prueba). `php artisan voz:validar --hasta=300` revisa los audios de todos los códigos activos y cajas y falla si falta alguno (hoy cubre hasta 500 por servicio).
- **Estado de la TV (`Display\Services\EstadoTv`, `GET /tv/estado?desde=`):** público, sin sesión ni cookies (sin `StartSession`, CSRF ni Inertia; `throttle:120,1`). Devuelve los últimos 5 llamados o atendidos del día, los anuncios con id mayor a `desde` (máximo 10, con su secuencia de voz) y `ultimo_id`. Sin `desde` no devuelve anuncios, para que una TV recién encendida no repita los del día. Los servicios con `ocultar_turno` no aparecen.
- **Pantalla TV (`/tv`, `Tv/Pantalla.vue`):** turno destacado en `PanelLlamado` tamaño `tv` (el que está sonando o el último llamado), 4 anteriores, espacio de multimedia (F4-D04) y barra de avisos fija (F4-D03). `useAudioQueue` reproduce un anuncio tras otro, salta clips dañados o colgados (8 s) y descarta los más viejos si hay más de 10. Si el navegador bloquea el sonido muestra «Activar sonido»; en el equipo de la TV, Chrome con `--autoplay-policy=no-user-gesture-required`.
- **La TV no habla si no está en pantalla:** al desmontar, al cerrar o recargar la página (`pagehide`) y al quedar oculta (otra pestaña, ventana minimizada), `useAudioQueue.detener()` corta el clip que suena y vacía la cola. Mientras está oculta no encola anuncios; al volver solo anuncia los nuevos.

*Implementación TURNERORX (F4-D03, F4-D04, F4-D05):*
- **Barra de avisos (`ConfiguracionTv`, F4-D03):** una fila (`configuracion_tv`) con mensaje (hasta 2000), segundos por vuelta (10 a 300) y si se muestra; se crea con un texto por defecto. Se edita en Administración → Pantalla TV.
- **Multimedia (`Multimedia`, F4-D04):** imágenes JPG, PNG, WebP o GIF y videos MP4 o WebM, hasta 50 MB (en cPanel también manda `upload_max_filesize`). Se guardan en `storage/app/private/multimedia` y se sirven por `GET /tv/multimedia/{id}` (sin sesión, con rangos para video y caché larga; la URL cambia al editar), sin el enlace simbólico de `storage`. El tipo sale del contenido del archivo. Orden con subir y bajar, pausar y eliminar (borra el archivo). En la TV las imágenes duran lo configurado y los videos van sin sonido hasta terminar; un archivo que falla se salta.
- **Los cambios llegan solos:** `GET /tv/estado` incluye `pantalla` (aviso y multimedia activa), así una TV encendida aplica la configuración en la siguiente consulta, sin recargar.
- **Seguimiento en vivo (`EstadoSeguimiento`, F4-D05):** la página del QR consulta `GET /seguimiento/{turno}/estado` con firma relativa y la misma vigencia del QR (sin sesión ni cookies, `throttle:60,1`). Deja de consultar cuando el turno termina o la firma vence (403). Al pasar a «llamado» vibra el celular. «Turnos antes» es aproximado: no simula la regla 5:1.
- **Pruebas:** `phpunit.xml` y `phpunit.mysql.xml` fuerzan las banderas apagadas, para que el `.env` local no cambie los resultados.

*Implementación TURNERORX (F4-Q09, F4-Q11, F4-Q12):*
- **Cola general (bandera `general_queue`, Fisiatría):** `POST /asesor/turnos/siguiente-general` llama con la regla 5:1 entre todos los servicios llamables del asesor. El estado de la estación agrega `cola_general`: hasta 25 pendientes con prioritarios arriba (como `getColaTurnos`), el total y el `sugerido` (`LlamarSiguiente::sugerir`, la misma elección sin bloquear ni llamar). Cada turno de la lista se llama con el llamado específico.
- **Transferir (bandera `transfer`, UBA), decisión P-02:** solo el turno propio llamado y hacia un servicio activo que atienda turnos (no un grupo ni el mismo). Se mueve la misma fila: cambia `servicio_id` y `orden_cola` (de primero = mínimo pendiente − 1; al final = máximo del día + 1), vuelve a pendiente y se limpian caja, asesor y hora de llamado. Conserva código, número, prioridad y `servicio_origen_id`. La fila del historial lleva `datos_adicionales.transferencia` (desde, hacia, asesor, caja, posición, duración), que el observador recibe por `Turno::$contextoHistorial`. Errores: `mismo_servicio`, `destino_invalido`, `turno_no_disponible`.
- **Historial del asesor (`HistorialAsesor`, `/asesor/historial`):** cifras del día (atendidos, prioritarios, tiempo promedio, aplazados, transferidos), atendidos por servicio y el detalle turno a turno. Los transferidos salen del historial porque la fila ya es de otro servicio. Se puede mirar hasta 31 días atrás.

*Implementación TURNERORX (F4-N01 a F4-N03):*
- **Sesiones (`App\Modules\NonPresencial`):** una sola tabla, `sesiones_no_presenciales`; la sesión abierta tiene `fin` nulo (el heredado la guardaba en columnas de `users` y la copiaba al historial al terminar). La duración va en segundos (el heredado, en minutos; F5-04 la convierte). Para iniciar hace falta caja y no tener un turno en curso (`turno_en_curso`); una abierta por asesor (`no_presencial_en_curso`, con `lockForUpdate` sobre el usuario). Mientras está abierta, llamar el siguiente, la cola general, un turno específico o volver a llamar un aplazado responden `en_no_presencial` (`ContextoAsesor::exigirCajaParaLlamar`). La estación recibe `no_presencial` y muestra «Fuera de la ventanilla» con el botón para volver. Al cerrar sesión o vencer por inactividad, la sesión abierta se cierra sola (escucha `Logout`); el heredado la dejaba abierta.
- **Buzón de Gmail (bandera `gmail_inbox`):** `ClienteGmail` habla con la API REST de Google por el cliente HTTP de Laravel (sin `google/apiclient`) y verifica siempre TLS. Solo lectura (`gmail.readonly`), un buzón activo a la vez (`gmail_conexiones`, tokens cifrados con `APP_KEY`), renovación automática del token; si Google lo revoca, `gmail_vencido`. El administrador conecta y desconecta en `/admin/no-presencial`; la ida a Google lleva un `state` aleatorio guardado en la sesión que la vuelta debe devolver (el heredado no lo comprobaba). Variables: `GMAIL_CLIENT_ID`, `GMAIL_CLIENT_SECRET`, `GMAIL_REDIRECT_URI` (por defecto `APP_URL/admin/gmail/callback`) y `GMAIL_SCOPE`.
- **Bandeja del asesor:** con la bandera y el buzón conectado, la actividad es un correo (no se escribe a mano, como en Fisiatría). Lista los 30 más recientes de la bandeja de entrada (30 s en caché, compartida), con búsqueda y el estado de cada uno: disponible, en atención (por quién) o atendido. `gmail_message_id` es único: un correo no lo atienden dos asesores ni se registra dos veces (`correo_en_atencion`, `correo_atendido`). El HTML del correo se muestra en un iframe `sandbox` sin scripts. Los adjuntos se piden por su parte del mensaje (Gmail cambia el id del adjunto en cada lectura) y el nombre y el tipo salen del correo, no de la URL (el heredado los tomaba de la consulta).
- **Administrador:** `/admin/no-presencial` muestra quién está fuera de la ventanilla ahora, lo finalizado hoy y las cifras del día.

*Implementación TURNERORX (F4-R01, F4-R02):*
- **Métricas (`App\Modules\Reporting\Services\MetricasTurnos`):** un solo servicio de lectura reemplaza `ReportesController::generarEstadisticas` y los 20 endpoints de `GraficosController`. Recibe un `FiltroReporte` (rango de días por `fecha_operacion`, hasta 366; servicios y asesores opcionales: sin elegir, cuenta todo, mientras el heredado obligaba a elegir al menos uno). Devuelve el resumen (turnos, atendidos, % atendidos, en espera, en atención, cancelados, prioritarios, transferidos, espera y atención promedio, tiempo total de atención), por día (con los días sin turnos), horas pico, día de la semana, por servicio, por asesor y canal no presencial. Espera = de sacar el turno a su llamado; las transferencias salen del historial (P-02) y cuentan para el asesor que transfirió. Las agrupaciones por hora se hacen en PHP para servir igual en SQLite y MySQL.
- **Tablero en vivo (`PanelEnVivo`, `/admin`):** cifras de hoy, cada caja activa con su asesor (ocupación vigente), el turno que atiende o si está fuera de la ventanilla, la espera por servicio y los turnos por hora. Se actualiza por polling en `/admin/panel/estado` (`sesion.unica:polling`, no renueva la sesión).
- **Reportes (`/admin/reportes`):** por defecto los últimos 7 días; atajos (hoy, 7 y 30 días, este mes) y filtros por servicio y asesor en la URL. Gráficas de barras de una sola serie hechas en HTML (sin librería): un tono, la cifra al pasar el puntero y una tabla oculta para lectores de pantalla.

*Implementación TURNERORX (F4-R03, F4-R04):* `GET /admin/reportes/exportar/{excel|pdf}` usa el mismo filtro de la pantalla (el ya consultado, en la URL) y las mismas librerías del heredado (`phpoffice/phpspreadsheet`, `barryvdh/laravel-dompdf`; ambas necesitan la extensión GD de PHP).
- **Excel (`ReporteExcel`):** hojas Resumen, Por día, Por servicio, Por asesor, No presencial y Turnos (todos los turnos del rango, leídos por partes con `lazy()`). Las duraciones son tiempo de Excel (`[h]:mm:ss`) y las fechas, fechas: se ordenan y suman. Encabezado azul HUV, autofiltro y fila fija. Todo texto se escribe como texto explícito, así una observación que empiece por «=» no se ejecuta como fórmula (el heredado escribía con `setCellValue`).
- **PDF (`ReportePdf`, vista `reportes/pdf`):** A4 horizontal con el resumen, por servicio, por asesor, canal no presencial, los días con turnos y los primeros 300 turnos (el detalle completo va en el Excel). Fuente recortada a los caracteres usados: unas decenas de KB.

*Implementación TURNERORX (F5-01, F5-04):*
- **Flujo extremo a extremo (`tests/Feature/EndToEnd/FlujoPresencialTest`):** solo por HTTP y con inicio de sesión real: el administrador crea servicio, caja y asesor; el kiosco emite un turno normal y uno prioritario; el asesor toma la caja, llama, aplaza, atiende, vuelve a llamar el aplazado y cierra sesión (la caja queda libre); la TV anuncia con su secuencia de audios; el panel y los reportes cuadran, y el Excel se descarga. La prueba encontró que «aplazados» por asesor contaba los turnos que *seguían* aplazados: ahora `MetricasTurnos` cuenta las veces que cada asesor aplazó, desde `turno_historial`, aunque el turno se atendiera después.
- **Flujo no presencial (`tests/Feature/EndToEnd/FlujoNoPresencialTest`, F5-02):** con la bandeja de Gmail encendida y Google simulado: el administrador conecta el buzón por OAuth; la asesora toma la caja, lee y atiende un correo con nota (no puede llamar turnos mientras tanto y el administrador la ve en Sesiones y en el panel no presencial), vuelve y atiende un turno presencial, empieza otro correo y cierra sesión sin terminarlo (se cierra solo y libera la caja); el panel, los reportes y el Excel cuadran. No encontró errores.
- **Matriz de configuración por sede (F5-03, ADR-06):** `tests/Feature/Sede/MatrizConfiguracionTest` corre las 16 combinaciones de las cuatro banderas. En cada una, la capacidad apagada no tiene ruta (404) ni aparece en la pantalla (`features`, `destinos`, `cola_general`, `bandeja`, `gmail`), y la encendida funciona sin depender de las otras. `php artisan turnero:configuracion` muestra la sede, su perfil, las banderas, tiempos y consultas, y sale con error si falta algo (APP_KEY, APP_DEBUG en producción, código de sede, credenciales `GMAIL_*` con la bandeja encendida); se corre antes de cada despliegue (F6-04). Perfiles:

  | Bandera (`.env`) | UBA | Fisiatría |
  |---|---|---|
  | `TURNERO_FEATURE_TRANSFER` | true | false |
  | `TURNERO_FEATURE_RECALL` | true | false |
  | `TURNERO_FEATURE_GENERAL_QUEUE` | false | true |
  | `TURNERO_FEATURE_GMAIL_INBOX` | false | true (con `GMAIL_*`) |

  Cualquier otra combinación es válida («personalizado»): las banderas son independientes.
- **Migración heredada (`php artisan turnero:migrar-heredado --origen=uba|fisiatria [--simular]`):** lee la conexión `heredado` (`HEREDADO_DB_*` en `.env`) y copia usuarios (el hash bcrypt sirve tal cual), servicios y subservicios, cajas, asignaciones, turnos, historial, sesiones del canal no presencial (minutos → segundos; las abiertas se cierran) y el aviso de la TV. `migracion_heredada` guarda cada equivalencia, así que repetirla no duplica: los turnos ya copiados se actualizan para poder hacer un ensayo y luego la copia final. Lo que ya existe con la misma clave (usuario, código de servicio, número de caja) se reutiliza sin cambiarlo. La copia de una transferencia del heredado (mismo código y número, «Transferido desde…») se une al turno original y deja la transferencia en el historial (P-02). `--simular` hace todo en una transacción y la deshace. No copia multimedia ni la conexión de Gmail (se vuelven a subir y autorizar). Prueba con una base SQLite en memoria y datos inventados (`tests/Feature/Migracion/MigrarHeredadoTest`, ADR-11).

*Implementación TURNERORX (F6-01):*
- **Concurrencia real (`tests/Feature/Shared/ConcurrenciaTest`, solo `composer test:mysql`):** lanza procesos PHP independientes (`tests/Concurrencia/trabajador.php`), cada uno con su conexión, que arrancan en el mismo instante. Los datos se guardan de verdad y las tablas se vacían antes y después. Casos: 8 kioscos emiten 80 turnos del mismo servicio (números 1–80, sin repetir ni saltar); 8 asesores llaman y atienden 40 turnos (cada uno una sola vez, ninguno queda, un anuncio por turno); 10 asesores eligen la misma caja (gana uno, los demás reciben `caja_ocupada`).
- **Interbloqueo encontrado y corregido:** con varios asesores, «llamar siguiente» (bloquea el rango de pendientes del índice `turnos_cola_index`) y «atender» (mueve un turno de ese rango a otro estado) se cruzaban y MySQL cancelaba una transacción (1213); el asesor habría visto un error 500. Ahora todas las acciones bloquean en el mismo orden, caja → servicios (por id, `ReglasDeLlamado::bloquearServicios`) → turnos, y las que compiten usan `App\Shared\Database\Transaccion::conReintentos` (3 intentos) como respaldo. Sus cierres solo trabajan en la base, para poder repetirse.
- **Consultas del polling (`RendimientoPollingTest`):** con 6 servicios y 6 asesores, al pasar de 30 a 270 turnos en el día las rutas consultadas cada pocos segundos hacen las mismas consultas: TV 6–7, celular 3, estación del asesor 7 y tablero en vivo 17 (tope de la prueba: 30). Los índices de `turnos`, `turno_llamados` y `turno_historial` cubren esas consultas.

**Casos de prueba base (F0-04):**
1. *Sesión única:* usuario autenticado en sesión A -> intento de login en sesión B recibe error `session_active`; tras expirar 15 min sin actividad, sesión B sí puede ingresar.
2. *Caja y logout:* asesor ocupa Caja 1 -> otro asesor la ve ocupada; al hacer `logout()` o expirar timeout, Caja 1 queda disponible.
3. *Bloqueo no presencial:* asesor en canal no presencial intenta `llamarSiguienteTurno` -> HTTP 403; al finalizar canal, vuelve a poder llamar.
4. *Reinicio de emergencia:* `emergencyTurnos('pending')` elimina `pendiente`/`aplazado` de hoy pero mantiene `turno_historial`.
