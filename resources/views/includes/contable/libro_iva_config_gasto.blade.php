@php
    $lidGasto = $lidGasto ?? ['lleva_iva' => false, 'alicuota_esperada' => null, 'importe_minimo' => null];
    $lidSoloLectura = $soloLectura ?? false;
@endphp
@if (\App\Support\Contable\LibroIvaDigital\LibroIvaConfigSupport::algunaActiva())
<div class="form-group row">
    <label class="col-lg-3 col-form-label">Libro IVA</label>
    <div class="col-lg-8">
        <input type="hidden" name="lid_lleva_iva" value="0" @disabled($lidSoloLectura)>
        <div class="form-check mt-2">
            <input type="checkbox" class="form-check-input" id="lid_lleva_iva" name="lid_lleva_iva" value="1"
                   @checked(old('lid_lleva_iva', $lidGasto['lleva_iva'] ? '1' : '0') === '1') @disabled($lidSoloLectura)>
            <label class="form-check-label" for="lid_lleva_iva">Lleva IVA (si se carga sin IVA, el Libro IVA Digital lo marca como alerta V09)</label>
        </div>
        <div class="form-row mt-2">
            <div class="col-md-5">
                <label for="lid_alicuota_esperada" class="small mb-0">Alícuota esperada</label>
                <select name="lid_alicuota_esperada" id="lid_alicuota_esperada" class="form-control form-control-sm" @disabled($lidSoloLectura)>
                    <option value="">Cualquiera</option>
                    @foreach (\App\Support\Contable\LibroIvaDigital\LibroIvaConfigGastoSupport::ALICUOTAS as $valor => $texto)
                        <option value="{{ $valor }}" @selected((string) old('lid_alicuota_esperada', $lidGasto['alicuota_esperada']) === (string) $valor)>{{ $texto }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-5">
                <label for="lid_importe_minimo" class="small mb-0">Importe mínimo para avisar</label>
                <input type="number" step="0.01" min="0" name="lid_importe_minimo" id="lid_importe_minimo" class="form-control form-control-sm"
                       placeholder="el de la empresa" value="{{ old('lid_importe_minimo', $lidGasto['importe_minimo']) }}" @disabled($lidSoloLectura)>
            </div>
        </div>
    </div>
</div>
@endif
