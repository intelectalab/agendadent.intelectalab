@extends('layout')
@section('titulo', 'Documentos que vencen')

@php use App\Domain\Esterilizacion\Modelos\DocumentoRegulatorio as D; $renovar = $documentos->firstWhere('uuid', request('renovar')); @endphp

@section('contenido')
    <div class="migas"><a href="{{ route('esterilizacion.index') }}">Esterilización</a> / Documentos</div>
    <div class="encabezado"><div><h1>Licencias, calibraciones y colegiaturas</h1><div class="sub">Vencimientos de la clínica, no del paciente. Avisamos con la antelación que elijas.</div></div></div>
    @if ($errors->any())<div class="error-caja">{{ $errors->first() }}</div>@endif

    <div class="rejilla ancha-derecha">
        <div class="tarjeta">
            @if ($documentos->isEmpty())
                <div class="vacio">Aún no registras documentos.</div>
            @else
                <table>
                    <thead><tr><th>Documento</th><th>De</th><th>Número</th><th>Vence</th><th>Estado</th><th></th></tr></thead>
                    <tbody>
                    @foreach ($documentos as $d)
                        @php $e = $d->estado(); @endphp
                        <tr @class(['tenue' => $e === 'renovado'])>
                            <td><strong>{{ D::TIPOS[$d->tipo] }}</strong>@if ($d->descripcion)<span class="sub bloque">{{ $d->descripcion }}</span>@endif</td>
                            <td>{{ $d->profesional ? $d->profesional->nombres.' '.$d->profesional->apellidos : ($d->sede?->nombre ?? 'Clínica') }}</td>
                            <td>{{ $d->identificador ?? '—' }}</td>
                            <td>{{ $d->vence_el->format('d/m/Y') }}</td>
                            <td><span class="etiqueta {{ ['vigente' => 'firmada', 'por_vencer' => '', 'vencido' => 'roja', 'renovado' => 'gris'][$e] }}">{{ ['vigente' => 'Vigente', 'por_vencer' => 'Por vencer', 'vencido' => 'Vencido', 'renovado' => 'Renovado'][$e] }}</span></td>
                            <td style="white-space:nowrap">
                                @if ($d->documento_ruta)<a href="{{ route('esterilizacion.documentos.archivo', $d) }}" target="_blank">Ver</a>@endif
                                @if (! $d->renovado) · <a href="?renovar={{ $d->uuid }}">Renovar</a>@endif
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            @endif
        </div>
        <div class="tarjeta">
            <div class="titulo-tarjeta"><h2>{{ $renovar ? 'Renovar '.mb_strtolower(D::TIPOS[$renovar->tipo]) : 'Registrar documento' }}</h2></div>
            <form method="post" action="{{ route('esterilizacion.documentos.store') }}" class="ficha" enctype="multipart/form-data">
                @csrf
                @if ($renovar)<input type="hidden" name="renueva" value="{{ $renovar->uuid }}">@endif
                <div class="campo ancho"><label>Tipo</label><select name="tipo">@foreach (D::TIPOS as $v => $t)<option value="{{ $v }}" @selected(($renovar?->tipo ?? old('tipo')) === $v)>{{ $t }}</option>@endforeach</select></div>
                <div class="campo ancho"><label>Descripción <span class="opcional">obligatoria si es "otro"</span></label><input name="descripcion" maxlength="160" value="{{ $renovar?->descripcion }}"></div>
                <div class="campo ancho"><label>Número o certificado</label><input name="identificador" maxlength="80"></div>
                <div class="campo"><label>Emitido</label><input type="date" name="emitido_el"></div>
                <div class="campo"><label>Vence</label><input type="date" name="vence_el" required></div>
                <div class="campo"><label>Avisar con (días)</label><input type="number" name="dias_alerta" min="1" max="365" value="{{ $renovar?->dias_alerta ?? 30 }}" required></div>
                <div class="campo"><label>Profesional <span class="opcional">colegiaturas</span></label><select name="profesional"><option value="">—</option>@foreach ($profesionales as $p)<option value="{{ $p->uuid }}" @selected($renovar?->profesional_id === $p->id)>{{ $p->nombres }} {{ $p->apellidos }}</option>@endforeach</select></div>
                <label class="casilla ancho"><input type="checkbox" name="de_sede" value="1"> Es de esta sede, no de toda la clínica</label>
                <div class="campo ancho"><label>Escaneo <span class="opcional">PDF o imagen</span></label><input type="file" name="archivo" accept=".pdf,.jpg,.jpeg,.png"></div>
                <div class="acciones"><button class="boton sec">Guardar</button>@if ($renovar)<a class="boton sec" href="{{ route('esterilizacion.documentos') }}">Cancelar</a>@endif</div>
            </form>
        </div>
    </div>
@endsection
