@extends('layout')
@section('titulo', 'Ortodoncia')

@php use App\Domain\Ortodoncia\Modelos\CasoOrtodoncia as C; use App\Domain\Ortodoncia\Modelos\Aparatologia as A; use App\Domain\Ortodoncia\Modelos\ControlOrtodoncia as CO; use App\Domain\Imagenes\Modelos\RegistroImagen as RI; @endphp

@section('contenido')
    <div class="migas">
        <a href="{{ route('pacientes.show', $paciente) }}">{{ $paciente->nombreCompleto() }}</a> /
        <a href="{{ route('atenciones.show', $atencion) }}">Atención del {{ hora_local($atencion->creado_en) }}</a>
    </div>
    <div class="encabezado">
        <div>
            <h1>Ortodoncia</h1>
            <div class="sub">{{ $caso ? C::APARATOLOGIA[$caso->tipo_aparatologia].' · '.C::ESTADOS[$caso->estado].' · control n.º '.($control->numero_control ?? $caso->controles->count() + 1) : 'El paciente no tiene un caso abierto' }}</div>
        </div>
        @if ($caso)<a class="boton sec derecha" href="{{ route('ortodoncia.caso', $caso) }}">Ver caso completo</a>@endif
    </div>
    @if ($errors->any())<div class="error-caja">{{ $errors->first() }}</div>@endif
    @if ($deudaVencida > 0)
        <div class="nota">El paciente tiene cuotas vencidas por <strong>{{ soles($deudaVencida) }}</strong>. Es un aviso: la decisión de atender es del profesional.</div>
    @endif

    @if (! $caso)
        @if ($editable)
            <form method="post" action="{{ route('ortodoncia.crear', $paciente) }}" class="tarjeta ficha">
                @csrf
                <div class="titulo-tarjeta ancho"><h2>Abrir caso de ortodoncia</h2></div>
                <div class="campo"><label>Aparatología</label><select name="tipo_aparatologia">@foreach (C::APARATOLOGIA as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select></div>
                <div class="campo"><label>Diagnóstico (clase)</label><select name="diagnostico_clase"><option value="">—</option>@foreach (C::CLASES as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select></div>
                <div class="campo"><label>Inicio</label><input type="date" name="inicio_el" value="{{ now(config('agendadent.zona_horaria'))->toDateString() }}"></div>
                <div class="campo"><label>Duración estimada (meses)</label><input type="number" min="1" max="60" name="duracion_estimada_meses" value="18"></div>
                <div class="campo"><label>Plan que lo financia</label><select name="plan"><option value="">Ninguno</option>@foreach ($planes as $p)<option value="{{ $p->uuid }}">{{ $p->titulo }} · {{ soles($p->monto_total) }}</option>@endforeach</select></div>
                <div class="campo ancho"><label>Objetivo</label><textarea name="objetivo"></textarea></div>
                <div class="ancho"><label>Fases</label><div class="chips">@foreach (C::FASES as $k => $v)<label class="check"><input type="checkbox" name="fases[]" value="{{ $k }}" checked> {{ $v }}</label>@endforeach</div></div>
                <div class="acciones"><button class="boton">Abrir caso</button></div>
            </form>
        @else
            <div class="tarjeta vacio">No hay caso de ortodoncia abierto.</div>
        @endif
    @else
        <form method="post" action="{{ route('ortodoncia.control', $atencion) }}" class="tarjeta ficha">
            @csrf
            <div class="titulo-tarjeta ancho"><h2>Control de esta sesión</h2>@if ($control)<span class="etiqueta firmada">Guardado</span>@endif</div>
            <div class="campo"><label>Fase</label><select name="fase_id" @disabled(! $editable)><option value="">—</option>@foreach ($caso->fases as $f)<option value="{{ $f->id }}" @selected(($control->fase_id ?? $caso->fases->firstWhere('estado', 'en_curso')?->id) == $f->id)>{{ C::FASES[$f->nombre] }}</option>@endforeach</select></div>
            <div class="campo"><label>Adherencia del paciente</label><select name="adherencia_paciente" @disabled(! $editable)><option value="">—</option>@foreach (CO::ADHERENCIA as $k => $v)<option value="{{ $k }}" @selected(($control->adherencia_paciente ?? '') === $k)>{{ $v }}</option>@endforeach</select></div>
            <div class="campo"><label>Arco superior</label><input name="arco_superior" value="{{ $control->arco_superior ?? $caso->controles->last()?->arco_superior }}" placeholder="0.016 NiTi" @readonly(! $editable)></div>
            <div class="campo"><label>Arco inferior</label><input name="arco_inferior" value="{{ $control->arco_inferior ?? $caso->controles->last()?->arco_inferior }}" @readonly(! $editable)></div>
            <div class="campo"><label>Elásticos</label><input name="elasticos" value="{{ $control->elasticos ?? '' }}" placeholder="Clase II, 3/16 medianos" @readonly(! $editable)></div>
            <div class="campo"><label>Próximo control</label><input type="date" name="proximo_control_el" value="{{ $control?->proximo_control_el?->toDateString() ?? now()->addWeeks(4)->toDateString() }}" @readonly(! $editable)></div>
            <div class="campo ancho"><label>Procedimientos</label><textarea name="procedimientos" @readonly(! $editable)>{{ $control->procedimientos ?? '' }}</textarea></div>
            @if ($editable)<div class="acciones"><button class="boton">Guardar control</button></div>@endif
        </form>

        <div class="tarjeta" style="margin-top:20px">
            <div class="titulo-tarjeta"><h2>Aparatología vigente</h2></div>
            @if ($caso->aparatos->isEmpty())<div class="vacio chico">Sin dispositivos instalados.</div>@else
            <table>
                <thead><tr><th>Pieza</th><th>Dispositivo</th><th>Instalado</th><th></th></tr></thead>
                <tbody>
                @foreach ($caso->aparatos->sortBy('pieza_fdi') as $a)
                    <tr>
                        <td class="mono">{{ $a->pieza_fdi ?? '—' }}</td><td>{{ A::DISPOSITIVOS[$a->dispositivo] }} <span class="sub">{{ $a->marca }}</span></td><td class="mono">{{ hora_local($a->instalado_en) }}</td>
                        <td>@if ($editable)
                            <form method="post" action="{{ route('ortodoncia.retirar', [$atencion, $a->id]) }}" class="acciones-fila">
                                @csrf
                                <select name="motivo_retiro">@foreach (A::MOTIVOS_RETIRO as $k => $v)<option value="{{ $k }}" @selected($k === 'descementado')>{{ $v }}</option>@endforeach</select>
                                <label class="check"><input type="checkbox" name="recementar" value="1" checked> recementar</label>
                                <button class="boton sec chico">Registrar</button>
                            </form>
                        @endif</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
            @endif
            @if ($editable)
                <form method="post" action="{{ route('ortodoncia.instalar', $atencion) }}" class="fila-form">
                    @csrf
                    <div class="campo"><label>Dispositivo</label><select name="dispositivo">@foreach (A::DISPOSITIVOS as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select></div>
                    <div class="campo" style="flex:1"><label>Piezas (separadas por coma; vacío si no es por pieza)</label><input name="piezas" placeholder="15, 14, 13, 12, 11"></div>
                    <div class="campo"><label>Marca</label><input name="marca"></div>
                    <button class="boton sec">Instalar</button>
                </form>
            @endif
        </div>
    @endif

    <div class="tarjeta" style="margin-top:20px">
        <div class="titulo-tarjeta"><h2>Imágenes de esta atención</h2><span class="sub derecha">Privadas: se ven solo dentro del sistema y cada vista queda en la auditoría</span></div>
        @if ($imagenes->isNotEmpty())
            <div class="galeria">@foreach ($imagenes as $img)<a href="{{ route('imagenes.ver', $img) }}" target="_blank"><img src="{{ route('imagenes.ver', $img) }}" alt="" loading="lazy"><span>{{ RI::ETAPAS[$img->etapa] }} · {{ RI::TIPOS[$img->tipo] }}</span></a>@endforeach</div>
        @endif
        @if ($editable)
            <form method="post" action="{{ route('imagenes.subir', $atencion) }}" enctype="multipart/form-data" class="fila-form">
                @csrf
                <div class="campo"><label>Foto</label><input type="file" name="imagen" accept="image/*" required></div>
                <div class="campo"><label>Tipo</label><select name="tipo">@foreach (RI::TIPOS as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select></div>
                <div class="campo"><label>Etapa</label><select name="etapa">@foreach (RI::ETAPAS as $k => $v)<option value="{{ $k }}" @selected($k === 'control')>{{ $v }}</option>@endforeach</select></div>
                <button class="boton sec">Subir</button>
            </form>
        @endif
    </div>
@endsection
