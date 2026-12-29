@extends('layout')
@section('titulo', 'Cierre de caja')

@section('contenido')
    <div class="migas"><a href="{{ route('caja.historial') }}">Historial de cierres</a> › {{ hora_local($sesion->cerrada_en ?? $sesion->abierta_en) }}</div>
    <div class="encabezado">
        <div>
            <h1>Cierre de caja</h1>
            <div class="sub">{{ $sesion->sede->nombre }} · abrió {{ $sesion->abiertaPor->nombre }} a las {{ hora_local($sesion->abierta_en, 'H:i') }}@if ($sesion->cerrada_en) · cerró {{ $sesion->cerradaPor->nombre }} el {{ hora_local($sesion->cerrada_en) }}@endif</div>
        </div>
        <span class="etiqueta grande derecha {{ $sesion->estado === 'cerrada' ? 'gris' : '' }}">{{ $sesion->estado === 'cerrada' ? 'Cerrada' : 'Abierta' }}</span>
    </div>

    <div class="tarjeta">
        <div class="titulo-tarjeta"><h2>Arqueo</h2></div>
        <table>
            <thead><tr><th>Medio</th><th class="num">Según sistema</th><th class="num">Contado</th><th class="num">Diferencia</th></tr></thead>
            <tbody>
            @foreach ($sesion->arqueos as $a)
                <tr>
                    <td>{{ $medios[$a->medio_pago] ?? $a->medio_pago }}</td>
                    <td class="num mono">{{ soles($a->monto_sistema) }}</td>
                    <td class="num mono">{{ soles($a->monto_contado) }}</td>
                    <td class="num mono"><span @class(['etiqueta', 'cuota-vencida' => $a->diferencia() != 0, 'gris' => $a->diferencia() == 0])>{{ $a->diferencia() == 0 ? 'Cuadra' : soles($a->diferencia()) }}</span></td>
                </tr>
            @endforeach
            </tbody>
        </table>
        @if ($m = $sesion->arqueos->firstWhere('motivo_diferencia', '!=', null)?->motivo_diferencia)
            <div class="pie-tarjeta"><strong>Motivo de la diferencia:</strong> {{ $m }}</div>
        @endif
    </div>

    <div class="tarjeta" style="margin-top:20px">
        <div class="titulo-tarjeta"><h2>Pagos de la sesión</h2><span class="etiqueta gris derecha">{{ $sesion->pagos->count() }}</span></div>
        @if ($sesion->pagos->isEmpty())
            <div class="vacio">Sin movimientos.</div>
        @else
            <table>
                <thead><tr><th>Hora</th><th>Constancia</th><th>Paciente</th><th>Medio</th><th class="num">Monto</th></tr></thead>
                <tbody>
                @foreach ($sesion->pagos as $p)
                    <tr><td class="mono">{{ hora_local($p->recibido_en, 'H:i') }}</td><td class="mono">{{ $p->numeroFormateado() }}</td><td>{{ $p->paciente->nombreCompleto() }}</td><td>{{ $medios[$p->medio] }}</td><td class="num mono">{{ soles($p->monto) }}</td></tr>
                @endforeach
                </tbody>
            </table>
        @endif
    </div>
@endsection
