@extends('layout')
@section('titulo', 'Inicio')

@php
    use App\Domain\Agenda\Modelos\Cita;
    $hora = (int) now($zona)->format('H');
    $saludo = $hora < 12 ? 'Buenos días' : ($hora < 19 ? 'Buenas tardes' : 'Buenas noches');
@endphp

@section('contenido')
    <section class="bienvenida">
        <span class="orbe a"></span><span class="orbe b"></span><span class="rejilla-deco"></span>
        <div class="bienvenida-texto">
            <span class="bienvenida-fecha">{{ ucfirst(now($zona)->locale('es')->isoFormat('dddd D [de] MMMM')) }} · {{ $usuario->empresa->nombre_comercial ?? $usuario->empresa->razon_social }}</span>
            <h1>{{ $saludo }}, <em>{{ \Illuminate\Support\Str::of($usuario->nombre)->explode(' ')->reject(fn ($p) => str_ends_with($p, '.'))->first() }}</em></h1>
            <p>{{ isset($citas) ? 'Así va el día en la clínica.' : 'Este es tu resumen de hoy.' }}</p>
        </div>
        <div class="bienvenida-acciones">
            @if (isset($caja))
                <a href="{{ route('caja.index') }}" class="bienvenida-caja {{ $caja ? 'abierta' : '' }}"><i></i>{{ $caja ? 'Caja abierta' : 'Caja cerrada' }}</a>
            @endif
            @if ($usuario->tienePermiso('ver_agenda'))<a class="boton" href="{{ route('agenda.index') }}">@include('partes.icono', ['n' => 'agenda']) Agenda</a>@endif
            @if ($usuario->tienePermiso('registrar_paciente'))<a class="boton cristal" href="{{ route('pacientes.create') }}">@include('partes.icono', ['n' => 'pacientes']) Nuevo paciente</a>@endif
        </div>
    </section>

    <div class="cifras con-icono">
        @isset($citas)
            <div class="cifra"><i>@include('partes.icono', ['n' => 'agenda'])</i><span>Citas de hoy</span><strong>{{ $citas->where('estado', '!=', 'cancelada')->count() }}</strong></div>
            @if ($misCitas !== null)
                <div class="cifra"><i>@include('partes.icono', ['n' => 'pacientes'])</i><span>Mis pacientes hoy</span><strong>{{ $misCitas->where('estado', '!=', 'cancelada')->count() }}</strong></div>
            @endif
            <div class="cifra"><i>@include('partes.icono', ['n' => 'controles'])</i><span>En sala de espera</span><strong>{{ $enEspera->count() }}</strong></div>
            <div class="cifra"><i>@include('partes.icono', ['n' => 'ok'])</i><span>Atendidas</span><strong>{{ $citas->where('estado', 'atendida')->count() }}</strong></div>
        @endisset
        @isset($cobradoHoy)
            <div class="cifra"><i>@include('partes.icono', ['n' => 'caja'])</i><span>Cobrado hoy</span><strong>{{ soles($cobradoHoy) }}</strong></div>
            <div class="cifra {{ $vencidoMonto > 0 ? 'deuda' : '' }}"><i>@include('partes.icono', ['n' => 'reportes'])</i><span>Cuotas vencidas</span><strong>{{ soles($vencidoMonto) }}</strong></div>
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
            @isset($siguientes)
                <div class="tarjeta">
                    <div class="titulo-tarjeta"><h2>Próximos días</h2></div>
                    @forelse ($siguientes as $c)
                        <a class="fila-cita" href="{{ route('agenda.citas.show', $c) }}">
                            <span class="mono hora fecha-corta">{{ hora_local($c->inicia_en, 'd/m') }}<small>{{ hora_local($c->inicia_en, 'H:i') }}</small></span>
                            <span class="quien-cita"><strong>{{ $c->paciente->nombreCompleto() }}</strong><span>{{ $c->profesional->nombreCompleto() }}{{ $c->motivo ? ' · '.$c->motivo : '' }}</span></span>
                            <span class="etiqueta estado-{{ $c->estado }}">{{ Cita::ESTADOS[$c->estado] }}</span>
                        </a>
                    @empty
                        <div class="vacio">No hay citas en los próximos días.</div>
                    @endforelse
                </div>
            @endisset
            @if (! isset($proximas) && ! isset($cobradoHoy))
                <div class="tarjeta"><div class="vacio">Usa el menú superior para empezar.</div></div>
            @endif
        </div>
        <div class="columna">
            @if (isset($vencidoPacientes) && $vencidoPacientes > 0)
                <div class="nota-ancha">{{ $vencidoPacientes }} {{ $vencidoPacientes === 1 ? 'paciente tiene' : 'pacientes tienen' }} cuotas vencidas por {{ soles($vencidoMonto) }}.</div>
            @endif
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
            @endisset
        </div>
    </div>
@endsection
