@extends('layout')
@section('titulo', 'Aranceles y convenios')

@php use App\Domain\Convenios\Modelos\ListaPrecio; $hoy = now(config('agendadent.zona_horaria'))->toDateString(); @endphp

@section('contenido')
    <div class="encabezado">
        <div>
            <h1>Aranceles y convenios</h1>
            <div class="sub">Listas de precio, empresas y aseguradoras con las que la clínica tiene convenio</div>
        </div>
    </div>
    @if ($errors->any())<div class="error-caja">{{ $errors->first() }}</div>@endif

    <div class="tarjeta">
        <div class="titulo-tarjeta"><h2>Listas de precio</h2></div>
        @if ($listas->isEmpty())
            <div class="vacio">Sin listas todavía. Mientras no haya una, los planes usan el precio de cada servicio del catálogo.</div>
        @else
            <table>
                <thead><tr><th>Lista</th><th>Tipo</th><th>Vigencia</th><th class="num">Precios</th><th class="num">Convenios</th><th>Estado</th><th></th></tr></thead>
                <tbody>
                @foreach ($listas as $l)
                    <tr @class(['inactivo' => ! $l->activa])>
                        <td><a href="{{ route('convenios.lista', $l) }}"><strong>{{ $l->nombre }}</strong></a></td>
                        <td>{{ ListaPrecio::TIPOS[$l->tipo] }}</td>
                        <td class="mono">{{ $l->vigente_desde->format('d/m/Y') }} – {{ $l->vigente_hasta?->format('d/m/Y') ?? 'sin fin' }}</td>
                        <td class="num">{{ $l->items_count }}</td>
                        <td class="num">{{ $l->convenios_count }}</td>
                        <td><span @class(['etiqueta', 'firmada' => $l->vigenteEl($hoy), 'gris' => ! $l->vigenteEl($hoy)])>{{ $l->vigenteEl($hoy) ? 'Vigente' : ($l->activa ? 'Fuera de fecha' : 'Inactiva') }}</span></td>
                        <td class="num"><form method="post" action="{{ route('convenios.lista.estado', $l) }}">@csrf<button class="boton sec chico">{{ $l->activa ? 'Desactivar' : 'Activar' }}</button></form></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
            <p class="datos sub">Al presupuestar se toma primero la lista del convenio del paciente, luego la particular vigente y, si el procedimiento no está en ninguna, el precio del catálogo. Lo aceptado conserva su precio aunque la lista cambie.</p>
        @endif
        <form method="post" action="{{ route('convenios.listas.store') }}" class="ficha linea-form">
            @csrf
            <div class="campo"><label for="nombre">Nueva lista</label><input id="nombre" name="nombre" maxlength="120" required placeholder="Ej. Particular 2027" value="{{ old('nombre') }}"></div>
            <div class="campo"><label for="tipo">Tipo</label><select id="tipo" name="tipo">@foreach (ListaPrecio::TIPOS as $v => $t)<option value="{{ $v }}" @selected(old('tipo') === $v)>{{ $t }}</option>@endforeach</select></div>
            <div class="campo"><label for="desde">Desde</label><input id="desde" type="date" name="vigente_desde" required value="{{ old('vigente_desde', $hoy) }}"></div>
            <div class="campo"><label for="hasta">Hasta <span class="opcional">opcional</span></label><input id="hasta" type="date" name="vigente_hasta" value="{{ old('vigente_hasta') }}"></div>
            <div class="acciones"><button class="boton sec">Crear lista</button></div>
        </form>
    </div>

    <div class="rejilla ancha-derecha separada">
        <div class="tarjeta">
            <div class="titulo-tarjeta"><h2>Convenios</h2></div>
            @if ($convenios->isEmpty())
                <div class="vacio">Sin convenios. Todos los pacientes pagan precio particular.</div>
            @else
                <table>
                    <thead><tr><th>Convenio</th><th>Lista</th><th class="num">Pacientes</th><th>Vence</th><th></th></tr></thead>
                    <tbody>
                    @foreach ($convenios as $c)
                        <tr @class(['inactivo' => ! $c->vigenteEl($hoy)])>
                            <td><strong>{{ $c->nombre }}</strong><span class="sub bloque">{{ ListaPrecio::TIPOS[$c->tipo] }}{{ $c->ruc ? ' · RUC '.$c->ruc : '' }}{{ $c->contacto ? ' · '.$c->contacto : '' }}{{ $c->telefono ? ' · '.$c->telefono : '' }}</span></td>
                            <td>{{ $c->lista->nombre }}</td>
                            <td class="num">{{ $c->pacientes_count }}</td>
                            <td class="mono">{{ $c->vigente_hasta?->format('d/m/Y') ?? '—' }}</td>
                            <td class="num"><form method="post" action="{{ route('convenios.estado', $c) }}">@csrf<button class="boton sec chico">{{ $c->activo ? 'Desactivar' : 'Activar' }}</button></form></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            @endif
        </div>
        <div class="tarjeta">
            <div class="titulo-tarjeta"><h2>Registrar convenio</h2></div>
            @if ($listas->where('tipo', '!=', 'particular')->isEmpty())
                <div class="vacio">Primero crea una lista de tipo convenio, EPS o IAFAS con sus precios.</div>
            @else
                <form method="post" action="{{ route('convenios.store') }}" class="ficha">
                    @csrf
                    <div class="campo ancho"><label for="c-nombre">Empresa o aseguradora</label><input id="c-nombre" name="nombre" maxlength="150" required value="{{ old('nombre') }}"></div>
                    <div class="campo"><label for="c-tipo">Tipo</label><select id="c-tipo" name="tipo"><option value="convenio_corporativo">Convenio corporativo</option><option value="eps">EPS</option><option value="iafas">IAFAS</option></select></div>
                    <div class="campo"><label for="c-lista">Lista de precios</label><select id="c-lista" name="lista">@foreach ($listas->where('tipo', '!=', 'particular') as $l)<option value="{{ $l->uuid }}">{{ $l->nombre }}</option>@endforeach</select></div>
                    <div class="campo"><label for="c-ruc">RUC <span class="opcional">opcional</span></label><input id="c-ruc" name="ruc" maxlength="11" inputmode="numeric" value="{{ old('ruc') }}"></div>
                    <div class="campo"><label for="c-vence">Vigente hasta <span class="opcional">opcional</span></label><input id="c-vence" type="date" name="vigente_hasta" value="{{ old('vigente_hasta') }}"></div>
                    <div class="campo"><label for="c-contacto">Contacto <span class="opcional">opcional</span></label><input id="c-contacto" name="contacto" maxlength="120" value="{{ old('contacto') }}"></div>
                    <div class="campo"><label for="c-tel">Teléfono <span class="opcional">opcional</span></label><input id="c-tel" name="telefono" maxlength="20" value="{{ old('telefono') }}"></div>
                    <div class="acciones"><button class="boton sec">Guardar convenio</button></div>
                </form>
            @endif
        </div>
    </div>

    <div class="tarjeta">
        <div class="titulo-tarjeta"><h2>Aviso de tratamiento adelantado sin pago</h2></div>
        <form method="post" action="{{ route('convenios.umbral') }}" class="ficha linea-form">
            @csrf
            <div class="campo"><label for="umbral">Avisar cuando lo hecho supere a lo pagado en más de</label><input id="umbral" type="number" name="umbral" min="1" max="100" step="1" value="{{ $umbral !== null ? (float) $umbral : '' }}" placeholder="Sin aviso"></div>
            <div class="acciones"><button class="boton sec">Guardar</button></div>
        </form>
        <p class="datos sub">Puntos porcentuales entre el avance clínico y el pagado de un plan. El aviso aparece en el plan y al agendar la siguiente sesión; no impide atender. Déjalo vacío para no avisar.</p>
    </div>
@endsection
