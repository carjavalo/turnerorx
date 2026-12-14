# TURNERORX

Sistema unificado de gestión de turnos hospitalarios para **UBA** y **Fisiatría**, construido como un **Monolito Modular** en **Laravel 13 (PHP 8.3+)**, **Inertia.js 3**, **Vue 3 (TypeScript)**, **Tailwind CSS v4** y **MySQL / MariaDB**.

Consolida en una sola base de código parametrizable las capacidades de ambos sistemas heredados (`Turnerouba` y `Turnerofisiatria`), eliminando bifurcaciones de código fuente, corrigiendo condiciones de carrera mediante transacciones y bloqueos pesimistas, y aplicando línea base estricta de seguridad (CSRF estándar y verificación TLS).

---

## Estructura del repositorio

```text
turnerorx/
├── apps/
│   └── turnero/                    # Aplicación principal Laravel 13 + Inertia 3 + Vue 3
├── documentation/                  # Arquitectura, ADRs, sistema de diseño y roadmap
│   ├── ARCHITECTURE.md             # Diseño modular, reglas de negocio y matriz de dependencias
│   ├── DECISIONS.md                # Registro de decisiones arquitectónicas (ADR-01..ADR-08+)
│   ├── DESIGN.md                   # Guía visual y tokens de interfaz (/_estilo en local)
│   └── ROADMAP.md                  # Backlog ordenado y estado de implementación
├── audit-results/                  # Diagnóstico e inventario de los sistemas heredados (solo lectura)
└── sources/                        # Referencias a repositorios heredados UBA y Fisiatría (solo lectura)
```

### Organización interna de `apps/turnero/`

```text
apps/turnero/
├── app/
│   ├── Console/                    # Comandos Artisan (incluye Migracion/MigradorHeredado.php)
│   ├── Http/
│   │   ├── Controllers/            # Controladores delgados (HTTP/Inertia <-> Casos de uso)
│   │   ├── Middleware/             # CSRF estándar, roles, sesión única y limpieza de cajas
│   │   └── Requests/               # FormRequests de validación
│   ├── Modules/                    # Núcleo de negocio desacoplado por dominio
│   │   ├── Auth/                   # Autenticación por nombre_usuario, sesión única y roles (Admin/Asesor)
│   │   ├── Catalog/                # Servicios (2 niveles), cajas (timeout 15 min) y asignaciones
│   │   ├── Display/                # Configuración TV, multimedia y endpoints públicos TV/Móvil
│   │   ├── NonPresencial/          # Canal no presencial manual e integración opcional Gmail OAuth2
│   │   ├── Queue/                  # Turnos, numeración diaria atómica, PriorityScheduler (5:1), historial
│   │   ├── Reporting/              # Métricas en vivo/históricas y exportación PDF / Excel
│   │   ├── Support/                # Solicitudes de soporte con persistencia en base de datos
│   │   └── Voice/                  # Resolución de secuencia MP3 y validación de activos de audio
│   ├── Providers/                  # Service providers de la aplicación
│   └── Shared/                     # Contratos transversales (p. ej. disponibilidad), feature flags y excepciones
├── config/
│   └── turnero.php                 # Parámetros por sede, feature flags, timeouts y polling
├── database/
│   ├── factories/                  # Factories para pruebas
│   ├── migrations/                 # Esquema unificado de base de datos
│   └── seeders/                    # Seeders (usuarios de prueba solo en entorno local)
├── resources/
│   └── js/
│       ├── components/             # Componentes Vue base compartidos
│       ├── composables/            # Lógica reutilizable (polling, cola de audio, cronómetro)
│       ├── layouts/                # Layouts por rol (AdminLayout, AsesorLayout, etc.)
│       ├── lib/                    # Cliente HTTP tipado y utilidades
│       ├── pages/                  # Pantallas Inertia por área:
│       │   ├── Admin/              # Administración, reportes, TV config, sesiones, usuarios
│       │   ├── Asesor/             # Estación de llamado, selección de caja, canal no presencial
│       │   ├── Auth/               # Inicio de sesión
│       │   ├── Dev/                # Vistas de desarrollo (/_estilo en local)
│       │   ├── Kiosko/             # Emisión de turnos y ticket térmico/QR
│       │   ├── Seguimiento/        # Seguimiento móvil por QR
│       │   └── Tv/                 # Pantalla pública de llamados y multimedia
│       ├── test/                   # Utilidades de pruebas frontend
│       └── types/                  # Interfaces TypeScript alineadas con contratos backend
├── routes/
│   ├── web.php                     # Rutas Inertia, JSON y endpoints públicos sin sesión
│   └── console.php                 # Comandos de consola
└── tests/
    ├── Concerns/                   # Traits de soporte (ej. RequiresMysql para pruebas de bloqueo)
    ├── Concurrencia/               # Pruebas de concurrencia sobre MySQL/MariaDB real
    ├── Feature/                    # Pruebas de integración HTTP, CSRF, roles y flujos completos
    └── Unit/                       # Pruebas unitarias (PriorityScheduler, arquitectura, reglas puras)
```

---

## Principios arquitectónicos clave

