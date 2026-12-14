# Referencia de código fuente: Fisiatría

- **Repositorio original:** `C:/Users/jesalazar/Desktop/Projects HUV/Turnerofisiatria` (commit auditado `0d81d1a`).
- **Mecanismo de acceso (ADR-11):** referencia externa de solo lectura. Se consulta en su ubicación original; no se clona, copia ni enlaza dentro de `turnerorx`.
- **Reglas:**
  - No se modifica el repositorio original.
  - No se copian `.env`, `cookies.txt`, exportaciones `.sql` ni datos reales. La migración (F5-04) usa una muestra anonimizada.
  - El código se usa como especificación: cada regla se reimplementa en su módulo con pruebas, citando archivo y línea de origen.
