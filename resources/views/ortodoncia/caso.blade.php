@extends('layout')
@section('titulo', 'Caso de ortodoncia')

@php use App\Domain\Ortodoncia\Modelos\CasoOrtodoncia as C; use App\Domain\Ortodoncia\Modelos\Aparatologia as A; use App\Domain\Ortodoncia\Modelos\ControlOrtodoncia as CO; @endphp

@section('contenido')
    <div class="migas"><a href="{{ route('ortodoncia.index') }}">Ortodoncia</a> / <a href="{{ route('pacientes.show', $caso->paciente) }}">{{ $caso->paciente->nombreCompleto() }}</a></div>
    <div class="encabezado">
        <div>
            <h1>{{ C::APARATOLOGIA[$caso->tipo_aparatologia] }}{{ $caso->diagnostico_clase ? ' · '.C::CLASES[$caso->diagnostico_clase] : '' }}</h1>
            <div class="sub">Inicio {{ $caso->inicio_el->format('d/m/Y') }} · {{ $caso->duracion_estimada_meses }} meses · fin estimado {{ $caso->fin_estimado_el->format('d/m/Y') }}{{ $caso->fin_real_el ? ' · fin real '.$caso->fin_real_el->format('d/m/Y') : '' }} · {{ $caso->profesional->nombre }}</div>
        </div>
        <span class="etiqueta derecha {{ $caso->estaAbierto() ? 'firmada' : 'gris' }}">{{ C::ESTADOS[$caso->estado] }}</span>
    </div>
    @if ($errors->any())<div class="error-caja">{{ $errors->first() }}</div>@endif

    <div class="cifras">
        <div class="cifra"><span>Avance en el tiempo</span><strong>{{ $caso->avance() }} %</strong></div>
        <div class="cifra"><span>Controles</span><strong>{{ $caso->controles->count() }}</strong></div>
        <div class="cifra"><span>Dispositivos instalados</span><strong>{{ $caso->aparatos->whereNull('retirado_en')->count() }}</strong></div>
        <div @class(['cifra', 'deuda' => $recementados > 0])><span>Recementados</span><strong>{{ $recementados }}</strong></div>
    </div>

    <div class="rejilla dos-iguales">
        <div class="tarjeta">
            <div class="titulo-tarjeta"><h2>Fases</h2></div>
            <ol class="fases">
                @foreach ($caso->fases as $f)
                    <li class="fase {{ $f->estado }}">
                        <strong>{{ C::FASES[$f->nombre] }}</strong>
                        <span class="sub">{{ $f->inicio_real_el?->format('d/m/Y') }}{{ $f->fin_real_el ? ' a '.$f->fin_real_el->format('d/m/Y') : '' }}</span>
                        @if ($puedeGestionar && $caso->estaAbierto() && $f->estado !== 'completada')
                            <form class="derecha" method="post" action="{{ route('ortodoncia.fase', [$caso, $f->id]) }}">@csrf<button class="boton sec chico">{{ $f->estado === 'pendiente' ? 'Iniciar' : 'Completar' }}</button></form>
                        @endif
                    </li>
                @endforeach
            </ol>
            @if ($caso->objetivo)<p class="datos"><strong>Objetivo:</strong> {{ $caso->objetivo }}</p>@endif
        </div>
        <div class="tarjeta">
            <div class="titulo-tarjeta"><h2>Duración y estado</h2></div>
            @foreach ($caso->extensiones as $e)
                <div class="asunto"><div><strong>+{{ $e->meses }} meses</strong> <span class="sub">{{ $e->fin_anterior_el->format('d/m/Y') }} → {{ $e->fin_nuevo_el->format('d/m/Y') }} · {{ $e->usuario->nombre }}: {{ $e->motivo }}</span></div></div>
            @endforeach
            @if ($puedeGestionar && $caso->estaAbierto())
                <form method="post" action="{{ route('ortodoncia.extender', $caso) }}" class="fila-form">
                    @csrf
                    <div class="campo" style="min-width:90px"><label>Extender (meses)</label><input type="number" min="1" max="24" name="meses" required></div>
                    <div class="campo" style="flex:1"><label>Motivo</label><input name="motivo" required></div>
                    <button class="boton sec">Extender</button>
                </form>
                <form method="post" action="{{ route('ortodoncia.estado', $caso) }}" class="fila-form">
                    @csrf
                    <div class="campo"><label>Cambiar estado</label><select name="estado">@foreach (['activo', 'retencion', 'finalizado', 'abandonado', 'derivado'] as $e)<option value="{{ $e }}">{{ C::ESTADOS[$e] }}</option>@endforeach</select></div>
                    <div class="campo" style="flex:1"><label>Motivo (si abandona o se deriva)</label><input name="motivo_cierre"></div>
                    <button class="boton sec">Guardar</button>
                </form>
            @elseif ($caso->motivo_cierre)
                <p class="datos">{{ $caso->motivo_cierre }}</p>
            @endif
        </div>
    </div>

    <div class="tarjeta" style="margin-top:20px">
        <div class="titulo-tarjeta"><h2>Controles</h2></div>
        @if ($caso->controles->isEmpty())<div class="vacio chico">Sin controles todavía.</div>@else
        <table>
            <thead><tr><th>N.º</th><th>Fecha</th><th>Fase</th><th>Arcos</th><th>Elásticos</th><th>Adherencia</th><th>Próximo</th></tr></thead>
            <tbody>
            @foreach ($caso->controles->reverse() as $c)
                <tr>
                    <td class="mono">{{ $c->numero_control }}</td>
                    <td><a href="{{ route('atenciones.show', $c->atencion) }}">{{ hora_local($c->atencion->creado_en) }}</a>{!! $c->atencion->estaFirmada() ? '' : ' <span class="etiqueta borrador">borrador</span>' !!}</td>
                    <td>{{ $c->fase ? C::FASES[$c->fase->nombre] : '—' }}</td>
                    <td class="mono">{{ $c->arco_superior ?: '—' }} / {{ $c->arco_inferior ?: '—' }}</td>
                    <td>{{ $c->elasticos ?: '—' }}</td>
                    <td>{{ $c->adherencia_paciente ? CO::ADHERENCIA[$c->adherencia_paciente] : '—' }}</td>
                    <td class="mono">{{ $c->proximo_control_el?->format('d/m/Y') ?? '—' }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
        @endif
    </div>

    <div class="tarjeta" style="margin-top:20px">
        <div class="titulo-tarjeta"><h2>Aparatología</h2><span class="sub derecha">Un recementado cierra el dispositivo anterior y crea uno nuevo</span></div>
        @if ($caso->aparatos->isEmpty())<div class="vacio chico">Sin dispositivos registrados.</div>@else
        <table>
            <thead><tr><th>Pieza</th><th>Dispositivo</th><th>Marca y modelo</th><th>Instalado</th><th>Retirado</th></tr></thead>
            <tbody>
            @foreach ($caso->aparatos->sortBy(['pieza_fdi', 'instalado_en']) as $a)
                <tr @class(['tenue' => $a->retirado_en])>
                    <td class="mono">{{ $a->pieza_fdi ?? '—' }}</td><td>{{ A::DISPOSITIVOS[$a->dispositivo] }}</td><td>{{ trim($a->marca.' '.$a->modelo) ?: '—' }}</td>
                    <td class="mono">{{ hora_local($a->instalado_en) }}</td>
                    <td>{{ $a->retirado_en ? hora_local($a->retirado_en).' · '.A::MOTIVOS_RETIRO[$a->motivo_retiro] : 'Vigente' }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
        @endif
    </div>

    @if ($caso->imagenes->isNotEmpty())
        <div class="tarjeta" style="margin-top:20px">
            <div class="titulo-tarjeta"><h2>Imágenes</h2></div>
            <div class="galeria">
                @foreach ($caso->imagenes as $img)
                    <a href="{{ route('imagenes.ver', $img) }}" target="_blank"><img src="{{ route('imagenes.ver', $img) }}" alt="{{ \App\Domain\Imagenes\Modelos\RegistroImagen::TIPOS[$img->tipo] }}" loading="lazy"><span>{{ \App\Domain\Imagenes\Modelos\RegistroImagen::ETAPAS[$img->etapa] }} · {{ \App\Domain\Imagenes\Modelos\RegistroImagen::TIPOS[$img->tipo] }}<br>{{ hora_local($img->tomado_el) }}</span></a>
                @endforeach
            </div>
        </div>
    @endif
    <div style="margin-top:20px">@include('partes.campos-propios', ['ambito' => 'caso_ortodoncia', 'entidad' => $caso, 'bloqueado' => false, 'permiso' => 'registrar_atencion'])</div>
@endsection
