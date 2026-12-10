# Flujos Funcionales y de Integración — UBA (`Turnerouba`)

**Base de evidencia:** Trazado estático entre vistas Blade, `routes/web.php`, controladores, modelos y `TurneroBroadcaster`.

---

## Flujo 1: Generación de turno en Kiosko (`Atril` -> `Turno` -> `Ticket`)

```mermaid
sequenceDiagram
    participant U as Paciente (Kiosko)
    participant V as turnos/menu.blade.php
    participant C as TurnoController
    participant M as Turno / Servicio
    participant H as TurnoHistorial

    U->>V: Selecciona servicio / subservicio
    V->>C: POST /turnos/seleccionar (servicio_id, subservicio_id)
    C->>M: Servicio::find()
    alt requiere_priorizacion == true
        C-->>V: JSON { requiere_priorizacion: true }
        V->>U: Muestra modal de prioridad (Normal / Prioritario)
        U->>V: Selecciona prioridad
        V->>C: POST /turnos/crear-con-prioridad (servicio_id, prioridad)
        C->>M: Turno::tipoAPrioridad() -> Turno::crear()
    else requiere_priorizacion == false
        C->>M: Turno::crear(id, 3)
    end
    M->>H: Evento Eloquent created -> TurnoHistorial::crearDesdeturno('creacion')
    C-->>V: JSON { turno, redirect_url }
    V->>U: Redirige a GET /turnos/ticket/{turno}
```

1. **Acción del usuario:** El paciente toca un servicio o subservicio en `/turnos/menu`.
2. **Manejador frontend:** `resources/views/turnos/menu.blade.php:267,307,365` envía `fetch()` POST a `turnos.seleccionar`.
3. **Contrato de petición:** `{ servicio_id, subservicio_id }`.
4. **Ruta/controlador backend:** `POST /turnos/seleccionar` -> `TurnoController::seleccionarServicio()` (`TurnoController.php:64-130`).
5. **Lógica de negocio:** Verifica `Servicio::requiere_priorizacion`. Si es verdadero, retorna indicador para mostrar selector; el frontend envía luego `{ servicio_id, prioridad }` a `POST /turnos/crear-con-prioridad` (`TurnoController::crearTurnoConPrioridad()`, líneas 135-180).
6. **Persistencia:** `Turno::crear()` (`Turno.php:318-341`) calcula `siguienteNumero()` (`max(numero) + 1` del día) e inserta `Turno` (`estado = 'pendiente'`). El hook `created` registra respaldo en `turno_historial`.
7. **Respuesta:** JSON con resumen de `turno` y `redirect_url` hacia `turnos.ticket`.
8. **Actualización UI:** El navegador navega a `resources/views/turnos/ticket.blade.php` para impresión térmica y código QR (`/movil?turno={id}`).

---

## Flujo 2: Asesor llama siguiente turno y TV lo anuncia

```mermaid
sequenceDiagram
    participant A as Asesor (llamar-turnos)
    participant AC as AsesorController
    participant T as Turno / Caja
    participant B as TurneroBroadcaster
    participant TV as tv/display.blade.php
    participant TVC as TvConfigController

    A->>AC: POST /asesor/llamar-siguiente-turno (servicio_id)
    AC->>T: Verifica que el asesor no tenga turno 'llamado'
    AC->>AC: buscarTurnoConPesoProporcional(serviciosIds)
    AC->>T: Turno::marcarComoLlamado(cajaId, userId)
    AC->>B: TurneroBroadcaster::notificarTurnoLlamado($turno)
    AC-->>A: JSON { success: true, turno }
    loop Polling
        TV->>TVC: GET /api/turnos-llamados
        TVC-->>TV: Top 5 del día 'llamado'/'atendido' (ocultar_turno=false)
        TV->>TV: Detecta nuevo 'llamado' -> colaAudio.push() -> AudioContext reproduce secuencia MP3
    end
```

1. **Acción del usuario:** El asesor pulsa "Llamar siguiente" en un servicio asignado.
2. **Manejador frontend:** `resources/views/asesor/llamar-turnos.blade.php:789` envía `{ servicio_id }` a `asesor.llamar-siguiente-turno`.
3. **Ruta/controlador backend:** `AsesorController::llamarSiguienteTurno()` (`AsesorController.php:324-431`).
4. **Lógica de negocio:** Valida rol de asesor, `caja_seleccionada` activa, no estar en `canalNoPresencial`, ausencia de turno `llamado` en curso, asignación del servicio y `!ocultar_turno`. Ejecuta `buscarTurnoConPesoProporcional()` (líneas 446-519).
5. **Persistencia:** `responderConTurno()` -> `Turno::marcarComoLlamado()` actualiza `estado = 'llamado'`, `fecha_llamado = now()`, `caja_id`, `asesor_id` (dispara `actualizacion` en `TurnoHistorial`).
6. **Broadcast y Polling:** `TurneroBroadcaster::notificarTurnoLlamado()` dispara Pusher (solo backend; `window.Echo` en frontend está simulado). `tv/display.blade.php` consulta `GET /api/turnos-llamados` (`TvConfigController::getTurnosLlamados()`, líneas 431-464) y reproduce clips `/audio/turnero/...mp3` vía `AudioContext`.

---

## Flujo 3: Transferencia de turno por asesor (específico de UBA)

1. **Acción del usuario:** El asesor selecciona un turno `llamado` o `atendido`, elige servicio destino y posición (`primero` o `ultimo`).
2. **Manejador frontend:** `resources/views/asesor/llamar-turnos.blade.php:1591` envía `{ codigo_completo, servicio_destino_id, posicion }` a `/asesor/transferir-turno`.
3. **Backend:** `AsesorController::transferirTurno()` (`AsesorController.php:995-1158`) valida propiedad (`asesor_id == $user->id`), servicio destino activo y reubica el turno en la cola destino.
