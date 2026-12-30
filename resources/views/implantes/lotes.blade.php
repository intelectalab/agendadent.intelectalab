@extends('layout')
@section('titulo', 'Trazabilidad por lote')

@section('contenido')
    <div class="encabezado">
        <div>
            <h1>Trazabilidad por lote</h1>
            <div class="sub">Ante un retiro del fabricante o una reacción adversa: qué pacientes llevan un implante o recibieron un inyectable de ese lote.</div>
        </div>
    </div>
    <div class="tarjeta">
        <form class="buscador" method="get">
            <input type="search" name="lote" value="{{ $lote }}" placeholder="Número de lote exacto" autofocus>
            <button class="boton" type="submit">Buscar</button>
        </form>
        @if ($lote === '')
            <div class="vacio">Escribe un número de lote.</div>
        @elseif ($implantes->isEmpty() && $inyectables->isEmpty())
            <div class="vacio">Ningún paciente tiene registrado el lote «{{ $lote }}».</div>
        @else
            <table>
                <thead><tr><th>Paciente</th><th>Teléfono</th><th>Qué recibió</th><th>Fecha</th><th>Profesional</th></tr></thead>
                <tbody>
                @foreach ($implantes as $im)
                    <tr><td><a href="{{ route('pacientes.show', $im->paciente) }}"><strong>{{ $im->paciente->nombreCompleto() }}</strong></a></td><td class="mono">{{ $im->paciente->telefono }}</td><td>Implante {{ $im->marca }} en pieza {{ $im->pieza_fdi }} ({{ \App\Domain\Implantes\Modelos\ImplanteColocado::ESTADOS[$im->estado] }})</td><td class="mono">{{ $im->colocado_el->format('d/m/Y') }}</td><td>{{ $im->profesional->nombres }} {{ $im->profesional->apellidos }}</td></tr>
                @endforeach
                @foreach ($inyectables as $i)
                    <tr><td><a href="{{ route('pacientes.show', $i->sesion->paciente) }}"><strong>{{ $i->sesion->paciente->nombreCompleto() }}</strong></a></td><td class="mono">{{ $i->sesion->paciente->telefono }}</td><td>{{ $i->producto->nombre }} · {{ rtrim(rtrim($i->cantidad, '0'), '.') }} {{ $i->unidad }}</td><td class="mono">{{ $i->creado_en->timezone(config('agendadent.zona_horaria'))->format('d/m/Y') }}</td><td>—</td></tr>
                @endforeach
                </tbody>
            </table>
        @endif
    </div>
@endsection
