# Sistema visual de TURNERORX

Estado: Aprobado (F2-01). Maquetas de referencia: lienzo "TURNERORX — dirección visual" en Claude (sistema visual, estación del asesor, TV y kiosko). Referencia viva en código: ruta `/_estilo`, que solo existe en local y pruebas.

## 1. Principios

1. **Una tarea por pantalla.** El kiosko hace una sola pregunta por paso. En el asesor, el turno actual se ve antes que todo lo demás.
2. **El naranja significa "ahora".** Se usa solo para el turno que se está llamando y para la prioridad, nunca como decoración.
3. **Legible a 6 metros.** El contraste es AA o mejor en todas las pantallas. Los números son tabulares para que no "bailen" al cambiar.
4. **Para usuarios novatos.** El kiosko usa una sola columna, textos cortos y un "Volver" que dice a dónde lleva.

## 2. Tokens (`resources/css/app.css`, `@theme`)

| Token Tailwind | Valor | Uso |
|---|---|---|
| `huv` | `#064B9E` | Marca, acciones principales, turno en pantalla |
| `huv-oscuro` | `#053A7A` | Hover y enlaces |
| `huv-suave` | `#E6EEF8` | Estado "en atención" |
| `noche` | `#04305F` | Fondo de la TV |
| `naranja` | `#FF750F` | Llamado y prioridad (fondo; texto encima en `#1B0D02`) |
| `naranja-texto` | `#B54708` | Texto naranja sobre fondo claro, errores de campo |
| `naranja-suave` / `naranja-tinta` | `#FFF1E6` / `#8A3505` | Insignia "Llamado" |
| `tinta` | `#0F1B2D` | Texto |
| `tenue` | `#4A5568` | Texto secundario (AA sobre blanco y `fondo`) |
| `fondo` / `borde` | `#F5F7FA` / `#D5DCE6` | Superficies y bordes |
| `exito` / `exito-suave` | `#17603A` / `#E7F4EC` | "Atendido" |
| `pausa` / `pausa-suave` | `#3D4757` / `#ECEFF3` | "Aplazado" |

Cada estado se distingue también por un símbolo (● ◐ ✓ ‖), no solo por el color.

## 3. Tipografía

- **Atkinson Hyperlegible** (`font-display`): números de turno, destinos y títulos. Está diseñada para baja visión; su cero tachado (Ø) evita confundirlo con la O.
- **Inter Variable** (`font-sans`): el resto de la interfaz.
- Las fuentes se sirven desde el propio servidor (`@fontsource`), sin CDN, para que la TV y el kiosko funcionen sin internet.

| Elemento | Tamaño |
|---|---|
| Turno en TV | 160–220 px |
| Destino en TV | 48–72 px |
| Botón del kiosko | 44–64 px |
| Interfaz del asesor y la administración | 15 px |

## 4. Tamaños táctiles

- **Asesor:** 48 px o más (acción principal: 64 px).
- **Kiosko:** botones de 156 px o más, a lo ancho y en una sola columna.

## 5. Movimiento

Sigue la skill `emil-design-eng` de Emil Kowalski.

- Solo se animan `transform` y `opacity`. Nunca `transition: all`.
- Curva de salida: `--ease-salida` = `cubic-bezier(0.23, 1, 0.32, 1)`. Nunca `ease-in` en la interfaz.
- Al pulsar, la utilidad `pulsable` hunde el elemento a `scale(0.97)` en 160 ms.
- Al entrar, `animate-entra` (filas de la cola, 220 ms) y `animate-aparece` (turno actual, 260 ms, desde `scale(0.96)`). Nunca desde `scale(0)`.
- El resaltado al pasar el cursor solo aplica con `@media (hover: hover) and (pointer: fine)`.
- Con `prefers-reduced-motion`, las animaciones se reducen al mínimo.

## 5.1 Superficies y jerarquía (revisión estética con las skills de Emil Kowalski)

