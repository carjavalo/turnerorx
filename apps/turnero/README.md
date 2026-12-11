# TURNERORX — aplicación `turnero`

Turnero unificado para UBA y Fisiatría. Monolito modular en **Laravel 13 (PHP 8.3+)**; el frontend (Inertia 3 + Vue 3 + TypeScript + Tailwind v4) se incorpora en la tarea F2-01.

La arquitectura, las decisiones y el backlog viven en la raíz del repositorio:

- [`documentation/ARCHITECTURE.md`](../../documentation/ARCHITECTURE.md)
- [`documentation/DECISIONS.md`](../../documentation/DECISIONS.md)
- [`documentation/ROADMAP.md`](../../documentation/ROADMAP.md)

## Puesta en marcha local

Requisitos: PHP 8.3 o superior con `pdo_mysql`, `pdo_sqlite`, `mbstring`, `openssl`, `zip`, `gd`, `curl`; Composer 2.

```powershell
composer install
Copy-Item .env.example .env
php artisan key:generate
composer check
```

## Calidad de código

| Comando | Qué hace |
|---|---|
| `composer lint` | Formatea el código PHP con Pint (`pint.json`, preset `laravel`). |
| `composer analyse` | Análisis estático con Larastan, nivel 6 (`phpstan.neon`). |
| `composer test` | Ejecuta PHPUnit. |
| `composer check` | Valida `composer.json`, verifica formato sin modificar, analiza y prueba. Debe pasar antes de cerrar cualquier tarea. |

No se usan `baseline` ni comentarios `@phpstan-ignore`: los errores se corrigen en su causa.

La conexión a MySQL/MariaDB y la base de pruebas se configuran en F1-02; hasta entonces las pruebas usan SQLite en memoria (`phpunit.xml`).
