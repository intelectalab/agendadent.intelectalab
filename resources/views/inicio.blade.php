@extends('layout')
@section('titulo', 'Inicio')

@php
    use App\Domain\Agenda\Modelos\Cita;
    $hora = (int) now($zona)->format('H');
    $saludo = $hora < 12 ? 'Buenos días' : ($hora < 19 ? 'Buenas tardes' : 'Buenas noches');
@endphp

@section('contenido')
    <div class="encabezado">
        <div>
            <h1>{{ $saludo }}, {{ \Illuminate\Support\Str::of($usuario->nombre)->explode(' ')->reject(fn ($p) => str_ends_with($p, '.'))->first() }}</h1>
            <div class="sub">{{ ucfirst(now($zona)->locale('es')->isoFormat('dddd D [de] MMMM')) }} · {{ $usuario->empresa->nombre_comercial ?? $usuario->empresa->razon_social }}</div>
        </div>
        @if (isset($caja))
            <a href="{{ route('caja.index') }}" class="derecha etiqueta grande {{ $caja ? 'plan-aceptado_total' : 'gris' }}">{{ $caja ? 'Caja abierta' : 'Caja cerrada' }}</a>
        @endif
    </div>

    <div class="cifras">
        @isset($citas)
            <div class="cifra"><span>Citas de hoy</span><strong>{{ $citas->where('estado', '!=', 'cancelada')->count() }}</strong></div>
            @if ($misCitas !== null)
                <div class="cifra"><span>Mis pacientes hoy</span><strong>{{ $misCitas->where('estado', '!=', 'cancelada')->count() }}</strong></div>
            @endif
            <div class="cifra"><span>En sala de espera</span><strong>{{ $enEspera->count() }}</strong></div>
            <div class="cifra"><span>Atendidas</span><strong>{{ $citas->where('estado', 'atendida')->count() }}</strong></div>
        @endisset
        @isset($cobradoHoy)
            <div class="cifra"><span>Cobrado hoy</span><strong>{{ soles($cobradoHoy) }}</strong></div>
            <div class="cifra {{ $vencidoMonto > 0 ? 'deuda' : '' }}"><span>Cuotas vencidas</span><strong>{{ soles($vencidoMonto) }}</strong></div>
        @endisset
    </div>

    <div class="rejilla ancha-derecha">
        <div class="columna">
            @isset($proximas)
                <div class="tarjeta">
                    <div class="titulo-tarjeta"><h2>Agenda de hoy</h2><a class="boton sec chico derecha" href="{{ route('agenda.index') }}">Ver agenda</a></div>
                    @forelse ($proximas as $c)
                        <a class="fila-cita" href="{{ route('agenda.citas.show', $c) }}">
                            <span class="mono hora">{{ hora_local($c->inicia_en, 'H:i') }}</span>
                            <span class="quien-cita"><strong>{{ $c->paciente->nombreCompleto() }}</strong><span>{{ $c->profesional->nombreCompleto() }} · {{ $c->sillon->nombre }}{{ $c->motivo ? ' · '.$c->motivo : '' }}</span></span>
                            <span class="etiqueta estado-{{ $c->estado }}">{{ Cita::ESTADOS[$c->estado] }}</span>
                        </a>
                    @empty
                        <div class="vacio">No quedan citas pendientes para hoy.</div>
                    @endforelse
                </div>
            @endisset
            @if (! isset($proximas) && ! isset($cobradoHoy))
                <div class="tarjeta"><div class="vacio">Usa el menú superior para empezar.</div></div>
            @endif
        </div>
        <div class="columna">
            @isset($enEspera)
                <div class="tarjeta">
                    <div class="titulo-tarjeta"><h2>Sala de espera</h2><span class="etiqueta gris derecha">{{ $enEspera->count() }}</span></div>
                    @forelse ($enEspera as $c)
                        <a class="fila espera" href="{{ route('agenda.citas.show', $c) }}"><strong>{{ $c->paciente->nombreCompleto() }}</strong><span>Espera {{ $c->minutosDeEspera() }} min · {{ $c->sillon->nombre }}</span></a>
                    @empty
                        <div class="vacio chico">Nadie esperando.</div>
                    @endforelse
                </div>
            @endisset
            @isset($planesPorAceptar)
                <div class="tarjeta">
                    <div class="titulo-tarjeta"><h2>Presupuestos por aceptar</h2></div>
                    @forelse ($planesPorAceptar as $pl)
                        <a class="fila espera" href="{{ route('planes.show', $pl) }}"><strong>{{ $pl->historiaClinica->paciente->nombreCompleto() }}</strong><span>{{ $pl->titulo }}</span></a>
                    @empty
                        <div class="vacio chico">No hay presupuestos pendientes.</div>
                    @endforelse
                </div>
                @if ($vencidoPacientes > 0)
                    <div class="nota-ancha">{{ $vencidoPacientes }} {{ $vencidoPacientes === 1 ? 'paciente tiene' : 'pacientes tienen' }} cuotas vencidas por {{ soles($vencidoMonto) }}.</div>
                @endif
            @endisset
        </div>
    </div>
@endsection
