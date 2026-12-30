@foreach ($campos as $c)
    @php $n = 'r['.$c['clave'].']'; $v = old('r.'.$c['clave']); $err = $errors->first('r.'.$c['clave']); @endphp
    <div @class(['campo', 'invalido' => $err])>
        <label for="f-{{ $c['clave'] }}">{{ $c['etiqueta'] }} @unless ($c['obligatorio'])<span class="opcional">opcional</span>@endunless</label>
        @switch($c['tipo'])
            @case('parrafo')<textarea id="f-{{ $c['clave'] }}" name="{{ $n }}" rows="3" maxlength="3000">{{ $v }}</textarea>@break
            @case('si_no')<div class="segmentado"><label><input type="radio" name="{{ $n }}" value="si" @checked($v === 'si')> Sí</label><label><input type="radio" name="{{ $n }}" value="no" @checked($v === 'no')> No</label></div>@break
            @case('opciones')<select id="f-{{ $c['clave'] }}" name="{{ $n }}"><option value="">Elige una</option>@foreach ($c['opciones'] ?? [] as $o)<option @selected($v === $o)>{{ $o }}</option>@endforeach</select>@break
            @case('fecha')<input id="f-{{ $c['clave'] }}" type="date" name="{{ $n }}" value="{{ $v }}">@break
            @case('numero')<input id="f-{{ $c['clave'] }}" type="number" step="any" name="{{ $n }}" value="{{ $v }}">@break
            @default<input id="f-{{ $c['clave'] }}" name="{{ $n }}" maxlength="300" value="{{ $v }}">
        @endswitch
        @if ($err)<div class="error">{{ $err }}</div>@endif
    </div>
@endforeach
