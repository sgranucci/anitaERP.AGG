@php
    $paramsExport = array_merge(
        ['formato' => 'PDF', 'busqueda' => $busqueda ?? '', 'id' => $id],
        $queryExtra ?? [],
    );
    $paramsExcel = array_merge($paramsExport, ['formato' => 'EXCEL']);
    $paramsCsv = array_merge($paramsExport, ['formato' => 'CSV']);
    $variant = $variant ?? 'app';
@endphp
@if ($variant === 'compact')
    <span class="d-inline-flex align-items-center flex-nowrap ml-1" style="gap:.35rem;" role="group" aria-label="Exportar listado">
        <a href="{{ route($ruta, $paramsExport) }}" class="btn btn-sm bg-danger" title="Exportar PDF">
            <i class="fas fa-file-pdf"></i> Pdf
        </a>
        <a href="{{ route($ruta, $paramsExcel) }}" class="btn btn-sm bg-success" title="Exportar Excel">
            <i class="fas fa-file-excel"></i> Excel
        </a>
        <a href="{{ route($ruta, $paramsCsv) }}" class="btn btn-sm bg-warning" title="Exportar CSV">
            <i class="fas fa-file-csv"></i> Csv
        </a>
    </span>
@else
    <a href="{{ route($ruta, $paramsExport) }}" class="btn btn-app bg-danger">
        <i class="fas fa-file-pdf"></i> Pdf
    </a>
    <a href="{{ route($ruta, $paramsExcel) }}" class="btn btn-app bg-success">
        <i class="fas fa-file-excel"></i> Excel
    </a>
    <a href="{{ route($ruta, $paramsCsv) }}" class="btn btn-app bg-warning">
        <i class="fas fa-file-csv"></i> Csv
    </a>
@endif
