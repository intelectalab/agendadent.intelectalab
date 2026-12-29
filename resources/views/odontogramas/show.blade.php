@extends('layout')

@section('titulo', 'Odontograma')

@section('contenido')
    @php
        use App\Domain\Odontograma\Modelos\Hallazgo;
        use App\Domain\Odontograma\Modelos\Odontograma;
        $esDeEstaAtencion = $mostrado && $mostrado->atencion_id === $atencion->id;
    @endphp
    <div class="migas">
        <a href="{{ route('pacientes.index') }}">Pacientes</a> / <a href="{{ route('pacientes.show', $paciente) }}">{{ $paciente->nombreCompleto() }}</a> /
        <a href="{{ route('atenciones.show', $atencion) }}">Atención del {{ hora_local($atencion->creado_en) }}</a>
    </div>
    <div class="encabezado">
        <div>
            <h1>{{ $mostrado ? $mostrado->nombre() : 'Odontograma' }}</h1>
            <div class="sub">
                {{ $paciente->nombreCompleto() }} · {{ $paciente->historiaClinica->numero ?? '' }}
                @if ($mostrado) · Dentición {{ mb_strtolower(Odontograma::DENTADURAS[$mostrado->dentadura]) }}@endif
                @if ($mostrado && ! $esDeEstaAtencion) · versión del {{ hora_local($mostrado->atencion->creado_en) }}@endif
            </div>
        </div>
        <div class="derecha">
            @if (! $mostrado)
                <span class="etiqueta gris">Sin odontograma</span>
            @elseif ($mostrado->estaFirmado())
                <span class="etiqueta firmada">Firmado · no admite cambios</span>
            @else
                <span class="etiqueta borrador">Borrador</span>
            @endif
        </div>
    </div>

    @if ($catalogo->isEmpty())
        <div class="error-caja" style="margin-bottom:20px">
            El catálogo de hallazgos NTS 188 no está cargado. Sin él no se pueden marcar hallazgos, porque la lista es cerrada y no se inventa.
            Se carga desde <code>database/seeders/catalogos/datos/nts188-hallazgos.csv</code> con el texto oficial de la norma.
        </div>
    @endif

    @if ($puedeIniciar)
        <div class="tarjeta inicio-odontograma">
            <div class="cuerpo-tarjeta">
                @if ($vigente)
                    <h2>Registrar la evolución de esta atención</h2>
                    <p class="sub">Se parte de la última versión firmada, del {{ hora_local($vigente->firmado_en) }}. Abajo la ves tal como quedó. Los cambios que hagas se comparan con ella.</p>
                @else
                    <h2>Este paciente aún no tiene odontograma inicial</h2>
                    <p class="sub">El odontograma inicial es obligatorio. Una vez firmado no podrá modificarse; los cambios posteriores se registran como evoluciones.</p>
                @endif
                <form method="post" action="{{ route('odontogramas.iniciar', $atencion) }}" class="fila-form">
                    @csrf
                    <div class="campo">
                        <label for="dentadura">Dentición</label>
                        <select id="dentadura" name="dentadura">
                            @foreach (Odontograma::DENTADURAS as $v => $t)
                                <option value="{{ $v }}" @selected(($vigente->dentadura ?? 'permanente') === $v)>{{ $t }}</option>
                            @endforeach
                        </select>
                    </div>
                    <button class="boton" type="submit">{{ $vigente ? 'Empezar evolución' : 'Crear odontograma inicial' }}</button>
                </form>
            </div>
        </div>
    @endif

    @if ($mostrado)
        <div class="tarjeta odontograma">
            <div class="titulo-tarjeta">
                <h2>Carta dental</h2>
                <div class="derecha controles-odonto">
                    @if ($editable)
                        <form method="post" action="{{ route('odontogramas.dentadura', $atencion) }}" class="segmentado">
                            @csrf @method('put')
                            @foreach (Odontograma::DENTADURAS as $v => $t)
                                <button type="submit" name="dentadura" value="{{ $v }}" class="{{ $mostrado->dentadura === $v ? 'activo' : '' }}">{{ $t }}</button>
                            @endforeach
                        </form>
                    @endif
                </div>
            </div>
            <div class="lienzo-odonto">
                @include('odontogramas.carta', ['dentadura' => $mostrado->dentadura, 'hallazgos' => $mostrado->hallazgos, 'editable' => $editable])
            </div>
            <div class="pie-tarjeta leyenda-odonto">
                <span><i class="muestra rojo"></i>Rojo</span>
                <span><i class="muestra azul"></i>Azul</span>
                <span><i class="muestra anillo"></i>Hallazgo de toda la pieza</span>
                @if ($editable)
                    <span class="derecha">Toca una superficie para marcar un hallazgo. Toca el número para toda la pieza.</span>
                @endif
            </div>
        </div>

        <div class="rejilla odonto-abajo" style="margin-top:20px">
            <div class="tarjeta">
                <div class="titulo-tarjeta"><h2>Hallazgos</h2><span class="etiqueta gris derecha">{{ $mostrado->hallazgos->count() }}</span></div>
                @if ($mostrado->hallazgos->isEmpty())
                    <div class="vacio chico">Sin hallazgos marcados.</div>
                @else
                    <table>
                        <thead><tr><th>Pieza</th><th>Superficie</th><th>Hallazgo</th><th>Detalle</th>@if ($editable)<th></th>@endif</tr></thead>
                        <tbody>
                            @foreach ($mostrado->hallazgos as $h)
                                <tr>
                                    <td><strong>{{ $h->pieza_fdi }}</strong></td>
                                    <td>{{ $h->superficie ? Hallazgo::SUPERFICIES[$h->superficie] : 'Toda la pieza' }}</td>
                                    <td><span class="punto {{ $h->catalogo->color }}"></span>{{ $h->catalogo->nombre }}@if ($h->estado) <span class="etiqueta gris">{{ Hallazgo::ESTADOS[$h->estado] }}</span>@endif</td>
                                    <td class="sub">{{ collect([$h->especificaciones, $h->observaciones])->filter()->join(' · ') ?: '—' }}</td>
                                    @if ($editable)
                                        <td class="derecha">
                                            <form method="post" action="{{ route('odontogramas.quitar', [$atencion, $h->id]) }}">
                                                @csrf @method('delete')
                                                <button class="boton sec chico" type="submit">Quitar</button>
                                            </form>
                                        </td>
                                    @endif
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @endif

                @if ($mostrado->estaFirmado())
                    <div class="sello">
                        <strong>Firmado el {{ hora_local($mostrado->firmado_en) }}.</strong> La base de datos rechaza cualquier cambio.<br>
                        Huella del contenido (SHA-256): <code>{{ $mostrado->hash_contenido }}</code>
                    </div>
                @elseif ($editable)
                    <div class="acciones" style="padding:16px 20px">
                        <span class="sub">
                            @if ($mostrado->tipo === Odontograma::TIPO_INICIAL)
                                Al firmar el odontograma inicial ya no podrá modificarse nunca.
                            @else
                                También se firma junto con la atención.
                            @endif
                        </span>
                        <form method="post" action="{{ route('odontogramas.firmar', $atencion) }}" onsubmit="return confirm('{{ $mostrado->tipo === Odontograma::TIPO_INICIAL ? 'El odontograma inicial no podrá modificarse después de firmarlo. ¿Firmar ahora?' : 'La evolución no podrá modificarse después de firmarla. ¿Firmar ahora?' }}')">
                            @csrf
                            <button class="boton" type="submit">Firmar {{ mb_strtolower($mostrado->nombre()) }}</button>
                        </form>
                    </div>
                @endif
            </div>
            <div class="columna">
                <div class="tarjeta">
                    <div class="titulo-tarjeta"><h2>Versiones</h2><span class="etiqueta gris derecha">{{ $versiones->count() }}</span></div>
                    @foreach ($versiones as $v)
                        <a class="fila espera {{ $v->id === $mostrado->id ? 'actual' : '' }}" href="{{ $v->atencion_id === $atencion->id ? route('odontogramas.show', $atencion) : route('odontogramas.version', $v) }}">
                            <strong>{{ $v->nombre() }}</strong>
                            <span>{{ hora_local($v->atencion->creado_en) }} · {{ $v->estaFirmado() ? 'firmado' : 'borrador' }}</span>
                        </a>
                    @endforeach
                </div>
                @if ($mostrado->previo)
                    <div class="tarjeta" style="margin-top:20px">
                        <div class="titulo-tarjeta"><h2>Cambios respecto de la versión anterior</h2></div>
                        @forelse ($agregados as $h)
                            <div class="fila espera"><strong class="cambio mas">+ {{ $h->catalogo->nombre }}</strong><span>Pieza {{ $h->pieza_fdi }}{{ $h->superficie ? ' · '.Hallazgo::SUPERFICIES[$h->superficie] : '' }}</span></div>
                        @empty
                        @endforelse
                        @foreach ($quitados as $h)
                            <div class="fila espera"><strong class="cambio menos">− {{ $h->catalogo->nombre }}</strong><span>Pieza {{ $h->pieza_fdi }}{{ $h->superficie ? ' · '.Hallazgo::SUPERFICIES[$h->superficie] : '' }}</span></div>
                        @endforeach
                        @if ($agregados->isEmpty() && $quitados->isEmpty())
                            <div class="vacio chico">Sin cambios todavía.</div>
                        @endif
                    </div>
                @endif
            </div>

        </div>
    @endif

    @if ($editable && $catalogo->isNotEmpty())
        <div class="velo-panel" data-cerrar-panel></div>
        <aside class="panel-hallazgo" aria-hidden="true">
            <form method="post" action="{{ route('odontogramas.agregar', $atencion) }}">
                @csrf
                <input type="hidden" name="pieza_fdi">
                <input type="hidden" name="superficie">
                <div class="panel-cabeza">
                    <div>
                        <div class="sub">Marcar hallazgo</div>
                        <h2 data-titulo-panel>Pieza</h2>
                    </div>
                    <button type="button" class="boton sec chico" data-cerrar-panel>Cerrar</button>
                </div>
                <input type="search" class="buscar-hallazgo" placeholder="Buscar en el catálogo" autocomplete="off">
                <div class="lista-hallazgos">
                    @foreach ($catalogo as $c)
                        <label class="opcion-hallazgo" data-ambito="{{ $c->ambito }}" data-nombre="{{ mb_strtolower($c->nombre.' '.$c->sigla) }}">
                            <input type="radio" name="catalogo_hallazgo_id" value="{{ $c->id }}" required>
                            <span class="punto {{ $c->color }}"></span>
                            <span class="nombre">{{ $c->nombre }}@if ($c->sigla) <code>{{ $c->sigla }}</code>@endif</span>
                            <span class="ambito">{{ $c->ambito === 'pieza' ? 'Toda la pieza' : 'Superficie' }}</span>
                        </label>
                    @endforeach
                </div>
                <div class="campo">
                    <label for="estado">Estado (opcional)</label>
                    <select id="estado" name="estado">
                        <option value="">—</option>
                        @foreach (Hallazgo::ESTADOS as $v => $t)<option value="{{ $v }}">{{ $t }}</option>@endforeach
                    </select>
                </div>
                <div class="campo">
                    <label for="especificaciones">Especificaciones</label>
                    <input id="especificaciones" name="especificaciones" maxlength="255">
                </div>
                <div class="campo">
                    <label for="observaciones">Observaciones</label>
                    <textarea id="observaciones" name="observaciones" rows="2"></textarea>
                </div>
                <button class="boton" type="submit" style="width:100%">Marcar hallazgo</button>
            </form>
        </aside>
    @endif
@endsection
