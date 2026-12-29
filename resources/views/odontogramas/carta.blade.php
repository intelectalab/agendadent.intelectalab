@php
    // Carta dental FDI en SVG. Cada pieza tiene cinco superficies seleccionables.
    $S = 36; $G = 7; $M = 20; $pad = 10; $k = 11;
    $filas = [];
    $perSup = [18,17,16,15,14,13,12,11,21,22,23,24,25,26,27,28];
    $perInf = [48,47,46,45,44,43,42,41,31,32,33,34,35,36,37,38];
    $decSup = [55,54,53,52,51,61,62,63,64,65];
    $decInf = [85,84,83,82,81,71,72,73,74,75];
    if ($dentadura !== 'decidua') $filas[] = [$perSup, 'sup', 0];
    if ($dentadura !== 'permanente') $filas[] = [$decSup, 'sup', 3];
    if ($dentadura !== 'permanente') $filas[] = [$decInf, 'inf', 3];
    if ($dentadura !== 'decidua') $filas[] = [$perInf, 'inf', 0];
    $altoFila = 18 + 18 + $S + 14;
    $ancho = $pad * 2 + 16 * $S + 15 * $G + $M;
    $alto = count($filas) * $altoFila + 26;
    $porPieza = $hallazgos->groupBy('pieza_fdi');
    $colorSup = function ($pieza, $sup) use ($porPieza) {
        $h = ($porPieza[$pieza] ?? collect())->where('superficie', $sup)->last();
        return $h ? $h->catalogo->color : null;
    };
@endphp
<svg class="carta-dental {{ $editable ? 'editable' : '' }}" viewBox="0 0 {{ $ancho }} {{ $alto }}" role="img" aria-label="Odontograma">
    @foreach ($filas as $f => [$piezas, $arcada, $desfase])
        @php $y0 = $f * $altoFila + ($f >= count($filas) / 2 ? 26 : 0); @endphp
        @if ($f == count($filas) / 2)
            <line class="linea-media-h" x1="{{ $pad }}" x2="{{ $ancho - $pad }}" y1="{{ $y0 - 13 }}" y2="{{ $y0 - 13 }}" />
        @endif
        @foreach ($piezas as $i => $p)
            @php
                $col = $i + $desfase;
                $x = $pad + $col * ($S + $G) + ($col >= 8 ? $M - $G : 0);
                $cuad = intdiv($p, 10);
                $mesialDerecha = in_array($cuad, [1, 4, 5, 8]);
                if ($arcada === 'sup') { $yRec = $y0; $yNum = $y0 + 29; $y = $y0 + 36; }
                else { $y = $y0; $yNum = $y0 + $S + 13; $yRec = $y0 + $S + 16; }
                $sup = [
                    'top' => $arcada === 'sup' ? 'vestibular' : 'palatina_lingual',
                    'bottom' => $arcada === 'sup' ? 'palatina_lingual' : 'vestibular',
                    'left' => $mesialDerecha ? 'distal' : 'mesial',
                    'right' => $mesialDerecha ? 'mesial' : 'distal',
                    'center' => 'oclusal_incisal',
                ];
                $poligonos = [
                    'top' => [[$x,$y],[$x+$S,$y],[$x+$S-$k,$y+$k],[$x+$k,$y+$k]],
                    'bottom' => [[$x,$y+$S],[$x+$S,$y+$S],[$x+$S-$k,$y+$S-$k],[$x+$k,$y+$S-$k]],
                    'left' => [[$x,$y],[$x+$k,$y+$k],[$x+$k,$y+$S-$k],[$x,$y+$S]],
                    'right' => [[$x+$S,$y],[$x+$S-$k,$y+$k],[$x+$S-$k,$y+$S-$k],[$x+$S,$y+$S]],
                ];
                $deLaPieza = $porPieza[$p] ?? collect();
                $completos = $deLaPieza->filter(fn ($h) => $h->superficie === null);
                $recuadro = $completos->concat($deLaPieza->whereNotNull('superficie'))->unique('catalogo_hallazgo_id')->take(2);
            @endphp
            <g class="pieza" data-pieza="{{ $p }}" style="--i: {{ $col }}">
                <rect class="recuadro" x="{{ $x - 2 }}" y="{{ $yRec }}" width="{{ $S + 4 }}" height="16" rx="3" />
                @foreach ($recuadro as $j => $h)
                    <text class="sigla {{ $h->catalogo->color }}" x="{{ $x + $S / 2 }}" y="{{ $yRec + ($recuadro->count() > 1 ? 7 + $j * 7 : 11.5) }}" font-size="{{ $recuadro->count() > 1 ? 6 : 7.5 }}">{{ $h->catalogo->corto() }}<title>{{ $h->catalogo->nombre }}</title></text>
                @endforeach
                <text class="numero" x="{{ $x + $S / 2 }}" y="{{ $yNum }}" data-pieza="{{ $p }}" data-superficie="">{{ $p }}</text>
                @foreach ($poligonos as $lado => $pts)
                    <polygon class="sup {{ $colorSup($p, $sup[$lado]) }}" data-pieza="{{ $p }}" data-superficie="{{ $sup[$lado] }}"
                        points="{{ collect($pts)->map(fn ($q) => $q[0].','.$q[1])->join(' ') }}"><title>Pieza {{ $p }} · {{ \App\Domain\Odontograma\Modelos\Hallazgo::SUPERFICIES[$sup[$lado]] }}</title></polygon>
                @endforeach
                <rect class="sup {{ $colorSup($p, 'oclusal_incisal') }}" data-pieza="{{ $p }}" data-superficie="oclusal_incisal" x="{{ $x + $k }}" y="{{ $y + $k }}" width="{{ $S - 2 * $k }}" height="{{ $S - 2 * $k }}"><title>Pieza {{ $p }} · Oclusal / incisal</title></rect>
                @foreach ($completos->take(1) as $h)
                    <rect class="anillo {{ $h->catalogo->color }}" x="{{ $x - 3 }}" y="{{ $y - 3 }}" width="{{ $S + 6 }}" height="{{ $S + 6 }}" rx="5" />
                @endforeach
            </g>
        @endforeach
    @endforeach
    <line class="linea-media" x1="{{ $pad + 8 * ($S + $G) + ($M - $G) / 2 - $G / 2 }}" x2="{{ $pad + 8 * ($S + $G) + ($M - $G) / 2 - $G / 2 }}" y1="0" y2="{{ $alto }}" />
</svg>
