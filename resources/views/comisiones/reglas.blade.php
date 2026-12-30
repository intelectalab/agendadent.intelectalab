@extends('layout')
@section('titulo', 'Reglas de comisión')

@php use App\Domain\Comisiones\Modelos\ReglaComision as R; $hoy = now(config('agendadent.zona_horaria'))->toDateString(); @endphp

@section('contenido')
    <div class="encabezado"><div><h1>Comisiones</h1><div class="sub">Gana la regla más específica: profesional y procedimiento, luego profesional, luego procedimiento, luego la general.</div></div></div>
    @include('comisiones._pestanas')
    @if ($errors->any())<div class="error-caja">{{ $errors->first() }}</div>@endif

    <div class="rejilla ancha-derecha">
        <div class="tarjeta">
            @if ($reglas->isEmpty())
                <div class="vacio">Sin reglas. Crea al menos una general para que se calculen comisiones.</div>
            @else
                <table>
                    <thead><tr><th>Para</th><th>Procedimiento</th><th>Comisión</th><th>Se gana</th><th>Vigencia</th><th></th></tr></thead>
                    <tbody>
                    @foreach ($reglas as $r)
                        <tr @class(['tenue' => $r->vigente_hasta && $r->vigente_hasta->toDateString() < $hoy])>
                            <td>{{ $r->profesional?->nombreCompleto() ?? 'Todos los asociados' }}</td>
                            <td>{{ $r->servicio?->nombre ?? 'Todos' }}</td>
                            <td>{{ $r->describir() }}</td>
                            <td>{{ $r->devengue === 'al_cobrar' ? 'Al cobrar' : 'Al ejecutar' }}</td>
                            <td>{{ $r->vigente_desde->format('d/m/Y') }}{{ $r->vigente_hasta ? ' a '.$r->vigente_hasta->format('d/m/Y') : ' en adelante' }}</td>
                            <td>
                                @if (! $r->vigente_hasta)
                                    <details class="anular"><summary class="boton sec chico">Terminar</summary>
                                        <form method="post" action="{{ route('comisiones.reglas.terminar', $r->id) }}">@csrf<input type="date" name="vigente_hasta" value="{{ $hoy }}"><button class="boton chico">Guardar</button></form>
                                    </details>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            @endif
        </div>
        <div class="tarjeta">
            <div class="titulo-tarjeta"><h2>Nueva regla</h2></div>
            <form method="post" action="{{ route('comisiones.reglas.store') }}" class="ficha">
                @csrf
                <div class="campo ancho"><label>Profesional</label><select name="profesional"><option value="">Todos los asociados</option>@foreach ($profesionales->where('es_asociado', true) as $p)<option value="{{ $p->uuid }}">{{ $p->nombreCompleto() }}</option>@endforeach</select></div>
                <div class="campo ancho"><label>Procedimiento</label><select name="servicio"><option value="">Todos</option>@foreach ($servicios as $s)<option value="{{ $s->id }}">{{ $s->nombre }}</option>@endforeach</select></div>
                <div class="campo"><label>Tipo</label><select name="modo"><option value="porcentaje">Porcentaje</option><option value="monto_fijo">Monto fijo</option></select></div>
                <div class="campo"><label>Valor</label><input type="number" step="0.01" min="0" name="valor" required></div>
                <div class="campo ancho"><label>Calcular</label><select name="base">@foreach (R::BASES as $v => $t)<option value="{{ $v }}">{{ $t }}</option>@endforeach</select></div>
                <div class="campo ancho"><label>Se gana</label><select name="devengue">@foreach (R::DEVENGUES as $v => $t)<option value="{{ $v }}">{{ $t }}</option>@endforeach</select></div>
                <div class="campo ancho"><label>Vigente desde</label><input type="date" name="vigente_desde" value="{{ $hoy }}" required></div>
                <div class="acciones"><button class="boton sec">Guardar regla</button></div>
            </form>
        </div>
    </div>
@endsection
