@extends('layout')
@section('titulo', 'Nueva orden de laboratorio')

@php use App\Domain\Laboratorio\Modelos\OrdenLaboratorio as O; @endphp

@section('contenido')
    <div class="migas"><a href="{{ route('laboratorio.index') }}">Laboratorio</a> / Nueva orden</div>
    <div class="encabezado"><div><h1>Nueva orden de laboratorio</h1>@if ($paciente)<div class="sub">{{ $paciente->nombreCompleto() }}</div>@endif</div></div>

    @if ($laboratorios->isEmpty())
        <div class="tarjeta"><div class="vacio">Antes registra al menos un laboratorio en <a href="{{ route('laboratorio.index') }}">Laboratorio</a>.</div></div>
    @else
    <div class="tarjeta">
        <form class="ficha" method="post" action="{{ route('laboratorio.store') }}" novalidate>
            @csrf
            @if ($paciente)
                <input type="hidden" name="paciente" value="{{ $paciente->uuid }}">
            @else
                <div @class(['campo', 'ancho', 'invalido' => $errors->has('paciente')])>
                    <label for="paciente">Paciente</label>
                    <select id="paciente" name="paciente" required onchange="location.href='{{ route('laboratorio.create') }}?paciente='+this.value">
                        <option value="">Elige un paciente</option>
                        @foreach ($pacientes as $p)<option value="{{ $p->uuid }}">{{ $p->nombreCompleto() }} · {{ $p->numero_documento }}</option>@endforeach
                    </select>
                    @error('paciente')<div class="error">{{ $message }}</div>@enderror
                </div>
            @endif
            <div @class(['campo', 'invalido' => $errors->has('laboratorio')])>
                <label for="laboratorio">Laboratorio</label>
                <select id="laboratorio" name="laboratorio" required>
                    @foreach ($laboratorios as $l)<option value="{{ $l->uuid }}" @selected(old('laboratorio') === $l->uuid)>{{ $l->razon_social }} · {{ $l->dias_entrega_promedio }} días</option>@endforeach
                </select>
            </div>
            <div @class(['campo', 'invalido' => $errors->has('tipo_trabajo')])>
                <label for="tipo_trabajo">Trabajo</label>
                <select id="tipo_trabajo" name="tipo_trabajo" required>
                    @foreach (O::TIPOS as $v => $t)<option value="{{ $v }}" @selected(old('tipo_trabajo') === $v)>{{ $t }}</option>@endforeach
                </select>
            </div>
            <div @class(['campo', 'invalido' => $errors->has('piezas_fdi')])>
                <label for="piezas_fdi">Piezas (FDI) <span class="opcional">opcional</span></label>
                <input id="piezas_fdi" name="piezas_fdi" value="{{ old('piezas_fdi') }}" placeholder="11, 21">
                @error('piezas_fdi')<div class="error">{{ $message }}</div>@enderror
            </div>
            <div class="campo"><label for="color_vita">Color <span class="opcional">opcional</span></label><input id="color_vita" name="color_vita" maxlength="10" value="{{ old('color_vita') }}" placeholder="A2"></div>
            <div @class(['campo', 'ancho', 'invalido' => $errors->has('especificaciones')])>
                <label for="especificaciones">Indicaciones para el laboratorio</label>
                <textarea id="especificaciones" name="especificaciones" rows="4" required>{{ old('especificaciones') }}</textarea>
                @error('especificaciones')<div class="error">{{ $message }}</div>@enderror
            </div>
            <div class="campo"><label for="prometido_para_el">Fecha prometida <span class="opcional">si no, según el laboratorio</span></label><input id="prometido_para_el" type="date" name="prometido_para_el" value="{{ old('prometido_para_el') }}"></div>
            <div class="campo"><label for="costo">Costo acordado ({{ config('agendadent.moneda') }}) <span class="opcional">opcional</span></label><input id="costo" type="number" step="0.01" min="0" name="costo" value="{{ old('costo') }}"></div>
            @if ($items->isNotEmpty())
                <div class="campo ancho">
                    <label for="plan_item">Tratamiento del plan <span class="opcional">para ver el margen</span></label>
                    <select id="plan_item" name="plan_item">
                        <option value="">Ninguno</option>
                        @foreach ($items as $i)<option value="{{ $i->id }}">{{ $i->servicio->nombre }}{{ $i->pieza_fdi ? ' · pieza '.$i->pieza_fdi : '' }} · {{ soles($i->subtotal()) }}</option>@endforeach
                    </select>
                </div>
            @endif
            <label class="casilla ancho"><input type="checkbox" name="enviar" value="1" checked> Marcar como enviada hoy</label>
            <div class="acciones"><button class="boton">Crear orden</button><a class="boton sec" href="{{ route('laboratorio.index') }}">Cancelar</a></div>
        </form>
    </div>
    @endif
@endsection
