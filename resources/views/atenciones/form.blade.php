@extends('layout')

@section('titulo', $atencion ? 'Editar atención' : 'Nueva atención')

@section('contenido')
    <div class="migas"><a href="{{ route('pacientes.index') }}">Pacientes</a> / <a href="{{ route('pacientes.show', $paciente) }}">{{ $paciente->nombreCompleto() }}</a></div>
    <div class="encabezado">
        <div>
            <h1>{{ $atencion ? 'Editar atención en borrador' : 'Nueva atención' }}</h1>
            <div class="sub">{{ $paciente->nombreCompleto() }} · Se guarda como borrador; puedes editarla hasta firmarla.</div>
        </div>
    </div>

    @if ($corrige)
        <div class="nota">Esta atención <strong>corrige</strong> la del {{ $corrige->firmada_en->timezone('America/Lima')->format('d/m/Y H:i') }}. La original no se modifica: ambas quedan visibles en la historia clínica.</div>
    @endif

    @php
        $c = fn ($campo) => 'campo'.($errors->has($campo) ? ' invalido' : '');
        $v = fn ($campo, $actual) => old($campo, $actual);
    @endphp

    <div class="tarjeta">
        <form class="ficha" method="post" action="{{ $atencion ? route('atenciones.update', $atencion) : route('atenciones.store', $paciente) }}" novalidate>
            @if (! empty($cita))<input type="hidden" name="cita" value="{{ $cita->uuid }}">@endif
            @csrf
            @if ($atencion) @method('PUT') @endif

            <div class="{{ $c('tipo') }}">
                <label for="tipo">Tipo de atención</label>
                <select id="tipo" name="tipo">
                    @foreach (\App\Domain\HistoriaClinica\Modelos\Atencion::TIPOS as $valor => $texto)
                        <option value="{{ $valor }}" @selected($v('tipo', $atencion?->tipo ?? 'continuadora') === $valor)>{{ $texto }}</option>
                    @endforeach
                </select>
            </div>
            <div></div>

            <div class="{{ $c('motivo_consulta') }} ancho">
                <label for="motivo_consulta">Motivo de consulta</label>
                <textarea id="motivo_consulta" name="motivo_consulta">{{ $v('motivo_consulta', $atencion?->motivo_consulta) }}</textarea>
                @error('motivo_consulta')<div class="error">{{ $message }}</div>@enderror
            </div>
            <div class="{{ $c('anamnesis') }} ancho">
                <label for="anamnesis">Anamnesis</label>
                <textarea id="anamnesis" name="anamnesis">{{ $v('anamnesis', $atencion?->anamnesis) }}</textarea>
            </div>
            <div class="{{ $c('examen') }} ancho">
                <label for="examen">Examen estomatológico</label>
                <textarea id="examen" name="examen">{{ $v('examen', $atencion?->examenTexto()) }}</textarea>
            </div>
            <div class="campo ancho">
                <label>Diagnóstico (CIE-10)</label>
                <div class="sub">Pendiente: el catálogo CIE-10 se carga desde la fuente oficial del MINSA. No se escriben códigos a mano.</div>
            </div>
            <div class="{{ $c('plan_terapeutico') }} ancho">
                <label for="plan_terapeutico">Plan terapéutico</label>
                <textarea id="plan_terapeutico" name="plan_terapeutico">{{ $v('plan_terapeutico', $atencion?->plan_terapeutico) }}</textarea>
            </div>

            @php $servicios = \App\Domain\Catalogos\Modelos\Servicio::where('activo', true)->orderBy('nombre')->get(); @endphp
            <div class="{{ $c('servicio') }}">
                <label for="servicio">Procedimiento principal <span class="sub">(opcional)</span></label>
                <select id="servicio" name="servicio">
                    <option value="">Ninguno en particular</option>
                    @foreach ($servicios as $s)
                        <option value="{{ $s->uuid }}" @selected($v('servicio', $atencion?->servicio?->uuid) === $s->uuid)>{{ $s->nombre }}</option>
                    @endforeach
                </select>
                <div class="sub">Define cuándo toca el próximo control. Al firmar, el sistema lo programa solo.</div>
            </div>

            <div class="acciones">
                <a href="{{ $atencion ? route('atenciones.show', $atencion) : route('pacientes.show', $paciente) }}" class="boton sec">Cancelar</a>
                <button type="submit" class="boton">Guardar borrador</button>
            </div>
        </form>
    </div>
@endsection
