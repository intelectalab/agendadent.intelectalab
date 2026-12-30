@extends('layout')
@section('titulo', 'Orden '.$orden->numero)

@php use App\Domain\Laboratorio\Modelos\OrdenLaboratorio as O; use App\Domain\Gastos\Modelos\Gasto; $siguientes = O::TRANSICIONES[$orden->estado] ?? []; @endphp

@section('contenido')
    <div class="migas"><a href="{{ route('laboratorio.index') }}">Laboratorio</a> / {{ $orden->numero }}</div>
    <div class="encabezado">
        <div>
            <h1>{{ O::TIPOS[$orden->tipo_trabajo] }}{{ $orden->piezas_fdi ? ' · piezas '.$orden->piezas_fdi : '' }}</h1>
            <div class="sub">{{ $orden->numero }} · <a href="{{ route('pacientes.show', $orden->paciente) }}">{{ $orden->paciente->nombreCompleto() }}</a> · {{ $orden->laboratorio->razon_social }}</div>
        </div>
        <span class="etiqueta derecha {{ in_array($orden->estado, ['recibida', 'probada', 'instalada']) ? 'firmada' : (in_array($orden->estado, ['anulada', 'reenviada']) ? 'gris' : '') }}">{{ O::ESTADOS[$orden->estado] }}</span>
    </div>
    @if ($errors->any())<div class="error-caja">{{ $errors->first() }}</div>@endif
    @if ($orden->atrasada())<div class="error-caja">El laboratorio prometió este trabajo para el {{ $orden->prometido_para_el->format('d/m/Y') }} y aún no llega.</div>@endif

    <div class="cifras">
        <div class="cifra"><span>Enviado</span><strong>{{ $orden->enviado_el?->format('d/m/Y') ?? '—' }}</strong></div>
        <div class="cifra"><span>Prometido</span><strong>{{ $orden->prometido_para_el?->format('d/m/Y') ?? '—' }}</strong></div>
        <div class="cifra"><span>Recibido</span><strong>{{ $orden->recibido_el?->format('d/m/Y') ?? '—' }}</strong></div>
        <div class="cifra"><span>Costo</span><strong>{{ $orden->costo !== null ? soles($orden->costo) : '—' }}</strong></div>
        @if ($orden->margen() !== null)<div class="cifra"><span>Margen sobre el plan</span><strong>{{ soles($orden->margen()) }}</strong></div>@endif
    </div>

    <div class="rejilla dos-iguales">
        <div class="tarjeta">
            <div class="titulo-tarjeta"><h2>Indicaciones</h2></div>
            <p class="datos" style="white-space:pre-line">{{ $orden->especificaciones }}</p>
            @if ($orden->color_vita)<p class="datos"><strong>Color:</strong> {{ $orden->color_vita }}</p>@endif
            @if ($orden->planItem)<p class="datos"><strong>Tratamiento del plan:</strong> {{ $orden->planItem->servicio->nombre }} · {{ soles($orden->planItem->subtotal()) }}</p>@endif
            @if ($orden->reenvioDe)<p class="datos"><strong>Reenvío de</strong> <a href="{{ route('laboratorio.show', $orden->reenvioDe) }}">{{ $orden->reenvioDe->numero }}</a>: {{ $orden->motivo_reenvio }}</p>@endif
            @foreach ($reenvios as $r)<p class="datos">Se reenvió como <a href="{{ route('laboratorio.show', $r) }}">{{ $r->numero }}</a>.</p>@endforeach

            @if ($siguientes)
                <form method="post" action="{{ route('laboratorio.estado', $orden) }}" class="fila-form">
                    @csrf
                    <div class="campo"><label>Pasar a</label><select name="estado">@foreach (array_diff($siguientes, ['reenviada']) as $e)<option value="{{ $e }}">{{ O::ESTADOS[$e] }}</option>@endforeach</select></div>
                    <div class="campo"><label>Fecha</label><input type="date" name="fecha" value="{{ now(config('agendadent.zona_horaria'))->toDateString() }}"></div>
                    <div class="campo" style="flex:1"><label>Nota <span class="opcional">obligatoria si se anula</span></label><input name="nota" maxlength="1000"></div>
                    <button class="boton sec">Guardar</button>
                </form>
            @endif
            @if (in_array('reenviada', $siguientes, true))
                <form method="post" action="{{ route('laboratorio.reenviar', $orden) }}" class="fila-form">
                    @csrf
                    <div class="campo" style="flex:1"><label>¿No sirvió? Qué hay que corregir</label><input name="motivo" required maxlength="1000"></div>
                    <div class="campo" style="max-width:130px"><label>Costo extra</label><input type="number" step="0.01" min="0" name="costo" value="0"></div>
                    <button class="boton sec">Reenviar</button>
                </form>
            @endif
        </div>

        <div class="tarjeta">
            <div class="titulo-tarjeta"><h2>Instalación</h2></div>
            @if ($cita)
                <p class="datos">Cita de instalación el <a href="{{ route('agenda.citas.show', $cita) }}">{{ $cita->inicia_en->timezone(config('agendadent.zona_horaria'))->format('d/m/Y H:i') }}</a>.</p>
            @elseif (in_array($orden->estado, ['recibida', 'probada'], true))
                <div class="datos"><p style="margin-top:0">El trabajo ya llegó. Agenda la cita para colocarlo.</p>
                <a class="boton" href="{{ route('agenda.citas.create', ['paciente' => $orden->paciente->uuid, 'orden' => $orden->uuid, 'motivo' => 'Instalación: '.O::TIPOS[$orden->tipo_trabajo]]) }}">Agendar instalación</a></div>
            @elseif ($orden->estado === 'instalada')
                <p class="datos">Instalado el {{ $orden->instalado_el?->format('d/m/Y') }}.</p>
            @else
                <p class="datos sub">La cita de instalación se puede agendar cuando el trabajo esté recibido.</p>
            @endif

            <div class="titulo-tarjeta" style="border-top:1px solid var(--linea)"><h2>Pago al laboratorio</h2></div>
            @if ($orden->gasto_id)
                <p class="datos">Registrado en gastos{{ $orden->comprobante_proveedor ? ' con comprobante '.$orden->comprobante_proveedor : '' }}.</p>
            @elseif (! $orden->recibido_el)
                <p class="datos sub">El gasto se registra cuando llega el trabajo.</p>
            @elseif (auth()->user()->tienePermiso('registrar_gastos'))
                <form method="post" action="{{ route('laboratorio.gasto', $orden) }}" class="ficha">
                    @csrf
                    <div class="campo"><label>Comprobante</label><select name="tipo_comprobante">@foreach (array_intersect_key(Gasto::COMPROBANTES, array_flip(['factura', 'boleta', 'recibo_honorarios', 'sin_comprobante'])) as $v => $t)<option value="{{ $v }}">{{ $t }}</option>@endforeach</select></div>
                    <div class="campo dos-campos"><div><label>Serie</label><input name="serie" maxlength="4"></div><div><label>Número</label><input name="numero" maxlength="12"></div></div>
                    <div class="campo"><label>Subtotal</label><input type="number" step="0.01" min="0" name="subtotal" value="{{ $orden->costo }}" required></div>
                    <div class="campo"><label>IGV <span class="opcional">según el comprobante</span></label><input type="number" step="0.01" min="0" name="igv" value="0"></div>
                    <div class="campo"><label>Forma de pago</label><select name="forma_pago">@foreach (Gasto::FORMAS_PAGO as $v => $t)<option value="{{ $v }}" @selected($v === 'transferencia')>{{ $t }}</option>@endforeach</select></div>
                    <label class="casilla"><input type="checkbox" name="pagado" value="1"> Ya se pagó</label>
                    <div class="acciones"><button class="boton sec">Registrar gasto</button></div>
                </form>
            @endif
        </div>
    </div>

    <div class="tarjeta">
        <div class="titulo-tarjeta"><h2>Historial de la orden</h2></div>
        <table>
            <thead><tr><th>Fecha</th><th>Cambio</th><th>Quién</th><th>Nota</th></tr></thead>
            <tbody>
            @foreach ($orden->eventos as $e)
                <tr><td>{{ $e->ocurrio_en->timezone(config('agendadent.zona_horaria'))->format('d/m/Y H:i') }}</td><td>{{ $e->estado_anterior ? O::ESTADOS[$e->estado_anterior].' → ' : '' }}{{ O::ESTADOS[$e->estado_nuevo] }}</td><td>{{ $e->usuario->nombre }}</td><td>{{ $e->nota }}</td></tr>
            @endforeach
            </tbody>
        </table>
    </div>
@endsection
