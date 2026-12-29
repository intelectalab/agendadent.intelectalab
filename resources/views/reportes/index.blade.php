@extends('layout')
@section('titulo', 'Reportes')

@php
    use App\Domain\Agenda\Modelos\Cita;
    use App\Domain\Cobranza\Modelos\Pago;
    $maxMedio = max(1, $porMedio->max() ?? 1);
    $maxDia = max(1, $porDia->max() ?? 1);
@endphp

@section('contenido')
    <div class="encabezado">
        <div>
            <h1>Reportes</h1>
            <div class="sub">Del {{ \Illuminate\Support\Carbon::parse($desde)->format('d/m/Y') }} al {{ \Illuminate\Support\Carbon::parse($hasta)->format('d/m/Y') }}</div>
        </div>
        <form class="derecha controles-dia" method="get">
            <input type="date" name="desde" value="{{ $desde }}" aria-label="Desde">
            <input type="date" name="hasta" value="{{ $hasta }}" aria-label="Hasta">
            <button class="boton sec chico" type="submit">Aplicar</button>
            <a class="boton chico" href="{{ route('reportes.pagos-csv', ['desde' => $desde, 'hasta' => $hasta]) }}">Exportar pagos (CSV)</a>
        </form>
    </div>

    <div class="cifras">
        <div class="cifra"><span>Cobrado</span><strong>{{ soles($cobrado) }}</strong></div>
        <div class="cifra"><span>Presupuestos aceptados</span><strong>{{ soles($aceptado) }}</strong></div>
        <div class="cifra"><span>Por cobrar</span><strong>{{ soles($porCobrar) }}</strong></div>
        <div class="cifra {{ $vencido > 0 ? 'deuda' : '' }}"><span>Vencido</span><strong>{{ soles($vencido) }}</strong></div>
        <div class="cifra"><span>Asistencia a citas</span><strong>{{ $asistencia === null ? '—' : $asistencia.' %' }}</strong></div>
    </div>

    <div class="rejilla dos-iguales">
        <div class="tarjeta">
            <div class="titulo-tarjeta"><h2>Cobranza por día</h2><span class="sub derecha">{{ $numPagos }} {{ $numPagos === 1 ? 'pago' : 'pagos' }}</span></div>
            @if ($porDia->isEmpty())
                <div class="vacio">Sin pagos en el periodo.</div>
            @else
                <div class="barras-v" role="img" aria-label="Monto cobrado por día">
                    @foreach ($porDia as $dia => $monto)
                        <div class="barra-v" title="{{ \Illuminate\Support\Carbon::parse($dia)->format('d/m') }}: {{ soles($monto) }}">
                            <div class="relleno" style="height: {{ max(2, 100 * $monto / $maxDia) }}%"></div>
                            <span>{{ \Illuminate\Support\Carbon::parse($dia)->format('d/m') }}</span>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>
        <div class="tarjeta">
            <div class="titulo-tarjeta"><h2>Cobranza por medio de pago</h2></div>
            @if ($porMedio->isEmpty())
                <div class="vacio">Sin pagos en el periodo.</div>
            @else
                <div class="barras-h">
                    @foreach ($porMedio as $medio => $monto)
                        <div class="barra-h" title="{{ Pago::MEDIOS[$medio] }}: {{ soles($monto) }}">
                            <span class="nombre">{{ Pago::MEDIOS[$medio] }}</span>
                            <span class="pista"><span class="relleno" style="width: {{ max(1, 100 * $monto / $maxMedio) }}%"></span></span>
                            <span class="mono valor">{{ soles($monto) }}</span>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>

        <div class="tarjeta">
            <div class="titulo-tarjeta"><h2>Procedimientos aceptados</h2><span class="sub derecha">{{ $numAceptados }} de {{ $presentados }} presupuestos</span></div>
            @if ($servicios->isEmpty())
                <div class="vacio">Sin presupuestos aceptados en el periodo.</div>
            @else
                <table>
                    <thead><tr><th>Servicio</th><th class="num">Cant.</th><th class="num">Monto</th></tr></thead>
                    <tbody>
                    @foreach ($servicios as $s)
                        <tr><td>{{ $s['nombre'] }}</td><td class="num mono">{{ $s['cantidad'] }}</td><td class="num mono">{{ soles($s['monto']) }}</td></tr>
                    @endforeach
                    </tbody>
                </table>
            @endif
        </div>
        <div class="columna">
            <div class="tarjeta">
                <div class="titulo-tarjeta"><h2>Atenciones firmadas por profesional</h2></div>
                @if ($atenciones->isEmpty())
                    <div class="vacio">Sin atenciones firmadas en el periodo.</div>
                @else
                    <table><tbody>
                    @foreach ($atenciones as $a)
                        <tr><td>{{ $a['nombre'] }}</td><td class="num mono">{{ $a['cantidad'] }}</td></tr>
                    @endforeach
                    </tbody></table>
                @endif
            </div>
            <div class="tarjeta">
                <div class="titulo-tarjeta"><h2>Citas por estado</h2><span class="sub derecha">{{ $totalCitas }} en total</span></div>
                @if ($totalCitas === 0)
                    <div class="vacio">Sin citas en el periodo.</div>
                @else
                    <table><tbody>
                    @foreach (Cita::ESTADOS as $clave => $nombre)
                        @if ($citasPorEstado->get($clave))
                            <tr><td><span class="etiqueta estado-{{ $clave }}">{{ $nombre }}</span></td><td class="num mono">{{ $citasPorEstado[$clave] }}</td></tr>
                        @endif
                    @endforeach
                    </tbody></table>
                @endif
            </div>
        </div>
    </div>
@endsection
