@extends('layout')
@section('titulo', 'Gastos')

@section('contenido')
    @php
        use App\Domain\Gastos\Modelos\Gasto;
        $variacion = fn ($a, $b) => $b > 0 ? round(($a - $b) / $b * 100) : null;
        $mesTexto = fn ($m) => ucfirst($m->locale('es')->isoFormat('MMMM YYYY'));
    @endphp
    <div class="encabezado">
        <div>
            <h1>Gastos</h1>
            <div class="sub">{{ $mesTexto($mes) }} · comparado con {{ mb_strtolower($mesTexto($anterior)) }}</div>
        </div>
        <div class="derecha controles-dia">
            <a class="boton sec chico" href="{{ route('gastos.index', ['mes' => $anterior->format('Y-m')]) }}">‹</a>
            <form method="get"><input type="month" name="mes" value="{{ $mes->format('Y-m') }}" onchange="this.form.submit()"></form>
            <a class="boton sec chico" href="{{ route('gastos.index', ['mes' => $mes->copy()->addMonth()->format('Y-m')]) }}">›</a>
            @if (auth()->user()->tienePermiso('registrar_gastos'))
                <a class="boton" href="{{ route('gastos.create') }}">Registrar gasto</a>
            @endif
        </div>
    </div>

    @php $v = $variacion($totales['mes'], $totales['anterior']); @endphp
    <div class="cifras">
        <div class="cifra"><span>Gastos del mes</span><strong>{{ soles($totales['mes']) }}</strong>
            @if ($v !== null)<small class="variacion {{ $v > 0 ? 'baja' : 'sube' }}">{{ $v > 0 ? '▲' : '▼' }} {{ abs($v) }}% vs. mes anterior</small>@endif
        </div>
        <div class="cifra"><span>Mes anterior</span><strong>{{ soles($totales['anterior']) }}</strong></div>
        <div class="cifra"><span>Pagado</span><strong>{{ soles($totales['pagado']) }}</strong></div>
        <div class="cifra deuda"><span>Por pagar</span><strong>{{ soles($totales['por_pagar']) }}</strong></div>
    </div>

    <div class="rejilla odonto-abajo">
        <div class="tarjeta">
            <div class="titulo-tarjeta"><h2>Detalle</h2>
                <form method="get" class="derecha"><input type="hidden" name="mes" value="{{ $mes->format('Y-m') }}">
                    <select name="categoria" onchange="this.form.submit()" class="selector-chico">
                        <option value="">Todas las categorías</option>
                        @foreach ($categorias as $c)<option value="{{ $c->id }}" @selected($categoriaId === $c->id)>{{ $c->nombre }}</option>@endforeach
                    </select>
                </form>
            </div>
            @if ($gastos->isEmpty())
                <div class="vacio">No hay gastos registrados en {{ mb_strtolower($mesTexto($mes)) }}.</div>
            @else
                <table>
                    <thead><tr><th>Fecha</th><th>Proveedor</th><th>Categoría</th><th class="num">Total</th><th>Estado</th><th></th></tr></thead>
                    <tbody>
                    @foreach ($gastos as $g)
                        <tr @class(['anulado' => $g->estado === 'anulado'])>
                            <td class="mono">{{ $g->emitido_el->format('d/m') }}</td>
                            <td><strong>{{ $g->proveedor_nombre }}</strong><span class="sub bloque">{{ $g->comprobante() }}{{ $g->descripcion ? ' · '.$g->descripcion : '' }}</span></td>
                            <td>{{ $g->categoria->nombre }}</td>
                            <td class="num mono">{{ soles($g->total) }}</td>
                            <td>
                                <span class="etiqueta {{ ['registrado' => 'borrador', 'pagado' => 'firmada', 'anulado' => 'gris'][$g->estado] }}">{{ Gasto::ESTADOS[$g->estado] }}</span>
                                @if ($g->sesion_caja_id)<span class="sub bloque">De caja</span>@endif
                                @if ($g->estado === 'anulado')<span class="sub bloque" title="{{ $g->motivo_anulacion }}">{{ \Illuminate\Support\Str::limit($g->motivo_anulacion, 40) }}</span>@endif
                            </td>
                            <td class="derecha"><div class="acciones-fila">
                                @if ($g->documento_ruta)<a class="boton sec chico" href="{{ route('gastos.documento', $g) }}" target="_blank">Ver</a>@endif
                                @if (auth()->user()->tienePermiso('registrar_gastos') && $g->estado === 'registrado')
                                    <form method="post" action="{{ route('gastos.pagar', $g) }}">@csrf<button class="boton sec chico">Pagar</button></form>
                                @endif
                                @if (auth()->user()->tienePermiso('registrar_gastos') && $g->estado !== 'anulado' && $g->sesionCaja?->estado !== 'cerrada')
                                    <details class="anular"><summary class="boton sec chico peligro">Anular</summary>
                                        <form method="post" action="{{ route('gastos.anular', $g) }}">@csrf<input name="motivo" required maxlength="500" placeholder="Motivo"><button class="boton chico peligro">Confirmar</button></form>
                                    </details>
                                @endif
                            </div></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            @endif
        </div>

        <div class="tarjeta">
            <div class="titulo-tarjeta"><h2>Por categoría</h2></div>
            @if ($resumen->isEmpty())
                <div class="vacio chico">Sin datos para comparar.</div>
            @else
                @php $max = max($resumen->max('total'), $resumen->max('anterior'), 1); @endphp
                <div class="comparativo">
                    @foreach ($resumen as $r)
                        @php $vc = $variacion($r['total'], $r['anterior']); @endphp
                        <div class="fila-comp">
                            <div class="nombre"><strong>{{ $r['categoria']->nombre }}</strong>
                                <span>{{ soles($r['total']) }}
                                    @if ($vc !== null)<em class="variacion {{ $vc > 0 ? 'baja' : 'sube' }}">{{ $vc > 0 ? '+' : '' }}{{ $vc }}%</em>@elseif ($r['total'] > 0)<em class="variacion">nuevo</em>@endif
                                </span>
                            </div>
                            <div class="barras-comp" title="Este mes {{ soles($r['total']) }} · mes anterior {{ soles($r['anterior']) }}">
                                <i class="actual" style="--w: {{ $r['total'] / $max * 100 }}%"></i>
                                <i class="previo" style="--w: {{ $r['anterior'] / $max * 100 }}%"></i>
                            </div>
                        </div>
                    @endforeach
                    <div class="leyenda-comp"><span><i class="actual"></i>{{ $mesTexto($mes) }}</span><span><i class="previo"></i>{{ $mesTexto($anterior) }}</span></div>
                </div>
            @endif
        </div>
    </div>
@endsection
