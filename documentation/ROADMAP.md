# Roadmap de Implementación — TURNERORX

Estados: `pendiente`, `en progreso`, `bloqueada`, `en revisión`, `completada`. Prioridad: P0 núcleo del piloto, P1 paridad funcional, P2 complementario. La prioridad indica importancia; el orden lo marcan las dependencias.
Una tarea `pendiente` solo puede iniciarse cuando todas sus dependencias están `completada`.

## Definición de terminado (aplica a todas las tareas)

Criterios de aceptación cumplidos; pruebas nuevas y anteriores en verde; `composer check` limpio (desde F0-06); archivos modificados y resultado anotados en la tarea; aprobación del responsable.

## Decisiones de arquitectura (F0-02)

| ID | Propuesta | Estado |
|---|---|---|
| P-01 | Laravel 13, PHP 8.3 o superior (preferible 8.4), Inertia 3 | Aprobada (pendiente confirmar PHP 8.3+ en cPanel antes de F6-04; ver ADR-09) |
| P-02 | Secuencia por servicio y día; número y código inmutables; unicidad por servicio de origen + `orden_cola` | Aprobada |
| P-03 | Concurrencia probada en MySQL/MariaDB; SQLite solo para pruebas rápidas | Aprobada |
| P-04 | Matriz de dependencias entre módulos y contrato de disponibilidad del asesor | Aprobada |
| P-05 | Inertia para navegación y CRUD; JSON para kiosko, estación y pantallas públicas | Aprobada |
| P-06 | Eventos de llamado con id incremental | Aprobada |
| P-07 | Simplificaciones: sin `packages/`, sin puerto de broadcasting anticipado, límites de líneas orientativos | Aprobada |
| P-08 | HTTPS por sede, o excepción explícita para red local (`SameSite=Lax`, `Secure` por `.env`) | Aprobada |

## Backlog ordenado

