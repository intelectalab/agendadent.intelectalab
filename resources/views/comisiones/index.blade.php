@extends('layout')
@section('titulo', 'Comisiones')

@php use App\Domain\Comisiones\Modelos\Liquidacion as L; @endphp

@section('contenido')
    <div class="encabezado">
        <div><h1>Comisiones</h1><div class="sub">Lo que corresponde a cada asociado según las reglas de la clínica</div></div>
    </div>
    @include('comisiones._pestanas')

    <div class="cifras">
        <div class="cifra"><span>Por liquidar hoy</span><strong>{{ soles($resumen->sum('pendiente')) }}</strong></div>
        <div class="cifra"><span>Liquidaciones por pagar</span><strong>{{ soles($liquidaciones->where('estado', 'emitida')->sum('monto_total')) }}</strong></div>
        <div class="cifra"><span>Asociados</span><strong>{{ $resumen->count() }}</strong></div>
        <div @class(['cifra', 'deuda' => $resumen->sum('sin_regla')])><span>Tratamientos sin regla</span><strong>{{ $resumen->sum('sin_regla') }}</strong></div>
    </div>

    <div class="rejilla dos-iguales">
        <div class="tarjeta">
            <div class="titulo-tarjeta"><h2>Asociados</h2></div>
            @forelse ($resumen as $r)
                <a class="asunto enlace-bloque" href="{{ route('comisiones.profesional', $r['profesional']) }}">
                    <div><strong>{{ $r['profesional']->nombreCompleto() }}</strong><span class="sub bloque">{{ $r['tratamientos'] }} tratamiento(s) por liquidar{{ $r['sin_regla'] ? ' · '.$r['sin_regla'].' sin regla' : '' }}</span></div>
                    <strong class="mono">{{ soles($r['pendiente']) }}</strong>
                </a>
            @empty
                <div class="vacio">No hay odontólogos asociados. Un usuario con el rol Odontólogo asociado genera comisiones.</div>
            @endforelse
        </div>
        <div class="tarjeta">
            <div class="titulo-tarjeta"><h2>Liquidaciones</h2></div>
            @if ($liquidaciones->isEmpty())
                <div class="vacio">Aún no se emiten liquidaciones.</div>
            @else
                <table>
                    <thead><tr><th>N.º</th><th>Asociado</th><th>Periodo</th><th class="num">Monto</th><th>Estado</th></tr></thead>
                    <tbody>
                    @foreach ($liquidaciones as $l)
                        <tr class="enlace" onclick="location.href='{{ route('comisiones.liquidacion', $l) }}'"><td><a class="fila" href="{{ route('comisiones.liquidacion', $l) }}"><strong>{{ $l->numero }}</strong></a></td><td>{{ $l->profesional->nombreCompleto() }}</td><td>{{ $l->periodo_inicio->format('d/m') }} a {{ $l->periodo_fin->format('d/m/Y') }}</td><td class="num">{{ soles($l->monto_total) }}</td><td><span class="etiqueta {{ ['emitida' => '', 'pagada' => 'firmada', 'anulada' => 'gris'][$l->estado] }}">{{ L::ESTADOS[$l->estado] }}</span></td></tr>
                    @endforeach
                    </tbody>
                </table>
            @endif
        </div>
    </div>
@endsection
