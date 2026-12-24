@php
    use App\Support\Stock\StkmovIntAgrupacionReporteFiltros;

    $lineaActual = StkmovIntAgrupacionReporteFiltros::linea($filtros['linea'] ?? null);
    $opcionesLinea = $opciones_linea ?? StkmovIntAgrupacionReporteFiltros::opcionesLinea();
    $consultadoChips = ! empty($consultado);

    $urlLinea = function (string $linea) use ($filtros, $consultadoChips) {
        $q = [
            'fecha_desde' => $filtros['fecha_desde'] ?? '',
            'fecha_hasta' => $filtros['fecha_hasta'] ?? '',
            'dto_cobro' => number_format((float) ($filtros['dto_cobro'] ?? StkmovIntAgrupacionReporteFiltros::DTO_COBRO_DEFAULT), 2, '.', ''),
            'linea' => $linea,
        ];
        if ($consultadoChips) {
            $q['consultar'] = 1;
        }

        return route('reporte_stkmov_int_agrupacion', array_filter($q, static fn ($v) => $v !== null && $v !== ''));
    };
@endphp
<div class="d-flex flex-wrap align-items-center mb-3" data-listado-filtros-externos>
    <span class="text-muted small mr-2 mb-1"><i class="fa fa-industry"></i> Línea:</span>
    <div class="btn-group btn-group-sm flex-wrap mb-1" role="group" aria-label="Filtro de línea">
        @foreach ($opcionesLinea as $codigoLinea => $etiquetaLinea)
            @php
                $activo = $lineaActual === $codigoLinea;
                $esTodos = $codigoLinea === StkmovIntAgrupacionReporteFiltros::LINEA_TODOS;
                if ($esTodos) {
                    $claseChip = $activo ? 'btn-primary' : 'btn-outline-primary';
                } else {
                    $claseChip = $activo ? 'btn-info' : 'btn-outline-info';
                }
            @endphp
            <a href="{{ $urlLinea($codigoLinea) }}"
               class="btn js-chip-linea {{ $claseChip }}"
               data-linea="{{ $codigoLinea }}"
               data-consultado="{{ $consultadoChips ? '1' : '0' }}">
                {{ $etiquetaLinea }}
            </a>
        @endforeach
    </div>
</div>