Skills instaladas en `.claude/skills/` (repositorio `emilkowalski/skills`, licencia MIT). Reglas aplicadas:

- **Contorno por sombra, no por borde.** Tarjetas, tablas y cifras usan la utilidad `superficie` (`--shadow-superficie`: anillo de 1 px al 6 % y dos sombras suaves). Los campos de formulario conservan su borde.
- **El azul fuerte se reserva.** Menú lateral y barra del asesor son blancos; el azul HUV queda para la marca, el elemento activo (`huv-suave` con texto `huv`), la cifra destacada y el turno en curso.
- **Las cifras no se salen de su tarjeta.** `Cifra` muestra los números grandes y las palabras («min», «s», «de») pequeñas.
- **Títulos** `h1`/`h2` con tracking `-0.02em`.
- **Transiciones con propiedades explícitas.** Sin `transition-all` con retardo en los campos; foco en 150 ms con `--ease-salida`.
- **Etiquetas de botón en una línea** (`whitespace-nowrap`).

## 6. Superficies especiales

- **Panel hundido de la TV:** panel `#DFE6EF` con `shadow-hundido`, dos sombras interiores en azul HUV que lo hacen ver hundido desde arriba sobre el azul noche. Adaptado de Uiverse.io/adamgiebl (serious-penguin-95, MIT). Elegido entre cuatro acabados comparados en `/_estilo`.
- **Campo de texto** (`components/CampoTexto.vue`): tiene etiqueta flotante y barra lateral. Se adaptó de Uiverse.io (Mubashir222, licencia MIT, crédito en el archivo) y le agrega `v-model`, mensaje de error y atributos aria.

## 7. Pantallas

| Pantalla | Disposición |
|---|---|
| Kiosko (1080×1920) | Encabezado, barra de 3 pasos, una sola columna de botones, "Volver" a lo ancho |
| TV (1920×1080) | Turnos en el 40 % izquierdo (llamado en el panel hundido, últimos llamados debajo), fotos y videos en el 60 % derecho, barra de avisos |
| Papelera (admin) | Una pestaña por tipo (usuarios, servicios, cajas, Pantalla TV, turnos) con su cuenta; tabla con qué, cuándo y quién lo eliminó, y «Restaurar» por fila. Los turnos de otros días dicen «Solo consulta» |
| Asesor | Como en Fisiatría: a la izquierda **sus servicios** en una tabla sencilla (servicio, en espera, «Llamar siguiente» por fila; prioritarios y aplazados como etiquetas; llamar por código arriba). Cada servicio se **despliega** para ver los turnos exactos que esperan (prioritarios arriba, minutos de espera, «Llamar» uno en particular) y los aplazados; a la derecha un **panel azul fijo** con el turno en grande, cronómetro, Atendido / Aplazar / Anunciar otra vez / Transferir y, abajo, la caja (atendidos hoy, en espera, Cambiar y Liberar caja). Sin turno, el panel dice qué hacer y, si hay una sola forma de llamar (un servicio o la cola general), trae el «Llamar siguiente». En escritorio la estación ocupa todo el alto de la pantalla y la lista se desplaza por dentro. En celular el panel va primero |

## 8. Layouts y navegación (F2-02, F2-03)

