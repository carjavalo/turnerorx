# Inventario de Repositorios — Fase 0

**Fecha de auditoría:** 2026-12-10  
**Workspace objetivo:** `c:\Users\jesalazar\Desktop\Projects HUV\turnerorx`  
**Alcance de auditoría:** Inspección estática en modo solo lectura de `Turnerouba` (UBA) y `Turnerofisiatria` (Fisiatría).

---

## 1. Ubicación de repositorios y límites

| Sistema | Ruta del repositorio | Rama Git | Último commit | Notas |
|---|---|---|---|---|
| **UBA** | `c:\Users\jesalazar\Desktop\Projects HUV\Turnerouba` | `main` | `7382e6e` — *Enhance ticket print styles for EPSON TM-T20III* | Tratado como fuente de solo lectura |
| **Fisiatría** | `c:\Users\jesalazar\Desktop\Projects HUV\Turnerofisiatria` | `feature-gmail-service` | `0d81d1a` — *chore: compatibilidad PHP 8.5 en database.php, deps actualizadas y guia de flujos* | Tratado como fuente de solo lectura |
| **TURNERORX** | `c:\Users\jesalazar\Desktop\Projects HUV\turnerorx` | N/A | N/A | Workspace destino para artefactos de auditoría (`audit-results/`) y desarrollo futuro |

> **Nota sobre directorios hermanos:** En la carpeta padre también existen `c:\Users\jesalazar\Desktop\Projects HUV\kiosko-config-uba` y `mis`, pero quedan fuera del alcance solicitado (`kiosko-config-uba` además presenta acceso restringido a nivel de sistema/sandbox).

---

## 2. Stack tecnológico y manifiestos

Ambos repositorios son aplicaciones web monolíticas en **Laravel 12** con **Vite + Tailwind CSS v4 + Alpine.js** en el frontend y scripts auxiliares en **Python / PowerShell** para la generación de audio Text-to-Speech (TTS).

| Categoría | UBA (`Turnerouba`) | Fisiatría (`Turnerofisiatria`) |
|---|---|---|
| **Lenguaje / Runtime** | PHP `^8.2` | PHP `^8.2` |
| **Framework Backend** | `laravel/framework` `^12.0` | `laravel/framework` `^12.0` |
| **Tiempo real / Broadcasting** | `pusher/pusher-php-server` `^7.2`, `laravel-echo` `^2.1.6`, `pusher-js` `^8.4.0` | Igual |
| **Documentos / Exportación / QR** | `barryvdh/laravel-dompdf` `^3.1`, `phpoffice/phpspreadsheet` `^4.4`, `simplesoftwareio/simple-qrcode` `^4.2` | Igual |
| **APIs externas** | Ninguna adicional a Pusher | `google/apiclient` `^2.20` (integración Gmail) |
| **Build y UI Frontend** | `vite` `^6.2.4`, `laravel-vite-plugin` `^1.2.0`, `@tailwindcss/vite` `^4.0.0`, `tailwindcss` `^4.0.0`, `alpinejs` `^3.14.9`, `axios` `^1.8.2` | Igual |
| **Pruebas** | `phpunit/phpunit` `^11.5.3`, `mockery/mockery` `^1.6` | Igual |
| **Desarrollo / Herramientas** | `laravel/pint` `^1.13`, `laravel/pail` `^1.2.2`, `laravel/sail` `^1.41`, `concurrently` `^9.0.1` | Igual |
| **Scripts auxiliares** | Python (`generate_voice_google.py`, `generate_voice_simple.py`, `generate_more_numbers.py`, `regenerate_voice_louder.py`), PowerShell (`download_piper.ps1`, `setup_piper.ps1`, `install_piper_simple.ps1`), Batch/Shell (`start-*.bat`, `switch-env.*`, `clear-sessions.bat`, `fix-session-419.bat`) | Igual |
| **Volcados de base de datos** | `turnero_huv_final.sql`, `documentation/turnero_huv.sql` | Igual |

---

## 3. Tamaño de directorios y exclusiones

Excluidos de la inspección rutinaria (dependencias de terceros, generados y artefactos de ejecución):
- `vendor/` (dependencias de Composer)
- `node_modules/` (dependencias de npm)
- `public/build/`, `public/audio/` y archivos de ejecución en `storage/`

Conteo de archivos fuente inspeccionados:

| Directorio | UBA (`Turnerouba`) | Fisiatría (`Turnerofisiatria`) |
|---|---|---|
| `app/` | 40 archivos | 43 archivos |
| `config/` | 11 archivos | 11 archivos |
| `database/` | 37 archivos | 38 archivos |
| `documentation/` | 5 archivos | 6 archivos |
| `public/` | 177 archivos | 177 archivos |
| `resources/` | 36 archivos | 37 archivos |
| `routes/` | 2 archivos | 2 archivos |
| `scripts/` | 1 archivo | 1 archivo |
| `tests/` | 4 archivos | 4 archivos |

---

## 4. Comparación estructural de archivos (verificación inicial por hash)

Una comparación SHA-256 sobre `app/`, `routes/`, `resources/`, `database/migrations/`, `config/`, `tests/` y `documentation/` muestra una alta coincidencia estructural con divergencias específicas:

- **Solo en UBA (1 archivo):**
  - `database/migrations/2026_02_02_071057_add_fecha_finalizacion_to_turnos_table.php`
- **Solo en Fisiatría (7 archivos):**
  - `app/Http/Controllers/GmailController.php`
  - `app/Models/GmailConnection.php`
  - `app/Services/GmailService.php`
  - `resources/views/asesor/canal-no-presencial.blade.php`
  - `database/migrations/2026_12_10_000001_create_gmail_connections_table.php`
  - `database/migrations/2026_12_10_000002_add_gmail_fields_to_canal_no_presencial_tables.php`
  - `documentation/Guia_Completa_Flujos_Roles_y_Funcionalidades.md`
- **Modificados entre UBA y Fisiatría (17 archivos):**
  - Controladores: `AdminController.php`, `AsesorController.php`, `ReportesController.php`
  - Modelos: `CanalNoPresencialHistorial.php`, `Turno.php`, `User.php`
  - Rutas: `routes/web.php`
  - Vistas: `admin/dashboard.blade.php`, `admin/reportes.blade.php`, `admin/turnos.blade.php`, `admin/reportes/pdf.blade.php`, `asesor/llamar-turnos.blade.php`, `turnos/ticket.blade.php`, `tv/display.blade.php`
  - Migraciones y configuración: `2025_06_20_192459_create_tv_configs_table.php`, `config/database.php`, `config/services.php`
