@extends('layout')
@section('titulo', $plan->titulo)

@php
    use App\Domain\Cobranza\Modelos\{PlanTratamiento, PlanItem, Cuota};
    $u = auth()->user();
    $pagado = $plan->pagado();
    $conReceta = \App\Domain\Inventario\Modelos\ServicioInsumo::whereIn('servicio_id', $plan->items->pluck('procedimiento_id'))->distinct()->pluck('servicio_id')->all();
@endphp

@section('contenido')
    <div class="migas"><a href="{{ route('pacientes.index') }}">Pacientes</a> › <a href="{{ route('pacientes.show', $paciente) }}">{{ $paciente->nombreCompleto() }}</a> › Plan de tratamiento</div>
    <div class="encabezado">
        <div>
            <h1>{{ $plan->titulo }}</h1>
            <div class="sub">{{ $plan->etiqueta_alternativa ? $plan->etiqueta_alternativa.' · ' : '' }}Versión {{ $plan->version }} · {{ $paciente->nombreCompleto() }}{{ $plan->profesional ? ' · '.$plan->profesional->nombreCompleto() : '' }}</div>
        </div>
        <span class="etiqueta grande plan-{{ $plan->estado }} derecha">{{ PlanTratamiento::ESTADOS[$plan->estado] }}</span>
    </div>

    @if ($errors->any())<div class="error-caja">{{ $errors->first() }}</div>@endif

    <div class="cifras">
        <div class="cifra"><span>Presupuesto{{ $plan->estaAceptado() ? ' aceptado' : '' }}</span><strong>{{ soles($plan->totalPresupuesto()) }}</strong></div>
        @if ($plan->estaAceptado() || $plan->estado === 'anulado')
            <div class="cifra"><span>Pagado</span><strong>{{ soles($pagado) }}</strong></div>
            <div class="cifra {{ $plan->saldo() > 0 ? 'deuda' : '' }}"><span>Saldo</span><strong>{{ soles($plan->saldo()) }}</strong></div>
        @endif
        @if ($plan->vigente_hasta && $plan->esEditable())
            <div class="cifra"><span>Vigente hasta</span><strong>{{ $plan->vigente_hasta->format('d/m/Y') }}</strong></div>
        @endif
    </div>

    @if ($adelanto = $plan->adelantoClinico())
        <div class="aviso-adelanto">Lo ejecutado va {{ number_format($adelanto, 1) }} puntos por delante de lo pagado. Es un aviso: la decisión de seguir atendiendo es de la clínica.</div>
    @endif

    @if ($plan->estaAceptado() && $plan->avanceClinico() !== null)
        <div class="tarjeta">
            <div class="titulo-tarjeta"><h2>Avance del plan</h2></div>
            <div class="avance">
                <span>Clínico</span><div class="barra"><span style="width:{{ min(100, $plan->avanceClinico()) }}%"></span></div><strong class="mono num">{{ $plan->avanceClinico() }} %</strong>
                <span>Pagado</span><div class="barra financiero"><span style="width:{{ min(100, $plan->avanceFinanciero()) }}%"></span></div><strong class="mono num">{{ $plan->avanceFinanciero() }} %</strong>
            </div>
        </div>
    @endif

    @php $alternativas = $plan->alternativas(); @endphp
    @if ($alternativas->count() > 1 || ($plan->esEditable() && $u->tienePermiso('crear_plan')))
        <div class="tarjeta">
            <div class="titulo-tarjeta"><h2>{{ $alternativas->count() > 1 ? 'Opciones ofrecidas al paciente' : 'Ofrecer otra opción' }}</h2></div>
            @if ($alternativas->count() > 1)
                <div class="alternativas">
                    @foreach ($alternativas as $alt)
                        <a href="{{ route('planes.show', $alt) }}" @class(['alternativa', 'actual' => $alt->id === $plan->id, 'descartada' => $alt->estado === 'descartada'])>
                            <span class="sub">{{ $alt->etiqueta_alternativa }}</span>
                            <strong class="monto mono">{{ soles($alt->totalPresupuesto()) }}</strong>
                            <span>{{ $alt->items->count() }} procedimientos · {{ $alt->sesionesPrevistas() }} sesiones previstas</span>
                            <span><span class="etiqueta plan-{{ $alt->estado }}">{{ PlanTratamiento::ESTADOS[$alt->estado] }}</span></span>
                            <ul>@foreach ($alt->items->take(4) as $it)<li>{{ $it->servicio->nombre }}{{ $it->pieza_fdi ? ' · '.$it->pieza_fdi : '' }}</li>@endforeach @if ($alt->items->count() > 4)<li>y {{ $alt->items->count() - 4 }} más</li>@endif</ul>
                        </a>
                    @endforeach
                </div>
                <p class="datos sub">Al aceptar una opción, las demás quedan descartadas y se conservan como constancia de lo ofrecido.</p>
            @endif
            @if ($plan->esEditable() && $u->tienePermiso('crear_plan'))
                <form method="post" action="{{ route('planes.alternativa', $plan) }}" class="ficha linea-form">
                    @csrf
                    @unless ($plan->grupo_alternativas_id)
                        <div class="campo"><label for="etiqueta_actual">Nombre de esta opción</label><input id="etiqueta_actual" name="etiqueta_actual" maxlength="80" required placeholder="Opción A · prótesis fija"></div>
                    @endunless
                    <div class="campo"><label for="etiqueta_nueva">Nombre de la nueva opción</label><input id="etiqueta_nueva" name="etiqueta_nueva" maxlength="80" required placeholder="Opción {{ chr(65 + $alternativas->count()) }} · implante"></div>
                    <div class="acciones"><button class="boton sec">Crear alternativa</button></div>
                </form>
            @endif
        </div>
    @endif

    <div class="tarjeta">
        <div class="titulo-tarjeta">
            <h2>Procedimientos</h2>
            @if ($plan->esEditable() && $u->tienePermiso('crear_plan'))
                <a class="boton sec chico derecha" href="{{ route('planes.edit', $plan) }}">Editar</a>
            @endif
        </div>
        <table>
            <thead><tr><th>Procedimiento</th><th>Pieza</th><th class="num">Cant.</th><th class="num">Precio unit.</th><th class="num">Subtotal</th><th>Estado</th></tr></thead>
            <tbody>
            @foreach ($plan->items as $item)
                <tr @class(['inactivo' => in_array($item->estado, ['rechazado', 'anulado'])])>
                    <td>{{ $item->servicio->nombre }}</td>
                    <td class="mono">{{ $item->pieza_fdi ?? '—' }}</td>
                    <td class="num mono">{{ $item->cantidad }}</td>
                    <td class="num mono">{{ soles($item->precio_unitario) }}</td>
                    <td class="num mono">{{ soles($item->subtotal()) }}</td>
                    <td style="white-space:nowrap">
                        <span class="etiqueta {{ $item->estado === 'rechazado' ? 'gris' : ($item->estado === 'ejecutado' ? 'firmada' : '') }}">{{ PlanItem::ESTADOS[$item->estado] }}</span>
                        @if ($item->estado === 'ejecutado')<span class="sub bloque">{{ $item->ejecutado_en?->timezone(config('agendadent.zona_horaria'))->format('d/m/Y') }} · {{ $item->ejecutadoPor?->nombres }}</span>@endif
                        @if ($item->estado === 'ejecutado' && ! $item->insumos_registrados_en && in_array($item->procedimiento_id, $conReceta, true) && $u->tienePermiso('registrar_atencion'))<a class="sub bloque" href="{{ route('planes.items.insumos', [$plan, $item->id]) }}">Descontar insumos</a>@endif
                        @if ($item->estado === 'aceptado' && $plan->estaAceptado() && $u->tienePermiso('registrar_atencion'))
                            <details class="anular ejecutar">
                                <summary class="boton sec chico">Marcar hecho</summary>
                                <form method="post" action="{{ route('planes.items.ejecutar', [$plan, $item->id]) }}">
                                    @csrf
                                    <select name="profesional" required>@foreach ($profesionales as $pr)<option value="{{ $pr->uuid }}" @selected(($item->profesional_asignado_id ?? $u->profesional()?->id) === $pr->id)>{{ $pr->nombreCompleto() }}</option>@endforeach</select>
                                    <select name="atencion"><option value="">Sin atención</option>@foreach ($atenciones as $at)<option value="{{ $at->uuid }}">{{ $at->creado_en?->timezone(config('agendadent.zona_horaria'))->format('d/m/Y') }} · {{ \Illuminate\Support\Str::limit($at->motivo_consulta, 30) }}</option>@endforeach</select>
                                    <input type="date" name="fecha" value="{{ now(config('agendadent.zona_horaria'))->toDateString() }}" max="{{ now(config('agendadent.zona_horaria'))->toDateString() }}" style="width:150px">
                                    <button class="boton chico">Guardar</button>
                                </form>
                            </details>
                        @endif
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
        @if ($plan->observaciones)<div class="nota-plano">{{ $plan->observaciones }}</div>@endif
        @if ($plan->estaAceptado())
            <div class="pie-tarjeta">Aceptado el {{ hora_local($plan->aceptado_en) }}. Precios congelados: no cambian aunque cambie la lista.</div>
        @endif
    </div>

    @if ($plan->esEditable() && $u->tienePermiso('aceptar_plan'))
        <div class="tarjeta" style="margin-top:20px">
            <div class="titulo-tarjeta"><h2>Registrar aceptación del paciente</h2></div>
            <form class="ficha" method="post" action="{{ route('planes.aceptar', $plan) }}">
                @csrf
                <div class="campo ancho casillas-lista">
                    <label>Procedimientos que el paciente acepta</label>
                    @foreach ($plan->items as $item)
                        <label class="casilla"><input type="checkbox" name="items[]" value="{{ $item->id }}" checked> {{ $item->servicio->nombre }}{{ $item->pieza_fdi ? ' · pieza '.$item->pieza_fdi : '' }} <span class="mono derecha">{{ soles($item->subtotal()) }}</span></label>
                    @endforeach
                </div>
                <div class="campo">
                    <label for="cuotas">Forma de pago</label>
                    <select id="cuotas" name="cuotas">
                        <option value="1">Al contado (1 cuota)</option>
                        @foreach ([2, 3, 4, 6, 8, 10, 12, 18, 24] as $n)<option value="{{ $n }}">{{ $n }} cuotas mensuales</option>@endforeach
                    </select>
                </div>
                <div class="campo">
                    <label for="primer_vencimiento">Primer vencimiento</label>
                    <input id="primer_vencimiento" type="date" name="primer_vencimiento" value="{{ now(config('agendadent.zona_horaria'))->format('Y-m-d') }}" required>
                </div>
                <div class="acciones">
                    <button class="boton sec" type="submit" form="rechazar-plan">El paciente lo rechazó</button>
                    <button class="boton" type="submit">Aceptar y generar cuotas</button>
                </div>
            </form>
            <form id="rechazar-plan" method="post" action="{{ route('planes.rechazar', $plan) }}">@csrf</form>
        </div>
    @endif

    @if ($plan->cuotas->isNotEmpty())
        <div class="tarjeta" style="margin-top:20px">
            <div class="titulo-tarjeta">
                <h2>Cuotas</h2>
                @if ($plan->saldo() > 0 && $u->tienePermiso('registrar_pagos'))
                    <a class="boton chico derecha" href="{{ route('pagos.create', $paciente) }}">Registrar pago</a>
                @endif
            </div>
            <table>
                <thead><tr><th>N.º</th><th>Vence</th><th class="num">Monto</th><th class="num">Pagado</th><th class="num">Saldo</th><th>Estado</th></tr></thead>
                <tbody>
                @foreach ($plan->cuotas as $c)
                    @php $ev = $c->estadoVisible(); @endphp
                    <tr>
                        <td class="mono">{{ $c->numero }}</td>
                        <td class="mono">{{ $c->vence_el->format('d/m/Y') }}</td>
                        <td class="num mono">{{ soles($c->monto) }}</td>
                        <td class="num mono">{{ soles($c->pagado()) }}</td>
                        <td class="num mono">{{ soles($c->saldo()) }}</td>
                        <td><span class="etiqueta cuota-{{ $ev }}">{{ Cuota::ESTADOS[$ev] }}</span></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @endif

    @if (in_array($plan->estado, ['aceptado_total', 'aceptado_parcial', 'borrador', 'presentado']) && $u->tienePermiso('aceptar_plan') && $pagado == 0)
        <form method="post" action="{{ route('planes.anular', $plan) }}" class="zona-peligro" onsubmit="return confirm('¿Anular este plan? Las cuotas quedarán condonadas.')">
            @csrf
            <button class="boton peligro chico" type="submit">Anular plan</button>
            <span>Solo es posible mientras no tenga pagos aplicados.</span>
        </form>
    @endif
@endsection
