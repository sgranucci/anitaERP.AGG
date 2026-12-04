@php
    $idx = $idx ?? 0;
    $medio = $medio ?? [];
    $ro = $ro ?? false;
@endphp
<tr class="ri-medio-row">
    <td>
        @if (! empty($medio['id']))
            <input type="hidden" name="medios[{{ $idx }}][id]" value="{{ $medio['id'] }}">
        @endif
        <div class="d-flex flex-nowrap align-items-center tm-cuentacaja-campo" style="gap:4px;">
            <input type="hidden" name="medios[{{ $idx }}][cuentacaja_id]" class="cuentacaja_id ri-medio-cuentacaja-id"
                   value="{{ $medio['cuentacaja_id'] ?? '' }}">
            @if (! $ro)
                <button type="button" title="Consulta cuentas (F1)" class="btn-accion-tabla consultacuentacaja flex-shrink-0">
                    <i class="fa fa-search text-primary"></i>
                </button>
            @endif
            <input type="text" name="medios[{{ $idx }}][cuentacaja_codigo]"
                   class="form-control form-control-sm codigocuentacaja ri-medio-codigo"
                   value="{{ $medio['cuentacaja_codigo'] ?? '' }}"
                   placeholder="Cód." autocomplete="off"
                   style="width:5.5rem;flex-shrink:0;"
                   {{ $ro ? 'readonly' : '' }}>
            <input type="text" name="medios[{{ $idx }}][cuentacaja_nombre]"
                   class="form-control form-control-sm descripcioncuentacaja ri-medio-nombre text-truncate"
                   value="{{ $medio['cuentacaja_nombre'] ?? '' }}"
                   placeholder="Descripción" readonly
                   style="min-width:0;flex:1 1 auto;">
        </div>
        <input type="hidden" name="medios[{{ $idx }}][moneda_id]" class="ri-medio-moneda" value="{{ $medio['moneda_id'] ?? 1 }}">
        <input type="hidden" name="medios[{{ $idx }}][cotizacion]" class="ri-medio-cotizacion" value="{{ $medio['cotizacion'] ?? 1 }}">
    </td>
    <td>
        @php
            $montoMedio = $medio['monto'] ?? null;
            $montoMedioTxt = ($montoMedio === null || $montoMedio === '')
                ? ''
                : number_format((float) $montoMedio, 2, '.', '');
        @endphp
        {{-- Vacío (no 0.00): min=0.01 + 0 en solapa oculta bloquea el submit HTML5 sin mensaje. --}}
        <input type="number" step="0.01" min="0.01" name="medios[{{ $idx }}][monto]"
               class="form-control form-control-sm ri-medio-monto text-right"
               value="{{ $montoMedioTxt }}"
               {{ $ro ? 'readonly' : '' }}>
    </td>
    <td class="text-center">
        @if (! $ro)
            <button type="button" class="btn-accion-tabla ri-quitar-medio" title="Quitar">
                <i class="fa fa-times-circle text-danger"></i>
            </button>
        @endif
    </td>
</tr>