- **Dependencias acíclicas entre módulos:** `Shared` no depende de ningún módulo; `Auth` solo de `Shared`; `Catalog` de `Shared` y `Auth`; `NonPresencial` implementa el contrato de disponibilidad del asesor; `Queue` consulta disponibilidad mediante ese contrato sin acoplarse directamente a `NonPresencial`; `Display` y `Reporting` consumen servicios de lectura sin lógica SQL en controladores.
- **Integridad transaccional:** La numeración diaria, el llamado y la transferencia de turnos operan dentro de `DB::transaction()` con `lockForUpdate()` e índices únicos en base de datos, manteniendo `codigo` y `numero` inmutables.
- **Inertia + JSON:** Navegación y CRUD administrativos con **Inertia 3**; kiosko, estación de asesor y pantallas públicas (TV y seguimiento móvil) sobre contratos **JSON** explícitos (`{ success, data, message }`).
- **Polling determinista y voz offline:** Sin stubs de Pusher/Echo. La pantalla TV consume eventos de llamado con `id` incremental mediante polling configurable y reproduce secuencias MP3 pregeneradas en orden.
- **Seguridad por defecto:** Middleware CSRF nativo sin exclusiones, cookies `SameSite=Lax` (con soporte `Secure` configurable según HTTPS por sede o red local) y verificación TLS activa para integraciones externas.

---

## Configuración por sede (Feature Flags)

El comportamiento diferencial entre sedes se controla en [`apps/turnero/config/turnero.php`](apps/turnero/config/turnero.php) mediante variables de `.env` (leídas vía `App\Shared\Features\FeatureFlags`). Todas las banderas opcionales inician apagadas (`false`):

| Variable `.env` | Propósito |
|---|---|
| `TURNERO_SEDE` / `TURNERO_SEDE_NOMBRE` | Identificador y nombre de la sede (`uba`, `fisiatria`, etc.). |
| `TURNERO_FEATURE_TRANSFER` | Habilita transferencia de turnos entre servicios conservando el código (UBA). |
| `TURNERO_FEATURE_RECALL` | Habilita rellamado en TV de un turno ya en estado `llamado` (UBA). |
| `TURNERO_FEATURE_GENERAL_QUEUE` | Habilita llamado general multi-servicio y vista previa de cola (Fisiatría). |
| `TURNERO_FEATURE_GMAIL_INBOX` | Habilita bandeja de correo Gmail OAuth2 en canal no presencial (Fisiatría). |
| `TURNERO_KIOSKO_IMPRIMIR` | Activa impresión automática del ticket en kiosko (`true` por defecto). |
| `TURNERO_SESSION_TIMEOUT` / `TURNERO_CAJA_TIMEOUT` | Minutos de inactividad humana antes de liberar sesión y caja (`15` por defecto). |
| `TURNERO_POLL_TV` / `TURNERO_POLL_MOVIL` / `TURNERO_POLL_ASESOR` | Intervalos de polling en segundos (`2`, `5`, `5` por defecto). |

---

## Puesta en marcha local

### Requisitos
- **PHP** `^8.3` (preferible `8.4+`) con extensiones `pdo_mysql`, `pdo_sqlite`, `mbstring`, `openssl`, `zip`, `gd`, `curl`
- **Composer** `2.x`
- **Node.js** `20+` y **npm** (solo requerido para compilar assets en desarrollo/CI; en producción se despliega `public/build`)
- **MySQL** o **MariaDB**

### Instalación

```powershell
cd apps/turnero
composer install
Copy-Item .env.example .env
php artisan key:generate
```

Configura la conexión en `apps/turnero/.env` (`DB_*`; para MariaDB usar `DB_CONNECTION=mariadb`) y crea las bases de datos:

```sql
CREATE DATABASE turnerorx CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE DATABASE turnerorx_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

Ejecuta migraciones, compila el frontend y valida el entorno:

```powershell
php artisan migrate --seed
npm install
npm run build
composer check
```

> En entorno `local`, el seeder crea los usuarios de prueba `admin` (`Administrador`) y `asesor` (`Asesor`) con contraseña `password`.

Para dejar una base **limpia** (sin catálogo, cajas ni turnos), con un único administrador `admin`:

```powershell
php artisan turnero:instalar
```

> Borra **todos** los datos de la base configurada en `.env` y pide confirmación antes. La clave es `Turnero2026`, o la de `TURNERO_CLAVE_INICIAL` si está definida. En producción exige `--force`. Cambie la clave al entrar por primera vez.

Para desarrollo con recarga en caliente:

```powershell
composer dev
```

---

## Calidad de código y pruebas

Todos los comandos se ejecutan dentro de `apps/turnero/`:

| Comando | Descripción |
|---|---|
| `composer check` | Valida `composer.json`, verifica formato (`pint --test`), ejecuta análisis estático Larastan nivel 6 (`phpstan.neon`) y corre PHPUnit sobre SQLite en memoria. |
| `composer test:mysql` | Ejecuta PHPUnit contra `turnerorx_test` (`phpunit.mysql.xml`), incluyendo pruebas de bloqueos y concurrencia (`Tests\Concerns\RequiresMysql`). |
| `composer lint` | Formatea el código PHP con Laravel Pint (`pint.json`). |
| `composer analyse` | Ejecuta Larastan (`phpstan analyse --memory-limit=512M --no-progress`). |
| `npm run check` | Ejecuta verificación de tipos (`vue-tsc`), ESLint, pruebas unitarias con Vitest y `vite build`. |
| `npm run test` | Ejecuta pruebas unitarias del frontend con Vitest. |

---

## Documentación adicional

- [ARCHITECTURE.md](documentation/ARCHITECTURE.md) — Arquitectura modular, reglas operativas y matriz de dependencias.
- [DECISIONS.md](documentation/DECISIONS.md) — Decisiones arquitectónicas (ADRs).
- [DESIGN.md](documentation/DESIGN.md) — Sistema de diseño y convenciones visuales.
- [ROADMAP.md](documentation/ROADMAP.md) — Backlog detallado y estado de tareas.
- [apps/turnero/README.md](apps/turnero/README.md) — Guía técnica específica de la aplicación Laravel.
