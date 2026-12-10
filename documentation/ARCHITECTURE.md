# Arquitectura de TURNERORX

**Estado:** Propuesta arquitectónica (pendiente de aprobación)  
**Basado en:** Auditoría técnica de UBA (`Turnerouba`) y Fisiatría (`Turnerofisiatria`)

---

## 1. Estilo arquitectónico y stack tecnológico

TURNERORX adopta un **Monolito Modular** sobre **Laravel 12 (PHP 8.2+)** con **Inertia.js + Vue 3 (TypeScript) + Tailwind CSS v4** compilado con **Vite 6** y base de datos **MySQL / MariaDB** (SQLite en pruebas).

- **Por qué Monolito Modular:** Las sedes hospitalarias despliegan en servidores PHP/MySQL estándar (XAMPP local o Apache/Nginx/cPanel). Un único artefacto desplegable evita la complejidad operativa de microservicios, CORS o múltiples procesos de servidor, mientras impone límites estrictos entre dominios mediante módulos desacoplados.
- **Por qué Inertia.js + Vue 3 + TypeScript:** Elimina las vistas Blade monolíticas de hasta 3,083 líneas con JavaScript inline detectadas en la auditoría, permite componentes reutilizables y tipado de contratos sin requerir un servidor Node.js en producción ni autenticación por tokens separada.

---

## 2. Estructura concreta de carpetas (`turnerorx/`)

```text
turnerorx/
├── documentation/                  # ARCHITECTURE.md, DECISIONS.md, ROADMAP.md
├── audit-results/                  # Evidencia histórica de UBA y Fisiatría (solo lectura)
├── sources/                        # Referencias a sistemas heredados (solo lectura)
├── packages/                       # Reservado para contratos/librerías compartidas futuras
└── apps/
    └── turnero/                    # Aplicación principal Laravel 12 + Inertia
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
        │       └── Pages/          # Pantallas por rol: Auth/, Kiosk/, Tv/, Mobile/, Asesor/, Admin/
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
| **Queue** | Generación de turnos, numeración diaria atómica, llamado por servicio/general, transferencia, aplazamiento, re-llamado y `TurnoHistorial`. | Transacciones con `lockForUpdate()` para evitar colisiones; `PriorityScheduler` puro y testeable; capacidades `transferir` y `llamarGeneral` activables por configuración. |
| **Display** | Configuración de ticker TV, gestión de multimedia y entrega de estado de turnos para TV y Móvil (QR). | Endpoints ligeros sin sesión (`no.session.api`) con respuesta optimizada para polling determinista. |
| **Voice** | Resolución de secuencia de audios `.mp3` para llamado de turnos y validación de activos faltantes. | Extrae la cola de reproducción y recuperación de `AudioContext` al composable `useAudioQueue.ts` en frontend. |
| **NonPresencial** | Registro de tiempo/actividad fuera de ventanilla e integración opcional con buzón Gmail OAuth2. | Conserva el patrón limpio `GmailService` + `GmailConnection` (tokens cifrados) desacoplado de `AsesorController`. |
| **Reporting** | Consultas agregadas para gráficos y generación de reportes PDF/Excel. | Consultas encapsuladas en servicios de lectura, sin lógica SQL en controladores ni vistas. |

---

## 4. Reglas de organización, dependencias y estándares

1. **Dirección de dependencias:** `Http/Controllers` -> `Modules/*/Actions` (casos de uso) -> `Modules/*/Domain` / `Models`. Los controladores **no** contienen consultas Eloquent complejas ni lógica de negocio; los módulos **no** importan controladores ni vistas.
2. **Comunicación Frontend-Backend:**
   - Navegación y vistas protegidas vía **Inertia** con props tipadas.
   - Acciones asíncronas y polling de pantallas públicas (TV/Móvil) vía JSON con contratos explícitos (`{ success, data, message }`) y tipos TypeScript en `resources/js/types/`.
   - **Tiempo real:** Polling HTTP explícito con intervalos configurables (sin stubs falsos de `window.Echo`). Si en el futuro se requiere WebSocket real, se implementará mediante un puerto `BroadcastPort` (ej. Laravel Reverb).
3. **Estándares de código y calidad:**
   - Controladores < 200 líneas; acciones/servicios de caso de uso con responsabilidad única.
   - Componentes Vue < 300 líneas; lógica de temporizadores, polling y audio aislada en `composables/`.
   - Toda mutación crítica de cola o numeración debe ejecutarse dentro de `DB::transaction()`.
   - Todo nuevo módulo o regla de negocio requiere pruebas `Unit` o `Feature` en PHPUnit.
   - Formato obligatorio con **Laravel Pint** (PHP) y **ESLint / TypeScript** (Frontend).
