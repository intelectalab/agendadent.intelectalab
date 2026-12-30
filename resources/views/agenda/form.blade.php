@extends('layout')
@section('titulo', $cita ? 'Reprogramar cita' : 'Nueva cita')

@section('contenido')
    <div class="migas"><a href="{{ route('agenda.index', ['fecha' => $valores['fecha']]) }}">Agenda</a> › {{ $cita ? 'Reprogramar cita' : 'Nueva cita' }}</div>
    <div class="encabezado"><h1>{{ $cita ? 'Reprogramar cita' : 'Nueva cita' }}</h1></div>

    @foreach ($adelantos ?? [] as $pa)
        <div class="aviso-adelanto">En «{{ $pa->titulo }}» lo ejecutado va {{ number_format($pa->adelantoClinico(), 1) }} puntos por delante de lo pagado (saldo {{ soles($pa->saldo()) }}). Solo es un aviso.</div>
    @endforeach
    @if ($errors->has('inicia_en'))
        <div class="error-caja">{{ $errors->first('inicia_en') }}</div>
    @endif

    <div class="tarjeta">
        <form class="ficha" method="post" action="{{ $cita ? route('agenda.citas.update', $cita) : route('agenda.citas.store') }}">
            @csrf
            @if ($cita) @method('put') @endif

            <div @class(['campo', 'ancho', 'invalido' => $errors->has('paciente')])>
                <label for="paciente">Paciente</label>
                @if ($cita)
                    <input type="hidden" name="paciente" value="{{ $valores['paciente'] }}">
                    <input id="paciente" value="{{ $cita->paciente->nombreCompleto() }}" disabled>
                @else
                    <select id="paciente" name="paciente" required>
                        <option value="">Selecciona un paciente</option>
                        @foreach ($pacientes as $p)
                            <option value="{{ $p->uuid }}" @selected(old('paciente', $valores['paciente']) === $p->uuid)>{{ $p->nombreCompleto() }} · {{ $p->tipo_documento }} {{ $p->numero_documento }}</option>
                        @endforeach
                    </select>
                    <div class="ayuda-campo">¿No está en la lista? <a href="{{ route('pacientes.create') }}">Registrar paciente</a></div>
                @endif
                @error('paciente')<div class="error">{{ $message }}</div>@enderror
            </div>

            <div @class(['campo', 'invalido' => $errors->has('profesional')])>
                <label for="profesional">Profesional</label>
                <select id="profesional" name="profesional" required>
                    <option value="">Selecciona</option>
                    @foreach ($profesionales as $pr)
                        <option value="{{ $pr->uuid }}" @selected(old('profesional', $valores['profesional']) === $pr->uuid)>{{ $pr->nombreCompleto() }}</option>
                    @endforeach
                </select>
                @error('profesional')<div class="error">{{ $message }}</div>@enderror
            </div>

            <div @class(['campo', 'invalido' => $errors->has('sillon')])>
                <label for="sillon">Sillón</label>
                <select id="sillon" name="sillon" required>
                    <option value="">Selecciona</option>
                    @foreach ($sillones as $s)
                        <option value="{{ $s->uuid }}" @selected(old('sillon', $valores['sillon']) === $s->uuid)>{{ $s->nombre }} · {{ $s->sede->nombre }}</option>
                    @endforeach
                </select>
                @error('sillon')<div class="error">{{ $message }}</div>@enderror
            </div>

            <div @class(['campo', 'invalido' => $errors->has('fecha')])>
                <label for="fecha">Fecha</label>
                <input id="fecha" type="date" name="fecha" value="{{ old('fecha', $valores['fecha']) }}" required>
                @error('fecha')<div class="error">{{ $message }}</div>@enderror
            </div>

            <div class="campo-doble">
                <div @class(['campo', 'invalido' => $errors->has('hora')])>
                    <label for="hora">Hora</label>
                    <input id="hora" type="time" name="hora" step="300" value="{{ old('hora', $valores['hora']) }}" required>
                    @error('hora')<div class="error">{{ $message }}</div>@enderror
                </div>
                <div @class(['campo', 'invalido' => $errors->has('duracion')])>
                    <label for="duracion">Duración</label>
                    <select id="duracion" name="duracion">
                        @foreach ($duraciones as $d)
                            <option value="{{ $d }}" @selected((int) old('duracion', $valores['duracion']) === $d)>{{ $d }} min</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div class="campo ancho">
                <label for="motivo">Motivo <span class="opcional">opcional</span></label>
                @if (! empty($valores['solicitud']))<input type="hidden" name="solicitud" value="{{ $valores['solicitud'] }}"><div class="sub">Confirma una solicitud hecha desde el portal del paciente.</div>@endif
                @if (! empty($valores['orden']))<input type="hidden" name="orden" value="{{ $valores['orden'] }}"><div class="sub">Cita de instalación de un trabajo de laboratorio.</div>@endif
                <input id="motivo" name="motivo" maxlength="255" value="{{ old('motivo', $valores['motivo']) }}" placeholder="Ej. Control, limpieza, evaluación">
            </div>

            <div class="acciones">
                <a class="boton sec" href="{{ $cita ? route('agenda.citas.show', $cita) : route('agenda.index', ['fecha' => $valores['fecha']]) }}">Cancelar</a>
                <button class="boton" type="submit">{{ $cita ? 'Guardar cambios' : 'Programar cita' }}</button>
            </div>
        </form>
    </div>
@endsection
