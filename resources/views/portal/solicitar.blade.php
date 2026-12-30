@extends('portal.layout')
@section('titulo', 'Pedir cita')

@php use App\Domain\Portal\Modelos\SolicitudCita as S; $z = config('agendadent.zona_horaria'); @endphp

@section('contenido')
    <div class="migas"><a href="{{ route('portal.inicio', $portalEmpresa->uuid) }}">Inicio</a> / Pedir una cita</div>
    <div class="tarjeta portal-caja ancha">
        <h1>Pedir una cita</h1>
        <p class="sub">Dinos cuándo te acomoda. La clínica revisa la agenda y te confirma el horario; hasta entonces no está reservada.</p>
        <form method="post" action="{{ route('portal.solicitar.guardar', $portalEmpresa->uuid) }}" class="ficha" novalidate>
            @csrf
            <div class="campo"><label for="sede">Sede</label><select id="sede" name="sede">@foreach ($sedes as $s)<option value="{{ $s->id }}">{{ $s->nombre }}</option>@endforeach</select></div>
            <div class="campo"><label for="profesional">Odontólogo <span class="opcional">si prefieres alguno</span></label><select id="profesional" name="profesional"><option value="">Cualquiera</option>@foreach ($profesionales as $p)<option value="{{ $p->uuid }}">{{ $p->nombreCompleto() }}</option>@endforeach</select></div>
            <div @class(['campo', 'invalido' => $errors->has('fecha_preferida')])><label for="fecha">Fecha que prefieres</label><input id="fecha" type="date" name="fecha_preferida" min="{{ now($z)->toDateString() }}" value="{{ old('fecha_preferida', now($z)->addDay()->toDateString()) }}">@error('fecha_preferida')<div class="error">{{ $message }}</div>@enderror</div>
            <div class="campo"><label for="franja">Horario</label><select id="franja" name="franja_preferida">@foreach (S::FRANJAS as $v => $t)<option value="{{ $v }}">{{ $t }}</option>@endforeach</select></div>
            <div @class(['campo', 'ancho', 'invalido' => $errors->has('motivo')])><label for="motivo">Motivo</label><input id="motivo" name="motivo" maxlength="255" value="{{ old('motivo') }}" placeholder="Control, limpieza, dolor de muela…">@error('motivo')<div class="error">{{ $message }}</div>@enderror</div>
            <div class="acciones"><button class="boton">Enviar solicitud</button></div>
        </form>
    </div>
@endsection
