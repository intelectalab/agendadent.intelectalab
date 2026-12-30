@extends('layout')
@section('titulo', 'Dashboard')

@php
    $variacion = function ($a, $b, bool $menosEsMejor = false) {
        if ($b == 0) return null;
        $v = round(100 * ($a - $b) / abs($b));
        $bueno = $menosEsMejor ? $v <= 0 : $v >= 0;
        return ['valor' => $v, 'clase' => $v == 0 ? 'igual' : ($bueno ? 'sube' : 'baja')];
    };
    $tarjetas = [
        ['Cobrado', soles($actual['cobrado']), $variacion($actual['cobrado'], $previo['cobrado']), soles($previo['cobrado'])],
        ['Presupuestos aceptados', soles($actual['produccion']), $variacion($actual['produccion'], $previo['produccion']), soles($previo['produccion'])],
        ['Gastos', soles($actual['gastos']), $variacion($actual['gastos'], $previo['gastos'], true), soles($previo['gastos'])],
        ['Resultado (cobrado − gastos)', soles($actual['resultado']), $variacion($actual['resultado'], $previo['resultado']), soles($previo['resultado'])],
        ['Pacientes nuevos', $actual['nuevos'], $variacion($actual['nuevos'], $previo['nuevos']), $previo['nuevos']],
        ['Citas atendidas', $actual['atendidas'], $variacion($actual['atendidas'], $previo['atendidas']), $previo['atendidas']],
        ['Inasistencia', $actual['ausentismo'] === null ? '—' : $actual['ausentismo'].' %', $actual['ausentismo'] !== null && $previo['ausentismo'] !== null ? $variacion($actual['ausentismo'], $previo['ausentismo'], true) : null, $previo['ausentismo'] === null ? '—' : $previo['ausentismo'].' %'],
    ];

    // Gráfico de líneas: un solo eje, en soles.
    $W = 1060; $H = 300; $izq = 70; $der = 96; $arr = 16; $aba = 34;
    $maximo = max(1, collect($serie)->max(fn ($m) => max($m['produccion'], $m['cobranza'])));
    $paso = 10 ** floor(log10($maximo)); $tope = ceil($maximo / $paso) * $paso;
    if ($tope / $paso < 3) { $paso /= 2; } elseif ($tope / $paso > 6) { $paso *= 2; $tope = ceil($maximo / $paso) * $paso; }
    $n = count($serie);
    $x = fn ($i) => $izq + ($n > 1 ? $i * ($W - $izq - $der) / ($n - 1) : 0);
    $y = fn ($v) => $arr + ($H - $arr - $aba) * (1 - $v / $tope);
    $linea = fn ($k) => collect($serie)->map(fn ($m, $i) => round($x($i), 1).','.round($y($m[$k]), 1))->join(' ');
    $ultimo = end($serie);
    $abreviar = fn ($v) => $v >= 1000 ? 'S/ '.rtrim(rtrim(number_format($v / 1000, 1, '.', ''), '0'), '.').' mil' : 'S/ '.number_format($v, 0);
    $yProd = $y($ultimo['produccion']); $yCobr = $y($ultimo['cobranza']);
    if (abs($yProd - $yCobr) < 14) { $medio = ($yProd + $yCobr) / 2; [$yProd, $yCobr] = $yProd <= $yCobr ? [$medio - 7, $medio + 7] : [$medio + 7, $medio - 7]; }

    $maxSemana = max(1, collect($proyeccion['semanas'])->max('monto'));
    $tonos = ['#f4f8fd', '#cce3fd', '#9dc8f7', '#6aabf1', '#338ced', '#2370cd', '#1757ac', '#0e3d7e'];
    $tono = fn ($p) => $tonos[min(7, (int) ceil($p / 100 * 7))];
@endphp

