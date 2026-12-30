@extends('layout')
@section('titulo', 'Liquidación '.$liquidacion->numero)

@php use App\Domain\Comisiones\Modelos\Liquidacion as L; use App\Domain\Comisiones\Modelos\ReglaComision as R; use App\Domain\Gastos\Modelos\Gasto; $puede = auth()->user()->tienePermiso('ver_comisiones'); @endphp

@section('contenido')
    @if ($puede)<div class="migas no-imprimir"><a href="{{ route('comisiones.index') }}">Comisiones</a> / <a href="{{ route('comisiones.profesional', $liquidacion->profesional) }}">{{ $liquidacion->profesional->nombreCompleto() }}</a> / N.º {{ $liquidacion->numero }}</div>@endif
    <div class="encabezado">
        <div>
            <h1>Liquidación N.º {{ $liquidacion->numero }}</h1>
            <div class="sub">{{ $liquidacion->profesional->nombreCompleto() }} · {{ $liquidacion->periodo_inicio->format('d/m/Y') }} a {{ $liquidacion->periodo_fin->format('d/m/Y') }} · emitida por {{ $liquidacion->creadoPor->nombre }}</div>
        </div>
        <div class="derecha botones no-imprimir"><button class="boton sec" onclick="print()">Imprimir</button><span class="etiqueta {{ ['emitida' => '', 'pagada' => 'firmada', 'anulada' => 'gris'][$liquidacion->estado] }}">{{ L::ESTADOS[$liquidacion->estado] }}</span></div>
    </div>
    @if ($errors->any())<div class="error-caja">{{ $errors->first() }}</div>@endif
    @if ($liquidacion->estado === 'anulada')<div class="error-caja">Anulada: {{ $liquidacion->motivo_anulacion }}</div>@endif

    <div class="tarjeta">
        <table>
            <thead><tr><th>Paciente</th><th>Tratamiento</th><th class="num">Precio</th><th class="num">Laboratorio</th><th class="num">Insumos</th><th>Cálculo</th><th class="num">Cobrado</th><th class="num">Monto</th></tr></thead>
            <tbody>
            @foreach ($liquidacion->lineas as $l)
                <tr>
                    <td>{{ $l->planItem->plan->historiaClinica->paciente->nombreCompleto() }}</td>
                    <td>{{ $l->planItem->servicio->nombre }}</td>
                    <td class="num">{{ soles($l->monto_bruto) }}</td>
                    <td class="num">{{ (float) $l->costo_laboratorio ? soles($l->costo_laboratorio) : '—' }}</td>
                    <td class="num">{{ (float) $l->costo_insumos ? soles($l->costo_insumos) : '—' }}</td>
                    <td><span class="sub">{{ $l->modo === 'porcentaje' ? rtrim(rtrim((string) $l->valor_configurado, '0'), '.').' %' : soles($l->valor_configurado).' c/u' }} · {{ mb_strtolower(R::BASES[$l->base]) }}</span></td>
                    <td class="num">{{ $l->devengue === 'al_cobrar' ? round($l->fraccion_cobrada * 100).' %' : '—' }}</td>
                    <td class="num">{{ soles($l->monto_devengado) }}</td>
                </tr>
            @endforeach
            </tbody>
            <tfoot><tr><td colspan="7"><strong>Total</strong></td><td class="num"><strong>{{ soles($liquidacion->monto_total) }}</strong></td></tr></tfoot>
        </table>
        @if ($liquidacion->estado === 'pagada')<div class="pie-tarjeta">Pagada el {{ $liquidacion->pagada_en->timezone(config('agendadent.zona_horaria'))->format('d/m/Y') }} por {{ mb_strtolower(Gasto::FORMAS_PAGO[$liquidacion->forma_pago] ?? $liquidacion->forma_pago) }}.</div>@endif
    </div>

    @if ($puede && $liquidacion->estado === 'emitida')
        <div class="rejilla dos-iguales separada no-imprimir">
            <form class="tarjeta fila-form" method="post" action="{{ route('comisiones.pagar', $liquidacion) }}">@csrf
                <div class="campo"><label>Forma de pago</label><select name="forma_pago">@foreach (Gasto::FORMAS_PAGO as $v => $t)<option value="{{ $v }}" @selected($v === 'transferencia')>{{ $t }}</option>@endforeach</select></div>
                <button class="boton">Marcar como pagada</button>
            </form>
            <form class="tarjeta fila-form" method="post" action="{{ route('comisiones.anular', $liquidacion) }}">@csrf
                <div class="campo" style="flex:1"><label>Motivo para anular</label><input name="motivo" maxlength="1000"></div>
                <button class="boton peligro">Anular</button>
            </form>
        </div>
    @endif
@endsection
