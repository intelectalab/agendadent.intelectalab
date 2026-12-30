@extends('layout')
@section('titulo', 'Trazabilidad de esterilización')

@php $z = config('agendadent.zona_horaria'); @endphp

@section('contenido')
    <div class="migas"><a href="{{ route('esterilizacion.index') }}">Esterilización</a> / Trazabilidad</div>
    <div class="encabezado"><div><h1>Trazabilidad</h1><div class="sub">Paciente → atención → paquete → ciclo → equipo → responsable. Lo que se muestra en una fiscalización.</div></div></div>

    <div class="tarjeta">
        <form class="buscador" method="get">
            <input type="search" name="codigo" value="{{ $codigo }}" placeholder="Código de paquete (E1-00042-01)">
            <input type="search" name="paciente" value="{{ $doc }}" placeholder="o documento del paciente">
            <button class="boton sec">Buscar</button>
        </form>
        @if ($doc !== '' && ! $paciente)
            <div class="vacio">No hay un paciente con ese documento.</div>
        @elseif (($codigo !== '' || $paciente) && $paquetes->isEmpty())
            <div class="vacio">{{ $paciente ? 'No hay paquetes registrados en las atenciones de '.$paciente->nombreCompleto().'.' : 'No hay paquetes con ese código.' }}</div>
        @endif
        @foreach ($paquetes as $p)
            <div class="cadena">
                @if ($p->atencion)
                    <span class="eslabon"><strong>Paciente</strong><a href="{{ route('pacientes.show', $p->atencion->historiaClinica->paciente) }}">{{ $p->atencion->historiaClinica->paciente->nombreCompleto() }}</a></span><span class="flecha-c">→</span>
                    <span class="eslabon"><strong>Atención</strong><a href="{{ route('atenciones.show', $p->atencion) }}">{{ $p->usado_en->timezone($z)->format('d/m/Y H:i') }}</a> · {{ $p->atencion->profesional?->nombres }}</span><span class="flecha-c">→</span>
                @endif
                <span class="eslabon"><strong>Paquete</strong><code>{{ $p->codigo }}</code> · {{ $p->contenido }} · {{ \App\Domain\Esterilizacion\Modelos\Paquete::ESTADOS[$p->estadoVisible()] }}</span><span class="flecha-c">→</span>
                <span class="eslabon"><strong>Ciclo</strong><a href="{{ route('esterilizacion.ciclo', $p->ciclo) }}">N.º {{ $p->ciclo->numero_ciclo }}</a> · {{ $p->ciclo->inicio_en->timezone($z)->format('d/m/Y H:i') }} · {{ \App\Domain\Esterilizacion\Modelos\Ciclo::RESULTADOS[$p->ciclo->resultado] }}{{ $p->ciclo->controles->isNotEmpty() ? ' · '.$p->ciclo->controles->count().' control(es)' : '' }}</span><span class="flecha-c">→</span>
                <span class="eslabon"><strong>Equipo</strong><a href="{{ route('esterilizacion.equipo', $p->ciclo->equipo) }}">{{ $p->ciclo->equipo->nombre }}</a></span><span class="flecha-c">→</span>
                <span class="eslabon"><strong>Responsable</strong>{{ $p->ciclo->responsable->nombre }}</span>
            </div>
        @endforeach
    </div>
@endsection
