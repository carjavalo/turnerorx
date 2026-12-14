# TURNERORX — aplicación `turnero`

Turnero unificado para UBA y Fisiatría. Monolito modular en **Laravel 13 (PHP 8.3+)**; el frontend (Inertia 3 + Vue 3 + TypeScript + Tailwind v4) se incorpora en la tarea F2-01.

La arquitectura, las decisiones y el backlog viven en la raíz del repositorio:

- [`documentation/ARCHITECTURE.md`](../../documentation/ARCHITECTURE.md)
- [`documentation/DECISIONS.md`](../../documentation/DECISIONS.md)
- [`documentation/ROADMAP.md`](../../documentation/ROADMAP.md)

## Puesta en marcha local

Requisitos: PHP 8.3 o superior con `pdo_mysql`, `pdo_sqlite`, `mbstring`, `openssl`, `zip`, `gd`, `curl`; Composer 2; Node.js 20 o superior (solo para compilar el frontend: en producción se sube `public/build`).

```powershell
composer install
Copy-Item .env.example .env
php artisan key:generate
npm install
npm run build
composer check
```

Para desarrollar el frontend con recarga en caliente: `npm run dev` junto a `php artisan serve`. El sistema visual se ve en `http://localhost:8000/_estilo` (solo en local; ver `documentation/DESIGN.md`).

## Calidad de código

| Comando | Qué hace |
|---|---|
| `composer lint` | Formatea el código PHP con Pint (`pint.json`, preset `laravel`). |
| `composer analyse` | Análisis estático con Larastan, nivel 6 (`phpstan.neon`). |
| `composer test` | Ejecuta PHPUnit. |
| `composer check` | Valida `composer.json`, verifica formato sin modificar, analiza y prueba. Debe pasar antes de cerrar cualquier tarea. |
| `npm run typecheck` | Verifica tipos de TypeScript y Vue con `vue-tsc`. |
| `npm run lint` | ESLint con reglas tipadas para Vue y TypeScript (`npm run lint:fix` corrige). |
| `npm run test` | Pruebas de frontend con Vitest (`resources/js/**/*.test.ts`). |
| `npm run check` | Tipos, lint, pruebas y compilación. Debe pasar junto a `composer check`. |

No se usan `baseline` ni comentarios `@phpstan-ignore`: los errores se corrigen en su causa.

### Base de datos (MySQL o MariaDB)

1. Crear las dos bases (con el usuario que corresponda):

   ```sql
   CREATE DATABASE turnerorx CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   CREATE DATABASE turnerorx_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   ```

2. Poner host, usuario y contraseña en `.env` (`DB_*`). Con MariaDB, `DB_CONNECTION=mariadb`.
3. `php artisan migrate --seed`. En entorno local el seeder crea dos usuarios de prueba, `admin` (Administrador) y `asesor` (Asesor), con contraseña `password`; en otros entornos no crea nada.
4. Instalación limpia (opcional): `php artisan turnero:instalar` borra todos los datos, crea las tablas desde las migraciones y deja solo el administrador `admin` con clave `Turnero2026` (o `TURNERO_CLAVE_INICIAL`). Pide confirmación; en producción exige `--force`. No hay un `.sql` de inicialización: las migraciones son la única fuente del esquema.

### Dos formas de correr las pruebas

- `composer test` / `composer check`: SQLite en memoria, rápido, sin servidor (`phpunit.xml`).
- `composer test:mysql`: contra MySQL/MariaDB real usando las credenciales de `.env` y la base `turnerorx_test`, que se vacía en cada ejecución (`phpunit.mysql.xml`). Las pruebas de bloqueos y concurrencia usan el trait `Tests\Concerns\RequiresMysql` y solo corren aquí (P-03). Las tareas que tocan numeración o llamado de turnos deben pasar también este comando.
