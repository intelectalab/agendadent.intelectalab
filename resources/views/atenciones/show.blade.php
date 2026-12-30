@extends('layout')

@section('titulo', 'Atención')

@section('contenido')
    <div class="migas"><a href="{{ route('pacientes.index') }}">Pacientes</a> / <a href="{{ route('pacientes.show', $paciente) }}">{{ $paciente->nombreCompleto() }}</a></div>
    <div class="encabezado">
        <div>
            <h1>Atención del {{ $atencion->creado_en->timezone('America/Lima')->format('d/m/Y H:i') }}</h1>
            <div class="sub">{{ \App\Domain\HistoriaClinica\Modelos\Atencion::TIPOS[$atencion->tipo] }} · {{ $atencion->profesional->nombreCompleto() }} · Colegiatura {{ $atencion->profesional->numero_colegiatura }}</div>
        </div>
        <div class="derecha">
            @if ($atencion->estaFirmada())
                <span class="etiqueta firmada">Firmada · no admite cambios</span>
            @else
                <span class="etiqueta borrador">Borrador</span>
            @endif
        </div>
    </div>

    <div class="tarjeta">
        @if ($atencion->corrigeA)
            <div class="nota" style="margin-top:20px">Esta atención corrige la del <a href="{{ route('atenciones.show', $atencion->corrigeA) }}">{{ $atencion->corrigeA->firmada_en->timezone('America/Lima')->format('d/m/Y H:i') }}</a>, que se conserva sin cambios.</div>
        @endif
        @if ($atencion->corregidaPor)
            <div class="nota" style="margin-top:20px">Esta atención fue corregida por una <a href="{{ route('atenciones.show', $atencion->corregidaPor) }}">atención posterior</a>. Se conserva tal como se firmó.</div>
        @endif

        <div class="acto">
            <h3>Motivo de consulta</h3>
            <p>{{ $atencion->motivo_consulta }}</p>
            <h3>Anamnesis</h3>
            <p>{{ $atencion->anamnesis ?: '—' }}</p>
            <h3>Examen estomatológico</h3>
            <p>{{ $atencion->examenTexto() ?: '—' }}</p>
            <h3>Diagnóstico (CIE-10)</h3>
            <p class="sub">Pendiente de catálogo oficial.</p>
            <h3>Plan terapéutico</h3>
            <p>{{ $atencion->plan_terapeutico ?: '—' }}</p>
            <h3>Procedimiento principal</h3>
            <p>{{ $atencion->servicio?->nombre ?? 'Ninguno en particular' }}
                @if ($atencion->control)
                    <span class="sub"> · Próximo control: <strong>{{ $atencion->control->vence_el->format('d/m/Y') }}</strong> ({{ \App\Domain\Controles\Modelos\ControlProgramado::ESTADOS[$atencion->control->estado] }})</span>
                @elseif (! $atencion->estaFirmada() && ! $atencion->corrige_atencion_id)
                    <span class="sub"> · El próximo control se programa al firmar.</span>
                @endif
            </p>
        </div>

        @if ($atencion->estaFirmada())
            <div class="sello">
                <strong>Firmada el {{ $atencion->firmada_en->timezone('America/Lima')->format('d/m/Y \a \l\a\s H:i') }}</strong> por {{ $atencion->profesional->nombreCompleto() }}.
                La base de datos rechaza cualquier cambio o borrado de este registro.<br>
                Huella del contenido (SHA-256): <code>{{ $atencion->hash_contenido }}</code>
            </div>
        @endif

        <div class="acciones" style="padding:0 24px 24px; border-top:0">
            @if (! $atencion->estaFirmada() && $esAutor)
                <a href="{{ route('atenciones.edit', $atencion) }}" class="boton sec">Editar borrador</a>
                <form method="post" action="{{ route('atenciones.firmar', $atencion) }}" onsubmit="return confirm('Al firmar, la atención ya no podrá modificarse. ¿Firmar ahora?')">
                    @csrf
                    <button class="boton" type="submit">Firmar atención</button>
                </form>
            @elseif ($atencion->estaFirmada() && ! $atencion->corregidaPor && auth()->user()->tienePermiso('registrar_atencion') && auth()->user()->profesional())
                <form method="post" action="{{ route('atenciones.corregir', $atencion) }}">
                    @csrf
                    <button class="boton sec" type="submit">Corregir esta atención</button>
                </form>
            @endif
        </div>
    </div>

    <div class="tarjeta odontograma-resumen" style="margin-top:20px">
        <div class="titulo-tarjeta">
            <h2>Odontograma</h2>
            @if ($odontograma && $odontograma->atencion_id === $atencion->id)
                <span class="etiqueta {{ $odontograma->estaFirmado() ? 'firmada' : 'borrador' }}">{{ $odontograma->nombre() }} · {{ $odontograma->estaFirmado() ? 'firmado' : 'borrador' }}</span>
            @elseif ($odontograma)
                <span class="etiqueta gris">Última versión firmada</span>
            @endif
            <a class="boton {{ $odontograma ? 'sec' : '' }} chico derecha" href="{{ route('odontogramas.show', $atencion) }}">
                @if (! $odontograma) {{ $esAutor && ! $atencion->estaFirmada() ? 'Crear odontograma inicial' : 'Ver odontograma' }}
                @elseif ($odontograma->atencion_id !== $atencion->id && $esAutor && ! $atencion->estaFirmada()) Registrar evolución
                @else Abrir odontograma @endif
            </a>
        </div>
        @if ($odontograma)
            <a class="lienzo-odonto mini" href="{{ route('odontogramas.show', $atencion) }}">
                @include('odontogramas.carta', ['dentadura' => $odontograma->dentadura, 'hallazgos' => $odontograma->hallazgos, 'editable' => false])
            </a>
        @else
            <div class="vacio chico">Este paciente aún no tiene odontograma inicial.</div>
        @endif
    </div>

    @include('partes.campos-propios', ['ambito' => 'atencion', 'entidad' => $atencion, 'bloqueado' => $atencion->estaFirmada(), 'permiso' => 'registrar_atencion'])
    @include('partes.fichas-especializadas')
    @include('partes.instrumental-esterilizado')

    @if ($insumos->isNotEmpty() || ($esAutor && $productos->isNotEmpty()))
        <div class="tarjeta" style="margin-top:20px">
            <div class="titulo-tarjeta"><h2>Insumos usados</h2><span class="sub derecha">Se descuentan del inventario de la sede</span></div>
            @foreach ($insumos->groupBy(fn ($m) => $m->lote->producto_id) as $grupo)
                <div class="fila espera"><strong>{{ $grupo->first()->lote->producto->nombre }}</strong><span>{{ rtrim(rtrim(number_format($grupo->sum('cantidad'), 2, '.', ''), '0'), '.') }} {{ mb_strtolower(\App\Domain\Inventario\Modelos\Producto::UNIDADES[$grupo->first()->lote->producto->unidad_medida]) }} · lote {{ $grupo->map(fn ($m) => $m->lote->numero_lote ?: 's/n')->unique()->join(', ') }}</span></div>
            @endforeach
            @if ($esAutor && $productos->isNotEmpty())
                <form class="fila-form insumo" method="post" action="{{ route('inventario.consumo', $atencion) }}" style="padding:16px 20px">
                    @csrf
                    <div class="campo" style="flex:1"><label for="producto">Insumo</label>
                        <select id="producto" name="producto" required><option value="">Elige</option>@foreach ($productos as $p)<option value="{{ $p->uuid }}">{{ $p->nombre }}</option>@endforeach</select>
                    </div>
                    <div class="campo" style="min-width:120px;flex:none"><label for="cantidad-insumo">Cantidad</label><input id="cantidad-insumo" name="cantidad" type="number" step="0.01" min="0" value="1" required></div>
                    <button class="boton sec" type="submit">Descontar</button>
                </form>
            @endif
        </div>
    @endif

    @php $u = auth()->user(); @endphp
    <div class="rejilla dos-iguales" style="margin-top:20px">
        <div class="tarjeta">
            <div class="titulo-tarjeta"><h2>Consentimientos</h2><span class="etiqueta gris derecha">{{ $consentimientos->count() }}</span></div>
            @forelse ($consentimientos as $c)
                <a class="fila espera" href="{{ route('consentimientos.documento', $c) }}" target="_blank">
                    <strong>{{ $c->plantilla->titulo }} <span class="sub">{{ $c->texto_version }}</span></strong>
                    <span>{{ \App\Domain\Consentimientos\Modelos\Consentimiento::MEDIOS[$c->medio] }} · registró {{ $c->registradoPor->nombre }} el {{ hora_local($c->creado_en) }}</span>
                </a>
            @empty
                <div class="vacio chico">Sin consentimientos registrados en esta atención.</div>
            @endforelse
            @if ($u->tienePermiso('registrar_consentimiento'))
                @if ($plantillas->isEmpty())
                    <div class="pie-tarjeta">No hay textos de consentimiento publicados.@if ($u->tienePermiso('gestionar_plantillas')) <a href="{{ route('plantillas.create') }}">Crear uno</a>.@endif</div>
                @else
                    <form class="ficha una-columna borde-arriba" method="post" action="{{ route('consentimientos.store', $atencion) }}" enctype="multipart/form-data">
                        @csrf
                        <div class="campo">
                            <label for="plantilla">1. Elige el texto e imprímelo para que el paciente lo firme</label>
                            <div class="en-linea">
                                <select id="plantilla" name="plantilla" required>
                                    @foreach ($plantillas as $p)<option value="{{ $p->uuid }}" data-imprimir="{{ route('consentimientos.imprimir', [$atencion, $p]) }}" @selected(old('plantilla') === $p->uuid)>{{ $p->titulo }} ({{ $p->version }})</option>@endforeach
                                </select>
                                <a class="boton sec" id="imprimir-consentimiento" target="_blank" href="{{ route('consentimientos.imprimir', [$atencion, $plantillas->first()]) }}">Imprimir</a>
                            </div>
                        </div>
                        <div class="campo">
                            <label for="medio">2. Medio de firma</label>
                            <select id="medio" name="medio">
                                @foreach (\App\Domain\Consentimientos\Modelos\Consentimiento::MEDIOS as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach
                            </select>
                        </div>
                        <div @class(['campo', 'invalido' => $errors->has('documento')])>
                            <label for="documento">3. Adjunta el documento firmado (PDF, JPG o PNG)</label>
                            <input id="documento" name="documento" type="file" accept=".pdf,.jpg,.jpeg,.png" required>
                            @error('documento')<div class="error">{{ $message }}</div>@enderror
                        </div>
                        <p class="ayuda" style="margin:0">El consentimiento informado lo firma el paciente a mano o con huella. La norma no permite firma electrónica del paciente.</p>
                        <div class="acciones"><button class="boton" type="submit">Registrar consentimiento</button></div>
                    </form>
                    <script>
                        document.getElementById('plantilla').addEventListener('change', e => document.getElementById('imprimir-consentimiento').href = e.target.selectedOptions[0].dataset.imprimir);
                    </script>
                @endif
            @endif
        </div>

        <div class="tarjeta">
            <div class="titulo-tarjeta">
                <h2>Recetas</h2>
                @if ($u->tienePermiso('emitir_receta') && $u->profesional())
                    <a class="boton chico derecha" href="{{ route('recetas.create', $atencion) }}">Nueva receta</a>
                @endif
            </div>
            @forelse ($recetas as $r)
                <a class="fila espera" href="{{ route('recetas.show', $r) }}">
                    <strong>{{ $r->items->pluck('denominacion_libre')->join(', ') }}</strong>
                    <span>{{ $r->estaFirmada() ? 'Firmada el '.hora_local($r->firmada_en) : 'Borrador sin firmar' }}</span>
                </a>
            @empty
                <div class="vacio chico">Sin recetas en esta atención.</div>
            @endforelse
        </div>
    </div>
@endsection
