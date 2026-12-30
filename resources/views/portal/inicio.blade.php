@extends('portal.layout')
@section('titulo', 'Inicio')

@php use App\Domain\Portal\Modelos\SolicitudCita as S; $e = $portalEmpresa->uuid; @endphp

@section('contenido')
    <div class="encabezado">
        <div><h1>Hola, {{ strtok($paciente->nombres, ' ') }}</h1><div class="sub">{{ $clinicaPortal }}</div></div>
        <a class="boton derecha" href="{{ route('portal.solicitar', $e) }}">Pedir una cita</a>
    </div>

    @if ($formularios->isNotEmpty())
        <div class="tarjeta alertas-equipo">
            @foreach ($formularios as $f)<div class="aviso-linea"><span class="punto atento"></span>Completa tu <a href="{{ route('portal.formulario', [$e, $f]) }}"><strong>{{ $f->nombre }}</strong></a> antes de tu próxima visita.</div>@endforeach
        </div>
    @endif

    <div class="rejilla dos-iguales">
        <div class="tarjeta">
            <div class="titulo-tarjeta"><h2>Tus próximas citas</h2></div>
            @forelse ($citas as $c)
                <div class="asunto"><div><strong>{{ ucfirst($c->inicia_en->timezone($zona)->translatedFormat('l j \d\e F')) }} · {{ $c->inicia_en->timezone($zona)->format('H:i') }}</strong><span class="sub bloque">{{ $c->profesional->nombreCompleto() }} · {{ $c->sillon->sede->nombre }}{{ $c->sillon->sede->direccion ? ' · '.$c->sillon->sede->direccion : '' }}</span></div><span class="etiqueta {{ $c->estado === 'confirmada' ? 'firmada' : '' }}">{{ $c->estado === 'confirmada' ? 'Confirmada' : 'Programada' }}</span></div>
            @empty
                <div class="vacio">No tienes citas programadas.</div>
            @endforelse
            @foreach ($solicitudes as $s)
                <div class="asunto"><div><strong>Pediste cita para el {{ $s->fecha_preferida->format('d/m/Y') }}</strong><span class="sub bloque">{{ S::FRANJAS[$s->franja_preferida] }} · {{ $s->sede->nombre }}{{ $s->respuesta ? ' · '.$s->respuesta : '' }}</span></div>
                    <div>@if ($s->estado === 'pendiente')<form method="post" action="{{ route('portal.solicitud.cancelar', [$e, $s]) }}" style="display:inline">@csrf<button class="boton sec chico">Cancelar</button></form>@endif <span class="etiqueta {{ ['pendiente' => '', 'confirmada' => 'firmada', 'rechazada' => 'roja', 'caducada' => 'gris', 'cancelada' => 'gris'][$s->estado] }}">{{ S::ESTADOS[$s->estado] }}</span></div></div>
            @endforeach
        </div>
        <div class="tarjeta">
            <div class="titulo-tarjeta"><h2>Tu cuenta</h2></div>
            <div class="datos">
                <dt>Saldo pendiente</dt>
                <dd class="monto-grande {{ $saldo > 0 ? 'deuda' : '' }}">{{ soles($saldo) }}</dd>
                @if ($proximaCuota)<dt>Próxima cuota</dt><dd>{{ soles($proximaCuota->monto) }} · vence el {{ $proximaCuota->vence_el->format('d/m/Y') }}</dd>@endif
            </div>
            @if ($pagos->isNotEmpty())
                <div class="lista-corta">
                    @foreach ($pagos as $p)<a href="{{ route('portal.constancia', [$e, $p]) }}"><span class="mono">{{ $p->recibido_en->timezone($zona)->format('d/m/Y') }}</span> <span>Constancia N.º {{ $p->numero_constancia }}</span> <strong class="mono">{{ soles($p->monto) }}</strong></a>@endforeach
                </div>
            @endif
        </div>
    </div>
@endsection
