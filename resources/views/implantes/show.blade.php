@extends('layout')
@section('titulo', 'Implantes')

@php use App\Domain\Implantes\Modelos\ImplanteColocado as I; use App\Domain\Implantes\Modelos\ImplanteControl as IC; @endphp

@section('contenido')
    <div class="migas">
        <a href="{{ route('pacientes.show', $paciente) }}">{{ $paciente->nombreCompleto() }}</a> /
        <a href="{{ route('atenciones.show', $atencion) }}">Atención del {{ hora_local($atencion->creado_en) }}</a>
    </div>
    <div class="encabezado">
        <div>
            <h1>Implantes</h1>
            <div class="sub">Marca, medidas y lote de cada implante. El lote es obligatorio: es lo que se consulta ante un retiro del fabricante.</div>
        </div>
        <div class="derecha">
            @if ($implantes->isNotEmpty())<a class="boton sec" href="{{ route('implantes.pasaporte', $paciente) }}" target="_blank">Pasaporte del implante</a>@endif
        </div>
    </div>
    @if ($errors->any())<div class="error-caja">{{ $errors->first() }}</div>@endif

    @forelse ($implantes as $im)
        <div class="tarjeta" style="margin-bottom:16px">
            <div class="titulo-tarjeta">
                <h2>Pieza {{ $im->pieza_fdi }} · {{ $im->marca }} {{ $im->sistema }}</h2>
                <span @class(['etiqueta', 'firmada' => $im->estado === 'cargado', 'borrador' => $im->estado === 'osteointegrando', 'rojo' => in_array($im->estado, ['fallido', 'explantado'])])>{{ I::ESTADOS[$im->estado] }}</span>
                @if ($editable && $im->atencion_id === $atencion->id)
                    <form class="derecha" method="post" action="{{ route('implantes.quitar', [$atencion, $im]) }}">@csrf @method('DELETE')<button class="boton sec chico">Quitar</button></form>
                @endif
            </div>
            <dl class="datos datos-2">
                <div><dt>Medidas</dt><dd class="mono">Ø {{ $im->diametro_mm }} × {{ $im->longitud_mm }} mm</dd></div>
                <div><dt>Lote</dt><dd class="mono"><strong>{{ $im->lote }}</strong></dd></div>
                <div><dt>Torque de inserción</dt><dd>{{ $im->torque_insercion_ncm !== null ? $im->torque_insercion_ncm.' Ncm' : '—' }} · carga {{ mb_strtolower(I::CARGAS[$im->tipo_carga]) }}</dd></div>
                <div><dt>Colocado</dt><dd>{{ $im->colocado_el->format('d/m/Y') }} por {{ $im->profesional->nombres }} {{ $im->profesional->apellidos }}{{ $im->injerto_oseo ? ' · injerto óseo' : '' }}{{ $im->membrana ? ' · membrana' : '' }}</dd></div>
                @if ($im->cargado_el)<div><dt>Cargado</dt><dd>{{ $im->cargado_el->format('d/m/Y') }}</dd></div>@endif
                @if ($im->falla_el)<div><dt>Falla</dt><dd>{{ $im->falla_el->format('d/m/Y') }}: {{ $im->motivo_falla }}</dd></div>@endif
            </dl>
            @if ($im->controles->isNotEmpty())
                <table>
                    <thead><tr><th>Control</th><th>Estabilidad</th><th>Sangrado</th><th class="num">Sondaje</th><th>Observaciones</th></tr></thead>
                    <tbody>@foreach ($im->controles as $c)<tr><td class="mono">{{ $c->fecha->format('d/m/Y') }}</td><td>{{ IC::ESTABILIDAD[$c->estabilidad] }}</td><td>{{ $c->sangrado_perimplantario ? 'Sí' : 'No' }}</td><td class="num">{{ $c->profundidad_sondaje_mm !== null ? $c->profundidad_sondaje_mm.' mm' : '—' }}</td><td>{{ $c->observaciones }}</td></tr>@endforeach</tbody>
                </table>
            @endif
            @if ($editable && $im->atencion_id !== $atencion->id && ! in_array($im->id, $controlesAqui) && ! in_array($im->estado, ['fallido', 'explantado']))
                <form method="post" action="{{ route('implantes.control', [$atencion, $im]) }}" class="fila-form">
                    @csrf
                    <div class="campo"><label>Estabilidad</label><select name="estabilidad">@foreach (IC::ESTABILIDAD as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select></div>
                    <div class="campo"><label>Sondaje (mm)</label><input type="number" min="0" max="15" name="profundidad_sondaje_mm"></div>
                    <label class="check"><input type="checkbox" name="sangrado_perimplantario" value="1"> Sangrado perimplantario</label>
                    <div class="campo" style="flex:1"><label>Observaciones</label><input name="observaciones"></div>
                    <button class="boton sec">Registrar control</button>
                </form>
            @endif
            @if ($puedeEstado && in_array($im->estado, ['osteointegrando', 'cargado']))
                <details class="fila-form detalles-estado">
                    <summary class="sub">Cambiar estado (carga, falla o explante)</summary>
                    <form method="post" action="{{ route('implantes.estado', $im) }}" class="fila-form" style="border:0;padding:10px 0 0">
                        @csrf
                        <div class="campo"><label>Nuevo estado</label><select name="estado">@if ($im->estado === 'osteointegrando')<option value="cargado">Cargado</option>@endif<option value="fallido">Fallido</option><option value="explantado">Explantado</option></select></div>
                        <div class="campo"><label>Fecha</label><input type="date" name="fecha" value="{{ now(config('agendadent.zona_horaria'))->toDateString() }}"></div>
                        <div class="campo" style="flex:1"><label>Motivo (si falló)</label><input name="motivo_falla"></div>
                        <button class="boton sec">Guardar</button>
                    </form>
                </details>
            @endif
        </div>
    @empty
        <div class="tarjeta vacio">El paciente no tiene implantes registrados.</div>
    @endforelse

    @if ($editable)
        <form method="post" action="{{ route('implantes.colocar', $atencion) }}" class="tarjeta ficha" style="margin-top:20px">
            @csrf
            <div class="titulo-tarjeta ancho"><h2>Registrar implante colocado en esta atención</h2></div>
            <div class="campo"><label>Pieza (posición)</label><input type="number" name="pieza_fdi" value="{{ old('pieza_fdi') }}" placeholder="36" required></div>
            <div class="campo"><label>Marca</label><input name="marca" value="{{ old('marca') }}" required></div>
            <div class="campo"><label>Sistema o plataforma</label><input name="sistema" value="{{ old('sistema') }}"></div>
            <div class="campo"><label>Lote</label><input name="lote" value="{{ old('lote') }}" required></div>
            <div class="campo"><label>Diámetro (mm)</label><input name="diametro_mm" inputmode="decimal" value="{{ old('diametro_mm') }}" placeholder="4.1" required></div>
            <div class="campo"><label>Longitud (mm)</label><input name="longitud_mm" inputmode="decimal" value="{{ old('longitud_mm') }}" placeholder="10" required></div>
            <div class="campo"><label>Torque de inserción (Ncm)</label><input type="number" name="torque_insercion_ncm" value="{{ old('torque_insercion_ncm') }}"></div>
            <div class="campo"><label>Carga</label><select name="tipo_carga">@foreach (I::CARGAS as $k => $v)<option value="{{ $k }}" @selected(old('tipo_carga', 'sin_definir') === $k)>{{ $v }}</option>@endforeach</select></div>
            <div class="campo"><label class="check"><input type="checkbox" name="injerto_oseo" value="1"> Injerto óseo</label><label class="check"><input type="checkbox" name="membrana" value="1"> Membrana</label></div>
            <div class="acciones"><button class="boton">Registrar implante</button></div>
        </form>
    @endif
@endsection