- **`AdminLayout`:** menú lateral azul HUV (degradado leve). En escritorio mide 272 px: entradas agrupadas (Hoy, Configuración, Canales, Análisis, Ayuda) con nombre y una ayuda corta, el activo en blanco, y el usuario (iniciales) abajo. Se pliega a un riel de iconos de 80 px que muestra el nombre al pasar el puntero; la preferencia se guarda en `localStorage`. En celular, una barra azul abre el menú como cajón desde la izquierda (transform, `--ease-cajon`), que se cierra con Esc, con el fondo o al navegar. Grupo y ayuda los da el servidor en cada entrada (`grupo`, `descripcion`).
- **`AsesorLayout`:** barra superior azul HUV y compacta, con la navegación como control segmentado (la sección actual en blanco), para dejar la pantalla al turno y a la cola.
- **Menú por rol:** lo arma el servidor (`App\Http\Navigation\NavegacionPorRol`). Un módulo nuevo agrega su entrada ahí, y la entrada aparece cuando su ruta existe, así que el menú nunca muestra enlaces rotos.
- **Datos compartidos con todas las páginas:** `sede`, `auth.usuario` (sin datos sensibles), `navegacion` y `aviso` (por ejemplo, "Su sesión expiró por inactividad").
- **Login:** panel de marca a la izquierda (se oculta en celular) y formulario con `CampoTexto`. Tiene botón para mostrar la contraseña, estado "Ingresando…" y avisos para sesión vencida y para cuenta abierta en otro equipo (`session_active`).
- **Errores:** 403, 404, 429 y 500 (este último solo sin depuración) se muestran con la página `Error`. Un 419 en un formulario Inertia vuelve al formulario con aviso. Sin base de datos se usa la vista estática `errors.database`.
- **Accesibilidad:** cada layout tiene un enlace "Saltar al contenido", marca la página actual con `aria-current` y usa objetivos táctiles de 44 px o más.

## 9. Componentes base (F3-01)

Están en `resources/js/components/` y se ven funcionando en `/_estilo`.

| Componente | Para qué |
|---|---|
| `Boton` | Variantes `primario`, `secundario`, `exito`, `suave`, `fantasma` y `peligro`; tamaños `sm` (36 px, acciones en tablas de administración), `md` (48 px), `lg` (64 px), `xl` (120 px) y `kiosko` (156 px, texto de 44 px). Con `cargando` se deshabilita y marca `aria-busy`. Por defecto es `type="button"`, para no enviar formularios por accidente. Es el **estilo estándar**: en relieve (3D, con canto y sombra que se levanta al pasar el puntero y se hunde al pulsar; adaptado de Uiverse/cssbuttons-io evil-monkey-41, MIT). Al pasar el puntero la cara se oscurece un poco (no se aclara). `fantasma` es una acción de texto y va siempre plano; `:relieve="false"` deja plano cualquier otro en casos puntuales. Con `href` es un enlace de Inertia con el mismo aspecto. |
| `CampoTexto` | Campo con etiqueta flotante, error y opción de mostrar la contraseña. |
| `CampoArea` | Texto largo con el mismo aspecto que `CampoTexto` (barra lateral, etiqueta arriba, ayuda y error). Todo `<textarea>` de formulario usa este componente. |
| `FiltroMultiple` | Desplegable para filtrar por varias opciones (servicios, asesores): resumen de lo elegido, buscador y casillas. |
| `EstadoTurno` | Insignia de estado: en espera, llamado, en atención, atendido, aplazado, transferido y prioritario. Lleva símbolo además de color. |
| `Tarjeta` | Panel blanco con título, detalle y espacio para acciones. |
| `Tabla` | Marco con encabezado (título y slot `acciones`), cuerpo y slot `pie` para totales o paginación. Admite `cargando` (filas de relleno y `aria-busy`), estado vacío con insignia, slot `fila-acciones` (última columna), slots `celda-<clave>`, `caption` y encabezados con `scope`. El fondo de la fila al pasar el mouse solo aplica con puntero fino. |
| `EstadoVacio` | Insignia con icono (tonos `huv`, `exito` y `pausa`, y versión `compacto`), un texto que dice qué pasa y un slot para la acción. |
| `PanelLlamado` | Tarjeta del turno llamado de la TV con el acabado hundido (ver §6). Con `tv` usa el tamaño de la pantalla de 1920×1080 (código de 150 px, en la columna de turnos, que ocupa el 40 %; fotos y videos ocupan el 60 %). |
| `Modal` | Ancho `md` (confirmaciones) o `lg` (formularios). Usa el `<dialog>` nativo: atrapa el foco, cierra con Esc o con clic en el fondo, entra en 220 ms y sale en 140 ms. Ver «Cambios sin guardar» abajo. |
| `Notificaciones` + `useNotificaciones()` | Avisos breves en la esquina (máximo 3); los de éxito e info duran 4 s y los de error 6 s. Se anuncian con `aria-live`, y los errores con `role="alert"`. Ya están incluidos en los dos layouts y muestran los avisos de `Inertia::flash('exito' | 'error')`. |
| `Aviso`, `Icono` | Aviso en línea e iconos de trazo. |
| `CampoSelect` | `<select>` nativo con el mismo aspecto que `CampoTexto`. En `CampoTexto` y `CampoSelect`, `class` va al contenedor (para el ancho y la grilla) y los demás atributos van al control. |
| `Interruptor` | Interruptor sí/no (`role="switch"`) con etiqueta y detalle. |
| `Casilla` | Casilla de verificación grande (toda la fila es clicable) con etiqueta y detalle; `parcial` la muestra a medias (un grupo con solo algunos subservicios elegidos). |
| `ConfirmarEliminacion` + `useEliminar()` | Diálogo que confirma una eliminación y envía el DELETE; si una regla lo impide, muestra el motivo como notificación. Dice que lo eliminado queda en la Papelera (ADR-13). |

