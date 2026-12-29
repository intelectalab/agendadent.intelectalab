@extends('layout')
@section('titulo', 'Historial de cierres')

@section('contenido')
    <div class="migas">@if (auth()->user()->tienePermiso('abrir_cerrar_caja'))<a href="{{ route('caja.index') }}">Caja</a> › @endif Historial de cierres</div>
    <div class="encabezado"><h1>Historial de cierres</h1></div>

    <div class="tarjeta">
        @if ($sesiones->isEmpty())
            <div class="vacio">Aún no hay cierres de caja.</div>
        @else
            <table>
                <thead><tr><th>Cierre</th><th>Sede</th><th class="ocultar-movil">Abrió</th><th class="ocultar-movil">Cerró</th><th class="num">Sistema</th><th class="num">Contado</th><th class="num">Diferencia</th></tr></thead>
                <tbody>
                @foreach ($sesiones as $s)
                    @php $dif = $s->diferenciaTotal(); @endphp
                    <tr class="enlace" onclick="location.href='{{ route('caja.sesiones.show', $s) }}'">
                        <td class="mono"><a class="fila" href="{{ route('caja.sesiones.show', $s) }}">{{ hora_local($s->cerrada_en) }}</a></td>
                        <td>{{ $s->sede->nombre }}</td>
                        <td class="ocultar-movil">{{ $s->abiertaPor->nombre }}</td>
                        <td class="ocultar-movil">{{ $s->cerradaPor?->nombre }}</td>
                        <td class="num mono">{{ soles($s->arqueos->sum('monto_sistema')) }}</td>
                        <td class="num mono">{{ soles($s->arqueos->sum('monto_contado')) }}</td>
                        <td class="num mono"><span @class(['etiqueta', 'cuota-vencida' => $dif != 0, 'gris' => $dif == 0])>{{ $dif == 0 ? 'Cuadra' : soles($dif) }}</span></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        @endif
    </div>
@endsection
