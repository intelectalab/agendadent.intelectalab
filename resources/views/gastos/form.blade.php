@extends('layout')
@section('titulo', 'Registrar gasto')

@section('contenido')
    @php use App\Domain\Gastos\Modelos\Gasto; @endphp
    <div class="migas">
        @if (auth()->user()->tienePermiso('ver_gastos'))<a href="{{ route('gastos.index') }}">Gastos</a>@else<a href="{{ route('caja.index') }}">Caja</a>@endif / Registrar
    </div>
    <div class="encabezado">
        <div>
            <h1>Registrar gasto</h1>
            <div class="sub">{{ $sede?->nombre }}{{ $caja ? ' · caja abierta con '.soles($caja->montosSistema()['efectivo'] ?? 0).' en efectivo' : ' · caja cerrada' }}</div>
        </div>
    </div>

    <div class="tarjeta">
        <form class="ficha" method="post" action="{{ route('gastos.store') }}" enctype="multipart/form-data" novalidate data-gasto>
            @csrf
            <div @class(['campo', 'invalido' => $errors->has('categoria_id')])>
                <label for="categoria_id">Categoría</label>
                <select id="categoria_id" name="categoria_id" required>
                    <option value="">Elige una</option>
                    @foreach ($categorias as $c)
                        <option value="{{ $c->id }}" @selected(old('categoria_id') == $c->id)>{{ $c->nombre }} · {{ mb_strtolower(\App\Domain\Gastos\Modelos\CategoriaGasto::TIPOS[$c->tipo]) }}</option>
                    @endforeach
                </select>
                @error('categoria_id')<div class="error">{{ $message }}</div>@enderror
            </div>
            <div @class(['campo', 'invalido' => $errors->has('emitido_el')])>
                <label for="emitido_el">Fecha del comprobante</label>
                <input id="emitido_el" name="emitido_el" type="date" value="{{ old('emitido_el', now(config('agendadent.zona_horaria'))->toDateString()) }}" max="{{ now(config('agendadent.zona_horaria'))->toDateString() }}" required>
                @error('emitido_el')<div class="error">{{ $message }}</div>@enderror
            </div>
            <div @class(['campo', 'invalido' => $errors->has('proveedor_nombre')])>
                <label for="proveedor_nombre">Proveedor</label>
                <input id="proveedor_nombre" name="proveedor_nombre" value="{{ old('proveedor_nombre') }}" maxlength="150" required placeholder="Razón social o nombre">
                @error('proveedor_nombre')<div class="error">{{ $message }}</div>@enderror
            </div>
            <div @class(['campo', 'invalido' => $errors->has('proveedor_ruc')])>
                <label for="proveedor_ruc">RUC del proveedor <span class="opcional">opcional</span></label>
                <input id="proveedor_ruc" name="proveedor_ruc" value="{{ old('proveedor_ruc') }}" inputmode="numeric" maxlength="11" placeholder="11 dígitos">
                @error('proveedor_ruc')<div class="error">{{ $message }}</div>@enderror
            </div>
            <div class="campo">
                <label for="tipo_comprobante">Comprobante</label>
                <select id="tipo_comprobante" name="tipo_comprobante">
                    @foreach (Gasto::COMPROBANTES as $v => $t)<option value="{{ $v }}" @selected(old('tipo_comprobante', 'boleta') === $v)>{{ $t }}</option>@endforeach
                </select>
            </div>
            <div class="campo dos-campos">
                <div><label for="serie">Serie</label><input id="serie" name="serie" value="{{ old('serie') }}" maxlength="20" placeholder="F001"></div>
                <div><label for="numero">Número</label><input id="numero" name="numero" value="{{ old('numero') }}" maxlength="20" placeholder="000123"></div>
            </div>
            <div class="campo ancho">
                <label for="descripcion">Detalle <span class="opcional">opcional</span></label>
                <input id="descripcion" name="descripcion" value="{{ old('descripcion') }}" maxlength="255" placeholder="Qué se compró o pagó">
            </div>
            <div @class(['campo', 'invalido' => $errors->has('subtotal')])>
                <label for="subtotal">Subtotal ({{ config('agendadent.moneda') }})</label>
                <input id="subtotal" name="subtotal" type="number" step="0.01" min="0" value="{{ old('subtotal') }}" required>
                @error('subtotal')<div class="error">{{ $message }}</div>@enderror
            </div>
            <div class="campo">
                <label for="igv">IGV del comprobante ({{ config('agendadent.moneda') }})</label>
                <input id="igv" name="igv" type="number" step="0.01" min="0" value="{{ old('igv', '0.00') }}">
                <p class="ayuda">Cópialo tal como figura en el comprobante.</p>
            </div>
            <div class="total-gasto ancho"><span>Total</span><strong data-total-gasto>{{ config('agendadent.moneda') }} 0.00</strong></div>
            <div class="campo">
                <label for="forma_pago">Forma de pago</label>
                <select id="forma_pago" name="forma_pago">
                    @foreach (Gasto::FORMAS_PAGO as $v => $t)<option value="{{ $v }}" @selected(old('forma_pago', 'efectivo') === $v)>{{ $t }}</option>@endforeach
                </select>
            </div>
            <div class="campo">
                <label>Estado</label>
                <label class="casilla"><input type="hidden" name="pagado" value="0"><input type="checkbox" name="pagado" value="1" @checked(old('pagado', '1') == '1')> Ya está pagado</label>
                <label @class(['casilla', 'invalido' => $errors->has('desde_caja')]) data-desde-caja>
                    <input type="hidden" name="desde_caja" value="0"><input type="checkbox" name="desde_caja" value="1" @checked(old('desde_caja', $caja ? '1' : '0') == '1') @disabled(! $caja)>
                    Sale del efectivo de la caja {{ $caja ? '' : '(no hay caja abierta)' }}
                </label>
                @error('desde_caja')<div class="error">{{ $message }}</div>@enderror
            </div>
            <div @class(['campo ancho', 'invalido' => $errors->has('documento')])>
                <label for="documento">Foto o PDF del comprobante <span class="opcional">opcional</span></label>
                <input id="documento" name="documento" type="file" accept=".pdf,.jpg,.jpeg,.png" capture="environment">
                @error('documento')<div class="error">{{ $message }}</div>@enderror
            </div>
            <div class="acciones">
                <a class="boton sec" href="{{ url()->previous() }}">Cancelar</a>
                <button class="boton" type="submit">Registrar gasto</button>
            </div>
        </form>
    </div>
@endsection