**Cambios sin guardar (regla para todo formulario).** Si el usuario escribió algo y trata de salir sin guardar, se le pregunta si quiere guardar, descartar o seguir editando:

- **En un modal:** se pasa `:sucio="form.isDirty"` y `formulario="<id del form>"` (o `:guardar` si no hay `<form>`), y el botón Cancelar usa el `cerrar` del slot (`<template #acciones="{ cerrar }">`). La X, Esc, el clic en el fondo y Cancelar preguntan; cerrar desde el código tras guardar no pregunta. Para que `isDirty` funcione, el formulario se abre con `form.defaults(...)` y `form.reset()`.
- **En una pantalla:** `useCambiosSinGuardar(sucio)` más `<ConfirmarSalida>`. Detiene la navegación GET de Inertia mientras haya cambios.
- **En los dos casos,** recargar o cerrar la pestaña lo avisa el navegador.

**Gráficos** (`components/graficos/`): `Linea` (en el tiempo; una serie con área y pico marcado, o varias con leyenda), `Dona` (parte de un todo, con cifra y porcentaje escritos), `BarrasVerticales`, `BarrasHorizontales` y `Cifra`. La paleta categórica está en `graficos/paleta.ts` y fue validada con la skill dataviz. El reporte en PDF trae los mismos gráficos (`Reporting/Exports/GraficosPdf.php`, misma paleta y orden): SVG sin texto puesto como imagen, con rótulos, cifras y leyendas en HTML, porque Dompdf no dibuja bien el texto dentro del SVG.

**Tiempos del correo (canal no presencial):** de cada correo se mide cuánto **esperó en la bandeja** (de la hora en que Gmail lo recibió a que un asesor lo tomó), la **atención** (de que lo tomó a que lo dio por atendido) y el total **de la llegada a atendido**. El asesor los ve en la actividad en curso y en su historial; el administrador, en los promedios del día y en la tabla; los reportes, en cifras y en la tabla **correo por correo** (`noPresencial/TablaCorreos.vue`: correo, quién lo atendió, recibido, atendido, atención y tiempo total, con buscador; los últimos 100 en la página, 200 en el PDF y todos en la hoja «Correos» del Excel).

El ticket con QR queda para F4-Q04, que define su contenido.

## 10. Banderas en el frontend (F3-02)

- **Datos compartidos:** `features` (transfer, recall, general_queue, gmail_inbox) y `polling` (segundos para tv, movil y asesor) llegan a todas las páginas.
- **En los componentes:** `useFeature('transfer')` decide qué se muestra. Solo oculta: cada ruta sigue protegida en el backend con `feature:`.
- **Coherencia:** una prueba verifica que el tipo `Feature` del frontend coincide con el enum de PHP.
