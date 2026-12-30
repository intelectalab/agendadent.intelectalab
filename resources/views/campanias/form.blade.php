@extends('layout')
@section('titulo', 'Nueva campaña')

@php use App\Domain\Campanias\Modelos\Campania as C; @endphp

@section('contenido')
    <div class="migas"><a href="{{ route('campanias.index') }}">Campañas</a> / Nueva</div>
    <div class="encabezado"><div><h1>Nueva campaña</h1><div class="sub">Primero verás la lista completa, con quién queda fuera y por qué. Nada se envía hasta que lo confirmes.</div></div></div>

    <div class="tarjeta">
        <form class="ficha" method="post" action="{{ route('campanias.store') }}" novalidate>
            @csrf
            <div @class(['campo', 'ancho', 'invalido' => $errors->has('nombre')])><label for="nombre">Nombre</label><input id="nombre" name="nombre" maxlength="120" value="{{ old('nombre', 'Reactivación '.now(config('agendadent.zona_horaria'))->translatedFormat('F Y')) }}" required>@error('nombre')<div class="error">{{ $message }}</div>@enderror</div>
            <div class="campo"><label for="tipo">Tipo</label><select id="tipo" name="tipo">@foreach (C::TIPOS as $v => $t)<option value="{{ $v }}" @selected(old('tipo') === $v)>{{ $t }}</option>@endforeach</select></div>
            <div class="campo"><label for="canal">Cómo se envía</label><select id="canal" name="canal"><option value="whatsapp">WhatsApp automático</option><option value="whatsapp_manual" @selected(old('canal') === 'whatsapp_manual')>Desde el WhatsApp de recepción, uno por uno</option></select></div>
            <div class="campo ancho"><label>¿A quién le escribimos?</label></div>
            <div @class(['campo', 'invalido' => $errors->has('meses_sin_venir')])><label for="meses">No vienen hace (meses)</label><input id="meses" type="number" min="1" max="120" name="meses_sin_venir" value="{{ old('meses_sin_venir', 6) }}">@error('meses_sin_venir')<div class="error">{{ $message }}</div>@enderror</div>
            <div class="campo"><label>&nbsp;</label><label class="casilla"><input type="checkbox" name="plan_no_aceptado" value="1" @checked(old('plan_no_aceptado'))> Tienen un presupuesto sin aceptar (último año)</label></div>
            <div class="campo"><label>&nbsp;</label><label class="casilla"><input type="checkbox" name="tratamiento_pendiente" value="1" @checked(old('tratamiento_pendiente'))> Tienen tratamientos aceptados sin hacer</label></div>
            <div class="campo dos-campos"><div><label for="edad_min">Edad desde</label><input id="edad_min" type="number" min="0" max="120" name="edad_min" value="{{ old('edad_min') }}"></div><div><label for="edad_max">hasta</label><input id="edad_max" type="number" min="0" max="120" name="edad_max" value="{{ old('edad_max') }}"></div></div>
            <div class="acciones"><button class="boton">Ver la lista</button><a class="boton sec" href="{{ route('campanias.index') }}">Cancelar</a></div>
        </form>
    </div>
@endsection
