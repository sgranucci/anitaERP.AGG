@extends("theme.$theme.layout")

@section('titulo')
    Recibos del empleado
@endsection

@section('contenido')
@php
    $fmt = fn ($n) => number_format((float) $n, 2, ',', '.');
    $fecha = fn ($f) => $f ? \Carbon\Carbon::parse($f)->format('d/m/Y') : '—';
    $periodoFmt = fn ($p) => strlen((string) $p) === 6 ? substr($p, 4, 2).'/'.substr($p, 0, 4) : (string) $p;
    $tipos = \App\Models\Sueldos\Liquidacion_Sueldos::TIPOS;
    $estados = \App\Models\Sueldos\Liquidacion_Sueldos::ESTADOS;
@endphp
<div class="row">
    <div class="col-lg-12">
        @include('includes.mensaje')
        <div class="card card-info">
            <div class="card-header d-flex flex-wrap align-items-center justify-content-between">
                <h3 class="card-title mb-0">
                    Recibos de {{ $empleado->nombre }}
                    <small class="text-muted">· Legajo {{ $empleado->legajo }}</small>
                </h3>
                <div class="card-tools ml-auto">
                    <a href="{{ route('consultar_empleado_sueldos') }}" class="btn btn-light btn-sm">
                        <i class="fa fa-arrow-left"></i> Volver a empleados
                    </a>
                </div>
            </div>
            <div class="card-body py-2 border-bottom">
                <span class="mr-3"><strong>Empresa:</strong> {{ $empleado->empresa->nombre ?? '—' }}</span>
                <span class="mr-3"><strong>CUIL:</strong> {{ $empleado->cuil ?: '—' }}</span>
                <span class="mr-3">
                    <strong>{{ $fechaTipo === 'pago' ? 'Fecha de pago' : 'Fecha de liquidación' }}:</strong>
                    {{ $fecha($desde) }} al {{ $fecha($hasta) }}
                </span>
                <span class="mr-3"><strong>Recibos:</strong> {{ number_format((int) $totales->cantidad, 0, ',', '.') }}</span>
                <span class="mr-3"><strong>Bruto:</strong> {{ $fmt($totales->bruto) }}</span>
                <span class="mr-3"><strong>Descuentos:</strong> {{ $fmt($totales->descuentos) }}</span>
                <span><strong>Neto a pagar:</strong> {{ $fmt($totales->neto) }}</span>
                <div class="small text-muted mt-1">No incluye liquidaciones anuladas.</div>
                @if ((int) $totales->cantidad > 0)
                    <form method="get" action="{{ route('pdf_recibos_empleado_sueldos') }}" target="_blank" rel="noopener" class="mt-2 mb-0">
                        <input type="hidden" name="empleado_id" value="{{ $empleado->id }}">
                        <input type="hidden" name="fecha_desde" value="{{ $desde }}">
                        <input type="hidden" name="fecha_hasta" value="{{ $hasta }}">
                        <input type="hidden" name="fecha_tipo" value="{{ $fechaTipo }}">
                        <button type="submit" class="btn btn-sm btn-outline-danger" id="btn-pdf-recibos-empleado"
                                @if ((int) $totales->cantidad > $maxPdf) disabled title="El PDF admite hasta {{ $maxPdf }} recibos. Reduzca el rango." @endif>
                            <i class="fa fa-file-pdf-o"></i> Ver todos los recibos en PDF ({{ (int) $totales->cantidad }})
                        </button>
                    </form>
                @endif
            </div>
            <div class="card-body table-responsive p-0">
                <table class="table table-striped table-bordered table-hover mb-0">
                    <thead style="background-color:#85C1E9;color:#17202A;">
                        <tr>
                            <th>Liq.</th>
                            <th>Tipo</th>
                            <th>Período</th>
                            <th>F. liquidación</th>
                            <th>F. pago</th>
                            <th>Estado</th>
                            <th>Recibo</th>
                            <th class="text-right">Bruto</th>
                            <th class="text-right">Descuentos</th>
                            <th class="text-right">Neto a pagar</th>
                            <th class="text-nowrap" style="width:70px">Ver</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($recibos as $r)
                            <tr>
                                <td>{{ $r->liq_numero }}</td>
                                <td>{{ $tipos[$r->liq_tipo] ?? $r->liq_tipo }}</td>
                                <td>{{ $periodoFmt($r->liq_periodo) }}</td>
                                <td>{{ $fecha($r->liq_fecha_liquidacion) }}</td>
                                <td>{{ $fecha($r->liq_fecha_pago) }}</td>
                                <td>{{ $estados[$r->liq_estado] ?? $r->liq_estado }}</td>
                                <td>{{ $r->numero_recibo }}</td>
                                <td class="text-right">{{ $fmt($r->total_bruto) }}</td>
                                <td class="text-right">{{ $fmt($r->total_descuentos) }}</td>
                                <td class="text-right">{{ $fmt($r->neto_a_pagar) }}</td>
                                <td class="text-nowrap">
                                    <a href="{{ route('preview_recibo_liquidacion_sueldos', ['id' => $r->liquidacion_id, 'reciboId' => $r->id]) }}"
                                       target="_blank" rel="noopener" class="btn-accion-tabla tooltipsC" title="Ver recibo">
                                        <i class="fa fa-eye"></i>
                                    </a>
                                    <a href="{{ route('pdf_recibo_liquidacion_sueldos', ['id' => $r->liquidacion_id, 'reciboId' => $r->id]) }}"
                                       target="_blank" rel="noopener" class="btn-accion-tabla tooltipsC" title="PDF del recibo">
                                        <i class="fa fa-file-pdf-o"></i>
                                    </a>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="11" class="text-center text-muted py-4">
                                    Este empleado no tiene recibos en el rango de fechas indicado.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
{{ $recibos->links() }}
@endsection
