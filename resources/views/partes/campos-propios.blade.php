{{-- Campos propios de la clínica para una ficha. Variables: $ambito, $entidad (modelo con uuid), $bloqueado (bool), $permiso --}}
@php
    $camposPropios = \App\Domain\Campos\Modelos\CampoPersonalizado::delAmbito($ambito);
    $valoresPropios = $camposPropios->isNotEmpty() ? \App\Domain\Campos\Modelos\CampoPersonalizado::valores($ambito, $entidad->id) : [];
    $editable = ! ($bloqueado ?? false) && auth()->user()->tienePermiso($permiso ?? 'registrar_atencion');
@endphp
@if ($camposPropios->isNotEmpty())
    <div class="tarjeta campos-propios">
        <div class="titulo-tarjeta"><h2>Datos adicionales</h2><span class="sub derecha">Propios de la clínica</span></div>
        @if ($editable)
            <form method="post" action="{{ route('campos.valores', [$ambito, $entidad->uuid]) }}" class="ficha una-columna">
                @csrf
                @error('campos')<div class="error">{{ $message }}</div>@enderror
                @foreach ($camposPropios as $c)
                    @php $nombre = 'campos['.$c->uuid.']'; $v = old('campos.'.$c->uuid, $valoresPropios[$c->id] ?? null); @endphp
                    <div @class(['campo', 'invalido' => $errors->has('campos.'.$c->uuid)])>
                        <label for="cp-{{ $c->id }}">{{ $c->etiqueta }} @unless ($c->obligatorio)<span class="opcional">opcional</span>@endunless</label>
                        @switch($c->tipo)
                            @case('texto_largo')<textarea id="cp-{{ $c->id }}" name="{{ $nombre }}" rows="2" maxlength="5000">{{ $v }}</textarea>@break
                            @case('numero')<input id="cp-{{ $c->id }}" type="number" step="any" name="{{ $nombre }}" value="{{ $v }}">@break
                            @case('fecha')<input id="cp-{{ $c->id }}" type="date" name="{{ $nombre }}" value="{{ $v }}">@break
                            @case('seleccion')<select id="cp-{{ $c->id }}" name="{{ $nombre }}"><option value="">—</option>@foreach ($c->opciones ?? [] as $o)<option @selected($v === $o)>{{ $o }}</option>@endforeach</select>@break
                            @case('booleano')<select id="cp-{{ $c->id }}" name="{{ $nombre }}"><option value="">—</option><option value="1" @selected($v === '1')>Sí</option><option value="0" @selected($v === '0')>No</option></select>@break
                            @default<input id="cp-{{ $c->id }}" name="{{ $nombre }}" maxlength="255" value="{{ $v }}">
                        @endswitch
                        @error('campos.'.$c->uuid)<div class="error">{{ $message }}</div>@enderror
                    </div>
                @endforeach
                <div class="acciones"><button class="boton sec chico">Guardar datos adicionales</button></div>
            </form>
        @else
            <dl class="datos">
                @foreach ($camposPropios as $c)<dt>{{ $c->etiqueta }}</dt><dd>{{ $c->mostrar($valoresPropios[$c->id] ?? null) }}</dd>@endforeach
            </dl>
        @endif
    </div>
@endif