| # | ID | Tarea | Prioridad | Depende de | Estado |
|---|---|---|---|---|---|
| 1 | F0-01 | Verificar entorno y servidores destino | P0 | — | completada |
| 2 | F0-02 | Aprobar arquitectura y registrar decisiones | P0 | F0-01 | completada |
| 3 | F0-03 | Especificar reglas de cola y estados | P0 | — | completada |
| 4 | F0-04 | Especificar reglas de sesión, cajas, no presencial y administración | P0 | — | completada |
| 5 | F0-05 | Inicializar repositorio y proyecto Laravel | P0 | F0-02 | completada |
| 6 | F0-06 | Configurar calidad de código | P0 | F0-05 | completada |
| 7 | F0-07 | Crear estructura modular y prueba de dependencias | P0 | F0-06 | completada |
| 8 | F1-01 | Configuración por sede y feature flags | P0 | F0-07 | completada |
| 9 | F1-02 | Preparar base de datos y entorno de pruebas | P0 | F0-07 | completada |
| 10 | F1-03 | Manejo de errores y contrato JSON | P0 | F0-07 | completada |
| 11 | F1-04 | Línea base de CSRF y cookies | P0 | F0-07 | completada |
| 12 | F1-05 | Modelo de usuarios y roles | P0 | F1-01, F1-02 | completada |
| 13 | F1-06 | Login y logout | P0 | F1-03, F1-04, F1-05 | completada |
| 14 | F1-07 | Sesión única por usuario | P0 | F1-06, F0-04 | completada |
| 15 | F1-08 | Autorización por rol | P0 | F1-06 | completada |
| 16 | F2-01 | Inicializar Inertia, Vue, TypeScript y Tailwind | P0 | F0-07 | completada |
| 17 | F2-02 | Layouts y navegación por rol | P0 | F2-01, F1-08 | completada |
| 18 | F2-03 | Pantalla de login | P0 | F2-01, F1-06 | completada |
| 19 | F2-04 | Cliente HTTP y tipos de contrato | P0 | F2-01, F1-03 | completada |
| 20 | F2-05 | Composable `usePolling` | P0 | F2-04 | completada |
| 21 | F3-01 | Componentes base | P0 | F2-02 | completada |
| 22 | F3-02 | Exponer feature flags al frontend | P1 | F1-01, F2-01 | completada |
| 23 | F4-C01 | CRUD de servicios y subservicios | P0 | F1-08, F3-01 | completada |
| 24 | F4-C02 | CRUD de usuarios | P0 | F1-07, F3-01 | completada |
| 25 | F4-C03 | CRUD de cajas | P0 | F1-08, F3-01 | completada |
| 26 | F4-C04 | Selección, ocupación y liberación de caja | P0 | F4-C03, F1-07, F0-04 | completada |
| 27 | F4-C05 | Asignación de servicios a asesores | P0 | F4-C01, F4-C02 | completada |
| 28 | F4-Q01 | Esquema de turnos e historial | P0 | F4-C01, F4-C03, F4-C05, F0-03 | completada |
| 29 | F4-Q02 | Numeración diaria atómica | P0 | F4-Q01, F1-02 | completada |
| 30 | F4-Q03 | Emisión de turnos en kiosko | P0 | F4-Q02, F2-04, F3-01 | completada |
| 31 | F4-Q04 | Ticket térmico y QR | P0 | F4-Q03 | completada |
| 32 | F4-Q05 | `PriorityScheduler` puro | P0 | F0-03 | completada |
| 33 | F4-Q06 | Llamar siguiente por servicio (backend y pantalla del asesor) | P0 | F4-Q03, F4-Q05, F4-C04, F4-C05 | completada |
| 34 | F4-Q07 | Atender, aplazar y volver a llamar (backend y pantalla del asesor) | P0 | F4-Q06 | completada |
| 35 | F4-Q08 | Llamar turno específico | P1 | F4-Q07 | completada |
| 36 | F4-Q09 | Cola general y vista previa (flag) | P1 | F4-Q07, F3-02 | completada |
| 37 | F4-Q10 | Rellamar turno (flag) | P2 | F4-Q07, F3-02 | completada |
| 38 | F4-Q11 | Transferir turno (flag) | P1 | F4-Q07, F3-02 | completada |
| 39 | F4-Q12 | Historial y estadísticas del asesor | P2 | F4-Q07 | en revisión |
| 40 | F4-V01 | Secuencia de audios y validación de activos | P0 | F4-Q06 | completada |
| 41 | F4-D01 | Endpoint público de estado para TV | P0 | F4-Q06, F4-V01, F1-03 | completada |
| 42 | F4-D02 | Pantalla TV | P0 | F4-D01, F2-05 | completada |
| 43 | F4-V02 | Composable `useAudioQueue` | P0 | F4-D02, F4-V01 | completada |
| 44 | F4-V03 | Panel de administración de voz | P2 | F4-V01, F1-08, F3-01 | en revisión |
| 45 | F4-D03 | Configuración del ticker TV | P1 | F4-D02, F1-08 | completada |
| 46 | F4-D04 | Gestión de multimedia | P1 | F4-D03 | completada |
| 47 | F4-D05 | Seguimiento móvil por QR | P1 | F4-D01, F4-Q04, F2-05 | completada |
| 48 | F4-N01 | Sesiones no presenciales manuales | P1 | F4-Q07, F0-04 | completada |
| 49 | F4-N02 | Conexión OAuth de Gmail (flag) | P2 | F4-N01, F1-08 | completada |
| 50 | F4-N03 | Bandeja de correo del asesor (flag) | P2 | F4-N02 | completada |
| 51 | F4-R01 | Consultas de métricas | P1 | F4-Q07, F4-N01 | completada |
| 52 | F4-R02 | Dashboard en vivo e histórico | P1 | F4-R01, F2-05, F3-01 | en revisión |
| 53 | F4-R03 | Exportación PDF | P2 | F4-R01 | en revisión |
| 54 | F4-R04 | Exportación Excel | P2 | F4-R01 | en revisión |
| 55 | F4-A01 | Gestión de sesiones activas | P1 | F1-07, F4-C04, F4-C02 | en revisión |
| 56 | F4-A02 | Turnos del día y reinicio de emergencia | P1 | F4-Q07, F0-04 | en revisión |
| 57 | F4-A03 | Soporte persistido en base de datos | P2 | F1-08, F3-01 | en revisión |
| 58 | F5-01 | Flujo extremo a extremo presencial | P0 | F4-Q07, F4-Q04, F4-V02, F2-03 | completada |
| 59 | F5-02 | Flujo extremo a extremo no presencial | P1 | F4-N01, F4-R01 | en revisión |
| 60 | F5-03 | Matriz de configuración por sede | P0 | F5-01, F4-Q09, F4-Q10, F4-Q11, F4-N03 | en revisión |
| 61 | F5-04 | Migración de datos heredados | P1 | F4-Q01, F4-C05, F4-N01 | en revisión |
| 62 | F6-01 | Rendimiento y concurrencia | P0 | F5-01 | en revisión |
| 63 | F6-02 | Revisión de seguridad | P0 | F5-03 | pendiente |
| 64 | F6-03 | Regresión y estabilidad 24/7 | P0 | F5-02, F5-03, F6-01 | pendiente |
| 65 | F6-04 | Despliegue y reversión por sede | P0 | F6-02, F6-03 | pendiente |
| 66 | F6-05 | Piloto en una sede | P0 | F6-04 | pendiente |
| 67 | F4-N04 | Tiempos del correo: espera en la bandeja, atención y llegada a atendido | P1 | F4-N03, F4-R01 | en revisión |
| 68 | F4-R05 | Gráficos del reporte en el PDF | P2 | F4-R03 | en revisión |
| 69 | F4-A04 | Borrado lógico y Papelera: quién y cuándo eliminó, y restaurar | P1 | F4-C01, F4-C02, F4-A02 | en revisión |
| 70 | F5-05 | Instalación limpia: `turnero:instalar` deja solo el administrador inicial | P2 | F0-04 | en revisión |

Estado, prioridad y dependencias de cada tarea se mantienen solo en la tabla del backlog.
