@extends('layout')
@section('titulo', 'Ortodoncia')

@php use App\Domain\Ortodoncia\Modelos\CasoOrtodoncia as C; @endphp

@section('contenido')
    <div class="encabezado">
        <div>
            <h1>Ortodoncia</h1>
            <div class="sub">{{ $casos->count() }} casos abiertos · {{ $cerrados }} cerrados. Primero los que llevan más tiempo sin control.</div>
        </div>
    </div>
    <div class="cifras">
        <div class="cifra"><span>Casos activos</span><strong>{{ $casos->where('estado', 'activo')->count() }}</strong></div>
        <div class="cifra"><span>En retención</span><strong>{{ $casos->where('estado', 'retencion')->count() }}</strong></div>
        <div @class(['cifra', 'deuda' => $casos->where('dias_sin_control', '>', 45)->count()])><span>Más de 45 días sin control</span><strong>{{ $casos->where('dias_sin_control', '>', 45)->count() }}</strong></div>
    </div>
    <div class="tarjeta">
        @if ($casos->isEmpty())
            <div class="vacio">No hay casos abiertos. Un caso se abre desde la atención del paciente, en la ficha de ortodoncia.</div>
        @else
            <table>
                <thead><tr><th>Paciente</th><th>Aparatología</th><th>Estado</th><th>Avance</th><th>Último control</th><th>Próximo</th></tr></thead>
                <tbody>
                @foreach ($casos as $c)
                    <tr class="enlace" onclick="location.href='{{ route('ortodoncia.caso', $c) }}'">
                        <td><a class="fila" href="{{ route('ortodoncia.caso', $c) }}"><strong>{{ $c->paciente->nombreCompleto() }}</strong></a><span class="sub bloque">{{ $c->profesional->nombre }}</span></td>
                        <td>{{ C::APARATOLOGIA[$c->tipo_aparatologia] }}</td>
                        <td><span class="etiqueta {{ $c->estado === 'activo' ? 'firmada' : 'borrador' }}">{{ C::ESTADOS[$c->estado] }}</span></td>
                        <td style="min-width:140px"><div class="pista-avance"><span style="width:{{ $c->avance() }}%"></span></div><span class="sub">{{ $c->avance() }} % · fin {{ $c->fin_estimado_el->format('m/Y') }}</span></td>
                        <td class="mono">{{ $c->ultimo_control ? hora_local($c->ultimo_control) : 'Sin controles' }}<span @class(['sub', 'bloque', 'texto-deuda' => $c->dias_sin_control > 45])>hace {{ $c->dias_sin_control }} días</span></td>
                        <td class="mono">{{ $c->proximo?->format('d/m/Y') ?? '—' }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        @endif
    </div>
@endsection