@section('contenido')
    <div class="encabezado">
        <div>
            <h1>Dashboard</h1>
            <div class="sub">{{ ucfirst($mes->locale('es')->isoFormat('MMMM [de] YYYY')) }} comparado con {{ $anterior->locale('es')->isoFormat('MMMM') }} · calculado a las {{ $calculadoEn->format('H:i') }}</div>
        </div>
        <form class="derecha controles-dia" method="get">
            <a class="boton sec chico" href="{{ route('dashboard', ['mes' => $anterior->format('Y-m')]) }}" aria-label="Mes anterior">‹</a>
            <input type="month" name="mes" value="{{ $mes->format('Y-m') }}" aria-label="Mes" onchange="this.form.submit()">
            <a class="boton sec chico" href="{{ route('dashboard', ['mes' => $mes->copy()->addMonthNoOverflow()->format('Y-m')]) }}" aria-label="Mes siguiente">›</a>
        </form>
    </div>

    @if ($asuntos)
        <div class="tarjeta asuntos">
            <div class="titulo-tarjeta"><h2>Requieren tu decisión</h2><span class="sub derecha">{{ count($asuntos) }}</span></div>
            <ul>
                @foreach ($asuntos as [$nivel, $titulo, $detalle, $enlace])
                    <li class="asunto {{ $nivel }}">
                        <span class="marca-nivel" aria-hidden="true">{{ $nivel === 'critico' ? '!' : ($nivel === 'aviso' ? '•' : 'i') }}</span>
                        <div><strong>{{ $titulo }}</strong> <span class="sub">{{ $detalle }}</span></div>
                        @if ($enlace)<a class="derecha" href="{{ $enlace }}">Ver</a>@endif
                    </li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="cifras kpis">
        @foreach ($tarjetas as [$titulo, $valor, $var, $antes])
            <div class="cifra">
                <span>{{ $titulo }}</span>
                <strong>{{ $valor }}</strong>
                <small class="variacion {{ $var['clase'] ?? 'igual' }}" title="Mes anterior: {{ $antes }}">
                    @if ($var){{ $var['valor'] > 0 ? '▲' : ($var['valor'] < 0 ? '▼' : '=') }} {{ abs($var['valor']) }} %@else Sin dato previo @endif
                    <em>vs. {{ $antes }}</em>
                </small>
            </div>
        @endforeach
    </div>

    <div class="tarjeta grafico">
        <div class="titulo-tarjeta">
            <h2>Producción y cobranza, últimos 12 meses</h2>
            <div class="leyenda derecha">
                <span><i style="background:#257de0"></i>Presupuestos aceptados</span>
                <span><i style="background:#f47230"></i>Cobrado</span>
            </div>
        </div>
        <div class="lienzo">
            <svg viewBox="0 0 {{ $W }} {{ $H }}" role="img" aria-label="Producción y cobranza por mes">
                @for ($v = 0; $v <= $tope + 0.01; $v += $paso)
                    <line class="rejilla-g" x1="{{ $izq }}" x2="{{ $W - $der }}" y1="{{ $y($v) }}" y2="{{ $y($v) }}"/>
                    <text class="eje" x="{{ $izq - 8 }}" y="{{ $y($v) + 4 }}" text-anchor="end">{{ $abreviar($v) }}</text>
                @endfor
                @foreach ($serie as $i => $m)
                    @if ($i % 2 === ($n - 1) % 2)
                        <text class="eje" x="{{ $x($i) }}" y="{{ $H - 12 }}" text-anchor="middle">{{ $m['etiqueta'] }}</text>
                    @endif
                @endforeach
                <polyline class="serie" points="{{ $linea('produccion') }}" stroke="#257de0"/>
                <polyline class="serie" points="{{ $linea('cobranza') }}" stroke="#f47230"/>
                <circle cx="{{ $x($n - 1) }}" cy="{{ $y($ultimo['produccion']) }}" r="4" fill="#257de0" class="punto"/>
                <circle cx="{{ $x($n - 1) }}" cy="{{ $y($ultimo['cobranza']) }}" r="4" fill="#f47230" class="punto"/>
                <text class="etiqueta-dir" x="{{ $x($n - 1) + 10 }}" y="{{ $yProd + 4 }}">{{ $abreviar($ultimo['produccion']) }}</text>
                <text class="etiqueta-dir" x="{{ $x($n - 1) + 10 }}" y="{{ $yCobr + 4 }}">{{ $abreviar($ultimo['cobranza']) }}</text>
                <line class="guia" x1="0" x2="0" y1="{{ $arr }}" y2="{{ $H - $aba }}" style="display:none"/>
                @foreach ($serie as $i => $m)
                    <rect class="zona" x="{{ $x($i) - ($W - $izq - $der) / max(1, $n - 1) / 2 }}" y="{{ $arr }}" width="{{ ($W - $izq - $der) / max(1, $n - 1) }}" height="{{ $H - $arr - $aba }}"
                          data-x="{{ $x($i) }}" data-tip="<b>{{ ucfirst($m['etiqueta']) }} {{ $m['anio'] }}</b><br><i style='background:#257de0'></i>Aceptado {{ soles($m['produccion']) }}<br><i style='background:#f47230'></i>Cobrado {{ soles($m['cobranza']) }}"/>
                @endforeach
            </svg>
        </div>
        <details class="tabla-datos">
            <summary>Ver como tabla</summary>
            <table class="tabla">
                <thead><tr><th>Mes</th><th class="num">Presupuestos aceptados</th><th class="num">Cobrado</th></tr></thead>
                <tbody>
                    @foreach ($serie as $m)
                        <tr><td>{{ ucfirst($m['etiqueta']) }} {{ $m['anio'] }}</td><td class="num">{{ soles($m['produccion']) }}</td><td class="num">{{ soles($m['cobranza']) }}</td></tr>
                    @endforeach
                </tbody>
            </table>
        </details>
    </div>

    <div class="rejilla dos-iguales">
        <div class="tarjeta grafico">
            <div class="titulo-tarjeta"><h2>Ocupación de sillones</h2><span class="sub derecha">{{ $ocupacion['desde']->format('d/m') }} al {{ $ocupacion['hasta']->format('d/m') }} · {{ $ocupacion['sillones'] }} {{ $ocupacion['sillones'] === 1 ? 'sillón' : 'sillones' }}</span></div>
            <div class="lienzo">
                <table class="calor" aria-label="Porcentaje de ocupación por día y hora">
                    <thead><tr><th></th>@foreach ($ocupacion['horas'] as $h)<th>{{ $h }}</th>@endforeach</tr></thead>
                    <tbody>
                        @foreach ($ocupacion['filas'] as $dia => $celdas)
                            <tr>
                                <th>{{ $dia }}</th>
                                @foreach ($celdas as $h => $p)
                                    <td style="background:{{ $tono($p) }};color:{{ $p > 55 ? '#fff' : 'var(--tinta)' }}" data-tip="<b>{{ $dia }} {{ $h }}:00</b><br>{{ $p }} % ocupado">{{ $p ?: '' }}</td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                <div class="escala"><span>0 %</span>@foreach ($tonos as $t)<i style="background:{{ $t }}"></i>@endforeach<span>100 %</span></div>
            </div>
            <p class="pie-grafico">Porcentaje del tiempo disponible de los sillones con una cita (sin canceladas ni inasistencias). Los huecos claros son horas para promociones o para mover citas.</p>
        </div>

        <div class="tarjeta grafico">
            <div class="titulo-tarjeta"><h2>Embudo de presupuestos</h2><span class="sub derecha">Últimos 12 meses</span></div>
            <div class="lienzo embudo">
                @php $base = max(1, $embudo[0][1]); $tonosE = ['#84b9f3', '#338ced', '#1b64be']; @endphp
                @foreach ($embudo as $i => [$etapa, $cuantos, $valor])
                    <div class="etapa" data-tip="<b>{{ $etapa }}</b><br>{{ $cuantos }} presupuestos<br>{{ soles($valor) }}">
                        <div class="etapa-texto"><strong>{{ $etapa }}</strong><span class="mono">{{ $cuantos }} · {{ soles($valor) }}</span></div>
                        <div class="pista"><span style="width:{{ $cuantos ? max(2, 100 * $cuantos / $base) : 0 }}%;background:{{ $tonosE[$i] }}"></span></div>
                        @if ($i > 0)
                            @php $prev = $embudo[$i - 1][1]; @endphp
                            <div class="caida">{{ $prev ? round(100 * $cuantos / $prev) : 0 }} % de la etapa anterior</div>
                        @endif
                    </div>
                @endforeach
            </div>
            <p class="pie-grafico">Si pocos presupuestos elaborados se aceptan, revisa precios o el seguimiento. Si se aceptan pero no se cobran, revisa las cuotas.</p>
        </div>
    </div>

    <div class="tarjeta grafico">
        <div class="titulo-tarjeta">
            <h2>Cobranza esperada por cuotas</h2>
            <span class="sub derecha">Próximas 8 semanas · ya vencido: <strong class="{{ $proyeccion['vencido'] > 0 ? 'texto-deuda' : '' }}">{{ soles($proyeccion['vencido']) }}</strong></span>
        </div>
        <div class="lienzo">
            <div class="columnas">
                @foreach ($proyeccion['semanas'] as $s)
                    <div class="columna" data-tip="<b>Semana del {{ $s['rango'] }}</b><br>{{ soles($s['monto']) }} por cobrar">
                        <span class="valor mono">{{ $s['monto'] > 0 ? $abreviar($s['monto']) : '' }}</span>
                        <div class="barra"><span style="height:{{ $s['monto'] > 0 ? max(3, 100 * $s['monto'] / $maxSemana) : 0 }}%"></span></div>
                        <span class="etq">{{ $s['etiqueta'] }}</span>
                    </div>
                @endforeach
            </div>
        </div>
        <details class="tabla-datos">
            <summary>Ver como tabla</summary>
            <table class="tabla">
                <thead><tr><th>Semana</th><th class="num">Por cobrar</th></tr></thead>
                <tbody>
                    <tr><td>Ya vencido</td><td class="num">{{ soles($proyeccion['vencido']) }}</td></tr>
                    @foreach ($proyeccion['semanas'] as $s)<tr><td>{{ $s['rango'] }}</td><td class="num">{{ soles($s['monto']) }}</td></tr>@endforeach
                </tbody>
            </table>
        </details>
    </div>
    <div class="tip-flotante" role="tooltip" hidden></div>
@endsection
