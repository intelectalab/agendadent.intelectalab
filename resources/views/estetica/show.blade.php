@extends('layout')
@section('titulo', 'Estética facial')

@php use App\Domain\Estetica\Modelos\SesionEstetica as SE; @endphp

@section('contenido')
    <div class="migas">
        <a href="{{ route('pacientes.show', $paciente) }}">{{ $paciente->nombreCompleto() }}</a> /
        <a href="{{ route('atenciones.show', $atencion) }}">Atención del {{ hora_local($atencion->creado_en) }}</a>
    </div>
    <div class="encabezado">
        <div>
            <h1>Estética facial</h1>
            <div class="sub">Cada sesión exige el consentimiento firmado de esta atención, y cada inyectable su lote. El stock se descuenta al registrar.</div>
        </div>
    </div>
    @if ($errors->any())<div class="error-caja">{{ $errors->first() }}</div>@endif

    @foreach ($sesiones as $s)
        <div class="tarjeta" style="margin-bottom:16px">
            <div class="titulo-tarjeta"><h2>{{ $s->servicio->nombre }} · {{ SE::ZONAS[$s->zona] }}</h2><span class="sub derecha">{{ $s->tecnica }}</span></div>
            <table>
                <thead><tr><th>Producto</th><th>Lote</th><th>Vence</th><th class="num">Cantidad</th></tr></thead>
                <tbody>
                @forelse ($s->insumos as $i)
                    <tr><td>{{ $i->producto->nombre }}</td><td class="mono"><strong>{{ $i->lote->numero_lote }}</strong></td><td class="mono">{{ $i->lote->vence_el?->format('d/m/Y') ?? '—' }}</td><td class="num mono">{{ rtrim(rtrim($i->cantidad, '0'), '.') }} {{ $i->unidad }}</td></tr>
                @empty
                    <tr><td colspan="4" class="sub">Sin insumos.</td></tr>
                @endforelse
                </tbody>
            </table>
            @if ($s->observaciones)<p class="datos">{{ $s->observaciones }}</p>@endif
        </div>
        @include('partes.campos-propios', ['ambito' => 'sesion_estetica', 'entidad' => $s, 'bloqueado' => $atencion->estaFirmada(), 'permiso' => 'registrar_atencion'])
    @endforeach

    @if ($editable)
        @if ($consentimientos->isEmpty())
            <div class="tarjeta bloqueado"><strong>Falta el consentimiento.</strong> Registra en la atención el consentimiento firmado por el paciente; después podrás registrar la sesión.
                <p><a class="boton sec" href="{{ route('atenciones.show', $atencion) }}">Ir a la atención</a></p></div>
        @else
            <form method="post" action="{{ route('estetica.registrar', $atencion) }}" class="tarjeta ficha">
                @csrf
                <div class="titulo-tarjeta ancho"><h2>Registrar sesión</h2></div>
                <div class="campo"><label>Procedimiento</label><select name="servicio">@foreach ($servicios as $sv)<option value="{{ $sv->uuid }}">{{ $sv->nombre }}</option>@endforeach</select></div>
                <div class="campo"><label>Consentimiento</label><select name="consentimiento">@foreach ($consentimientos as $c)<option value="{{ $c->uuid }}">{{ $c->plantilla->titulo }} · {{ hora_local($c->creado_en) }}</option>@endforeach</select></div>
                <div class="campo"><label>Zona</label><select name="zona">@foreach (SE::ZONAS as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select></div>
                <div class="campo"><label>Técnica</label><input name="tecnica" value="{{ old('tecnica') }}"></div>
                <div class="ancho">
                    <label>Insumos aplicados</label>
                    <table class="tabla-conductos">
                        <thead><tr><th>Producto y lote</th><th>Cantidad</th><th>Unidad</th></tr></thead>
                        <tbody>
                        @for ($n = 0; $n < 3; $n++)
                            <tr>
                                <td><select name="insumos[{{ $n }}][lote]"><option value="">—</option>@foreach ($lotes as $l)<option value="{{ $l->id }}">{{ $l->producto->nombre }} · lote {{ $l->numero_lote ?? 'sin número' }} · {{ rtrim(rtrim($l->cantidad_disponible, '0'), '.') }} disp.{{ $l->vence_el ? ' · vence '.$l->vence_el->format('d/m/Y') : '' }}</option>@endforeach</select></td>
                                <td><input name="insumos[{{ $n }}][cantidad]" inputmode="decimal"></td>
                                <td><select name="insumos[{{ $n }}][unidad]"><option value="ui">UI</option><option value="ml">ml</option></select></td>
                            </tr>
                        @endfor
                        </tbody>
                    </table>
                </div>
                <div class="campo ancho"><label>Observaciones</label><textarea name="observaciones">{{ old('observaciones') }}</textarea></div>
                <div class="acciones"><button class="boton">Registrar sesión</button></div>
            </form>
        @endif
    @elseif ($sesiones->isEmpty())
        <div class="tarjeta vacio">Esta atención no tiene sesiones de estética.</div>
    @endif
@endsection
