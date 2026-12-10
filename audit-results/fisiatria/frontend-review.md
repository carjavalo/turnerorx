# Revisión de Frontend — Fisiatría (`Turnerofisiatria`)

**Repositorio:** `c:\Users\jesalazar\Desktop\Projects HUV\Turnerofisiatria`  
**Base de evidencia:** Inspección estática de `resources/js/app.js`, `resources/js/bootstrap.js` y vistas Blade en `resources/views/`.

---

## 1. Bootstrap, compilación y arquitectura de estado

- Idéntico stack Vite 6 + Tailwind CSS v4 + Alpine.js + Axios y arquitectura de polling con `window.Echo` simulado (`resources/js/bootstrap.js`) que UBA.
- Todas las vistas siguen siendo plantillas Blade renderizadas en servidor con bloques `<style>` y `<script>` en línea.

---

## 2. Pantallas clave y divergencias frente a UBA

| Vista | Líneas | Diferencias frente a UBA |
|---|---|---|
| `resources/views/asesor/llamar-turnos.blade.php` | 1,909 | Agrega polling a `asesor.cola-turnos` (listado de cola pendiente), `llamar-siguiente-general` ("Llamar siguiente general") y enlaces/controles para `canal-no-presencial`. Elimina flujos de UI de `rellamar-turno` y `transferir-turno`. |
| `resources/views/asesor/canal-no-presencial.blade.php` | 490 | **Vista nueva (solo Fisiatría):** Bandeja Gmail en vista dividida (`listarCorreosGmail`, `verCorreoGmail`, `descargarAdjuntoGmail`) integrada con el temporizador de canal no presencial (`iniciarCanalNoPresencial`, `finalizarCanalNoPresencial`) y respaldo manual cuando Gmail está desconectado. |
| `resources/views/admin/dashboard.blade.php` | Modificada | Agrega tarjeta de estado de conexión OAuth de Gmail y acciones para conectar/desconectar (`admin.gmail.connect`, `admin.gmail.disconnect`). |
| `resources/views/admin/reportes.blade.php` y `admin/reportes/pdf.blade.php` | Modificadas | Extendidas para mostrar metadatos de remitente/asunto Gmail en reportes de canal no presencial. |
| `resources/views/tv/display.blade.php` | Modificada | Diferencias menores frente a UBA; mantiene la misma arquitectura de polling + Web Audio de más de 3,000 líneas. |
| `resources/views/turnos/ticket.blade.php` | Modificada | Diferencias menores en estilos de impresión frente a UBA (UBA tiene el commit más reciente `7382e6e` para EPSON TM-T20III). |

---

## 3. Observaciones de calidad en Frontend

- Comparte el mismo patrón monolítico de Blade + JS en línea que UBA, aunque la nueva vista `asesor/canal-no-presencial.blade.php` (490 líneas) está más enfocada y autocontenida para el flujo de bandeja Gmail.
- Los intervalos de polling en `asesor/llamar-turnos.blade.php` (`servicios-estadisticas`, `cola-turnos`, `turnos-aplazados`, `verificar-turno-en-proceso`) y `tv/display.blade.php` generan carga HTTP continua proporcional a los clientes conectados.
