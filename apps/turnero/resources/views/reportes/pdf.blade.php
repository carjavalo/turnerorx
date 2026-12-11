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
    footer { position: fixed; bottom: -10mm; left: 0; right: 0; font-size: 7.5pt; color: #667085; }
</style>
</head>
<body>
<footer>TURNERORX · {{ $sede }} · Generado el {{ $generado->format('d/m/Y H:i') }}</footer>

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

<h2>Canal no presencial</h2>
<p class="meta">{{ $m['no_presencial']['sesiones'] }} actividades · {{ $m['no_presencial']['correos'] }} por correo · {{ $d($m['no_presencial']['total_segundos']) }} fuera de la ventanilla</p>
@if (count($m['no_presencial']['por_asesor']) > 0)
<table>
    <thead><tr><th>Asesor</th><th class="num">Actividades</th><th class="num">Tiempo fuera</th></tr></thead>
    <tbody>
    @foreach ($m['no_presencial']['por_asesor'] as $a)
        <tr><td>{{ $a['nombre'] }}</td><td class="num">{{ $a['sesiones'] }}</td><td class="num">{{ $d($a['total_segundos']) }}</td></tr>
    @endforeach
    </tbody>
</table>
@endif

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
