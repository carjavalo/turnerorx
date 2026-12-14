@php($d = fn (?int $s) => \App\Modules\Reporting\Exports\ReportePdf::duracion($s))
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<title>Reporte de turnos</title>
<style>
    @page { margin: 18mm 14mm 16mm; }
    body { font-family: 'DejaVu Sans', sans-serif; font-size: 9pt; color: #1d2939; }
    h1 { font-size: 17pt; color: #064b9e; margin: 0 0 2pt; }
    h2 { font-size: 11.5pt; color: #064b9e; margin: 16pt 0 6pt; border-bottom: 1.5pt solid #064b9e; padding-bottom: 3pt; }
    .meta { color: #475467; margin: 0 0 2pt; }
    table { width: 100%; border-collapse: collapse; }
    th { background: #064b9e; color: #fff; text-align: left; padding: 4pt 5pt; font-size: 8.5pt; }
    td { padding: 3.5pt 5pt; border-bottom: 0.5pt solid #d0d7e1; }
    tr:nth-child(even) td { background: #f4f7fb; }
    .num { text-align: right; }
    .cifras td { border: 0.75pt solid #d0d7e1; background: #fff; width: 16.6%; vertical-align: top; padding: 6pt; }
    .cifras .rotulo { font-size: 7.5pt; color: #475467; text-transform: uppercase; }
    .cifras .valor { font-size: 15pt; font-weight: bold; color: #064b9e; }
    .nota { color: #475467; font-size: 8pt; margin-top: 4pt; }
    .vacio { color: #475467; font-style: italic; }
    .bloque { page-break-inside: avoid; }
    .grafico { width: 100%; }
    .eje td { border: 0; background: none !important; padding: 2pt 0 0; text-align: center; font-size: 7.5pt; color: #475467; }
    .ejey { width: 22pt; font-size: 7.5pt; color: #475467; text-align: right; padding-right: 4pt; vertical-align: top; }
    .leyenda td { border: 0; background: none !important; padding: 2.5pt 4pt; font-size: 8.5pt; }
    .muestra { display: inline-block; width: 8pt; height: 8pt; border-radius: 2pt; }
    .lado td.celda { border: 0; background: none !important; vertical-align: top; padding: 0 10pt 0 0; }
    .subtitulo { font-size: 10pt; font-weight: bold; color: #1d2939; margin: 0 0 1pt; }
    .barra { height: 9pt; background: #1f6fd1; border-radius: 2pt; }
    footer { position: fixed; bottom: -10mm; left: 0; right: 0; font-size: 7.5pt; color: #667085; }
</style>
</head>
<body>
<footer>TURNERO · {{ $sede }} · Generado el {{ $generado->format('d/m/Y H:i') }}</footer>

<h1>Reporte de turnos · {{ $sede }}</h1>
<p class="meta">Del {{ $desde->format('d/m/Y') }} al {{ $hasta->format('d/m/Y') }}</p>
@foreach ($filtros as $rotulo => $valor)
    <p class="meta">{{ $rotulo }}: {{ $valor }}</p>
@endforeach

@php($r = $m['resumen'])
<table class="cifras" style="margin-top: 10pt;">
    <tr>
        <td><div class="rotulo">Turnos</div><div class="valor">{{ $r['total'] }}</div>{{ $r['prioritarios'] }} prioritarios</td>
        <td><div class="rotulo">Atendidos</div><div class="valor">{{ $r['atendidos'] }}</div>{{ $r['porcentaje_atendidos'] }}% del total</td>
        <td><div class="rotulo">Espera promedio</div><div class="valor">{{ $d($r['espera_promedio']) }}</div>min hasta el llamado</td>
        <td><div class="rotulo">Atención promedio</div><div class="valor">{{ $d($r['atencion_promedio']) }}</div>min por turno</td>
        <td><div class="rotulo">Transferidos</div><div class="valor">{{ $r['transferidos'] }}</div>{{ $r['cancelados'] }} cancelados</td>
        <td><div class="rotulo">Sin atender</div><div class="valor">{{ $r['en_espera'] }}</div>en espera o aplazados</td>
    </tr>
</table>

@php($g = $graficos)
<h2 style="margin-top: 10pt;">Gráficos</h2>
<div class="bloque">
    <p class="subtitulo">Turnos por día</p>
    <p class="nota" style="margin: 0 0 4pt;">
        @foreach ($g['dias']['series'] as [$nombre, $color])<span class="muestra" style="background: {{ $color }};"></span> {{ $nombre }}&nbsp;&nbsp;&nbsp;@endforeach
        · Máximo en un día: {{ $g['dias']['maximo'] }}
    </p>
    <table><tr>
        <td class="ejey" style="border: 0; background: none;">{{ $g['dias']['maximo'] }}</td>
        <td style="border: 0; background: none; padding: 0;">
            <img class="grafico" src="{{ $g['dias']['imagen'] }}" alt="">
            <table class="eje"><tr>@foreach ($g['dias']['rotulos'] as $rotulo)<td>{{ $rotulo }}</td>@endforeach</tr></table>
        </td>
    </tr></table>
</div>

<table class="lado bloque" style="margin-top: 10pt;"><tr>
@foreach ([['¿Qué pasó con los turnos?', $g['resultado']], ['Turnos por servicio', $g['servicios']]] as [$titulo, $dona])
    <td class="celda" style="width: 50%;">
        <p class="subtitulo">{{ $titulo }}</p>
        @if ($dona['total'] === 0)
            <p class="vacio">Sin turnos en este periodo.</p>
        @else
        <table><tr>
            <td style="width: 28%; border: 0; background: none; padding: 4pt 0;"><img src="{{ $dona['imagen'] }}" style="width: 100%;" alt=""></td>
            <td style="border: 0; background: none; vertical-align: middle; padding-left: 8pt;">
                <table class="leyenda">
                    @foreach ($dona['porciones'] as $p)
                        <tr><td style="width: 12pt;"><span class="muestra" style="background: {{ $p['color'] }};"></span></td><td>{{ $p['etiqueta'] }}</td><td class="num"><strong>{{ $p['valor'] }}</strong></td><td class="num" style="color: #475467;">{{ number_format($p['porcentaje'], 1, ',', '.') }}%</td></tr>
                    @endforeach
                    <tr><td></td><td style="color: #475467;">Total</td><td class="num"><strong>{{ $dona['total'] }}</strong></td><td></td></tr>
                </table>
            </td>
        </tr></table>
        @endif
    </td>
@endforeach
</tr></table>

<table class="lado bloque" style="margin-top: 10pt;"><tr>
    <td class="celda" style="width: 60%;">
        <p class="subtitulo">Horas pico</p>
        @if ($g['horas']['imagen'] === null)
            <p class="vacio">Sin turnos en este periodo.</p>
        @else
        <p class="nota" style="margin: 0 0 4pt;">La hora con más turnos fue de {{ $g['horas']['pico']['hora'] }}:00 a {{ $g['horas']['pico']['hora'] }}:59 ({{ $g['horas']['pico']['total'] }}).</p>
        <table><tr>
            <td class="ejey" style="border: 0; background: none;">{{ $g['horas']['maximo'] }}</td>
            <td style="border: 0; background: none; padding: 0;">
                <img class="grafico" src="{{ $g['horas']['imagen'] }}" alt="">
                <table class="eje"><tr>@foreach ($g['horas']['rotulos'] as $rotulo)<td>{{ $rotulo }}</td>@endforeach</tr></table>
            </td>
        </tr></table>
        @endif
    </td>
    <td class="celda" style="width: 40%; padding-right: 0;">
        <p class="subtitulo">Turnos por día de la semana</p>
        <p class="nota" style="margin: 0 0 4pt;">Suma de todo el periodo.</p>
        <img class="grafico" src="{{ $g['semana']['imagen'] }}" alt="">
        <table class="eje">
            <tr>@foreach ($g['semana']['valores'] as $v)<td><strong style="color: #1d2939;">{{ $v }}</strong></td>@endforeach</tr>
            <tr>@foreach ($g['semana']['rotulos'] as $rotulo)<td>{{ $rotulo }}</td>@endforeach</tr>
        </table>
    </td>
</tr></table>

<h2>Por servicio</h2>
@if (count($m['por_servicio']) === 0)
    <p class="vacio">Sin turnos en este periodo.</p>
@else
<table>
    <thead><tr><th>Servicio</th><th class="num">Turnos</th><th class="num">Atendidos</th><th class="num">Espera prom. (min)</th><th class="num">Atención prom. (min)</th></tr></thead>
    <tbody>
    @foreach ($m['por_servicio'] as $s)
        <tr><td>{{ $s['nombre'] }}</td><td class="num">{{ $s['total'] }}</td><td class="num">{{ $s['atendidos'] }}</td><td class="num">{{ $d($s['espera_promedio']) }}</td><td class="num">{{ $d($s['atencion_promedio']) }}</td></tr>
    @endforeach
    </tbody>
</table>
@endif

<h2>Por asesor</h2>
@if (count($m['por_asesor']) === 0)
    <p class="vacio">Ningún asesor atendió en este periodo.</p>
@else
<table>
    <thead><tr><th>Asesor</th><th class="num">Atendidos</th><th class="num">Aplazados</th><th class="num">Transferidos</th><th class="num">Atención prom. (min)</th><th class="num">Tiempo atendiendo</th></tr></thead>
    <tbody>
    @foreach ($m['por_asesor'] as $a)
        <tr><td>{{ $a['nombre'] }}</td><td class="num">{{ $a['atendidos'] }}</td><td class="num">{{ $a['aplazados'] }}</td><td class="num">{{ $a['transferidos'] }}</td><td class="num">{{ $d($a['atencion_promedio']) }}</td><td class="num">{{ $d($a['atencion_total']) }}</td></tr>
    @endforeach
    </tbody>
</table>
@endif

@php($np = $m['no_presencial'])
<div class="bloque">
<h2>Canal no presencial</h2>
<p class="meta">{{ $np['sesiones'] }} actividades · {{ $np['correos'] }} por correo · {{ $d($np['total_segundos']) }} fuera de la ventanilla</p>
@if ($np['correos'] > 0)
<table class="cifras" style="margin: 6pt 0 8pt;">
    <tr>
        <td style="width: 25%;"><div class="rotulo">Esperó en la bandeja</div><div class="valor">{{ $d($np['correo']['espera_promedio']) }}</div>promedio, de la llegada a que lo tomaron</td>
        <td style="width: 25%;"><div class="rotulo">Atención</div><div class="valor">{{ $d($np['correo']['atencion_promedio']) }}</div>promedio, desde que lo tomaron</td>
        <td style="width: 25%;"><div class="rotulo">Llegada a atendido</div><div class="valor">{{ $d($np['correo']['resolucion_promedio']) }}</div>promedio del tiempo total</td>
        <td style="width: 25%;"><div class="rotulo">El más largo</div><div class="valor">{{ $d($np['correo']['resolucion_maxima']) }}</div>de la llegada a atendido</td>
    </tr>
</table>
@endif
</div>
@if (count($np['por_asesor']) > 0)
@php($maxFuera = max(1, ...array_column($np['por_asesor'], 'total_segundos')))
<table>
    <thead><tr><th>Asesor</th><th class="num">Actividades</th><th class="num">Tiempo fuera</th><th style="width: 30%;"></th><th class="num">Correos</th><th class="num">Llegada a atendido (prom.)</th></tr></thead>
    <tbody>
    @foreach ($np['por_asesor'] as $a)
        <tr>
            <td>{{ $a['nombre'] }}</td><td class="num">{{ $a['sesiones'] }}</td><td class="num">{{ $d($a['total_segundos']) }}</td>
            <td><div class="barra" style="width: {{ max(1, round($a['total_segundos'] / $maxFuera * 100)) }}%;"></div></td>
            <td class="num">{{ $a['correos'] }}</td><td class="num">{{ $d($a['resolucion_promedio']) }}</td>
        </tr>
    @endforeach
    </tbody>
</table>
<p class="nota">Tiempos en minutos:segundos (horas:minutos:segundos si pasan de una hora). La llegada es la hora en que el correo entró a la bandeja de Gmail.</p>
@endif

@if (count($np['correos_detalle']) > 0)
@php($fh = fn ($f) => $f === null ? '—' : $f->format('d/m/Y H:i'))
<h3 class="subtitulo" style="margin-top: 10pt;">Correo por correo</h3>
<table>
    <thead><tr><th>Correo</th><th>Atendió</th><th>Recibido</th><th>Atendido</th><th class="num">Atención</th><th class="num">Esperó en la bandeja</th><th class="num">Tiempo total</th></tr></thead>
    <tbody>
    @foreach ($np['correos_detalle'] as $c)
        <tr>
            <td>{{ \Illuminate\Support\Str::limit($c['asunto'] !== '' ? $c['asunto'] : 'Sin asunto', 60) }}<br><span class="nota">{{ \Illuminate\Support\Str::limit($c['remitente'], 60) }}</span></td>
            <td>{{ $c['asesor'] }}</td>
            <td>{{ $fh($c['recibido']) }}</td>
            <td>{{ $fh($c['atendido']) }}</td>
            <td class="num">{{ $d($c['atencion']) }}</td>
            <td class="num">{{ $d($c['espera']) }}</td>
            <td class="num"><strong>{{ $d($c['resolucion']) }}</strong></td>
        </tr>
    @endforeach
    </tbody>
</table>
<p class="nota">El más reciente primero.@if ($np['correos'] > count($np['correos_detalle'])) Se muestran los últimos {{ count($np['correos_detalle']) }} de {{ $np['correos'] }}; el Excel trae todos.@endif Tiempo total: de la llegada a la bandeja a atendido.</p>
@endif

<div class="bloque">
<h2>Por día</h2>
@php($conTurnos = array_filter($m['por_dia'], fn ($dia) => $dia['total'] > 0))
@if (count($conTurnos) === 0)
    <p class="vacio">Sin turnos en este periodo.</p>
@else
<table>
    <thead><tr><th>Día</th><th class="num">Turnos</th><th class="num">Atendidos</th></tr></thead>
    <tbody>
    @foreach ($conTurnos as $dia)
        <tr><td>{{ \Illuminate\Support\Carbon::parse($dia['dia'])->locale('es')->isoFormat('ddd D [de] MMM YYYY') }}</td><td class="num">{{ $dia['total'] }}</td><td class="num">{{ $dia['atendidos'] }}</td></tr>
    @endforeach
    </tbody>
</table>
<p class="nota">Solo los días con turnos.</p>
@endif
</div>

<h2 style="page-break-before: always;">Turno por turno</h2>
@if (count($turnos) === 0)
    <p class="vacio">Sin turnos en este periodo.</p>
@else
<table>
    <thead><tr><th>Código</th><th>Servicio</th><th>Asesor</th><th>Caja</th><th>Estado</th><th>Sacado</th><th class="num">Espera</th><th class="num">Atención</th></tr></thead>
    <tbody>
    @foreach ($turnos as $t)
        <tr>
            <td>{{ $t['codigo'] }}@if ($t['prioritario']) ★@endif</td>
            <td>{{ $t['servicio'] }}@if ($t['origen']) <br><span class="nota">desde {{ $t['origen'] }}</span>@endif</td>
            <td>{{ $t['asesor'] }}</td>
            <td>{{ $t['caja'] }}</td>
            <td>{{ $t['estado'] }}</td>
            <td>{{ $t['sacado']->format('d/m/Y H:i') }}</td>
            <td class="num">{{ $d($t['espera']) }}</td>
            <td class="num">{{ $d($t['atencion']) }}</td>
        </tr>
    @endforeach
    </tbody>
</table>
<p class="nota">★ prioritario.@if (count($turnos) >= $maxDetalle) Se muestran los primeros {{ $maxDetalle }} turnos; el detalle completo está en el Excel.@endif</p>
@endif
</body>
</html>
