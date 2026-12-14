@extends("theme.$theme.layout")
@section('titulo')
    Importar vacaciones reales
@endsection

@section('contenido')
<div class="row">
    <div class="col-lg-12">
        @include('includes.mensaje')
        <div class="card card-info">
            <div class="card-header">
                <h3 class="card-title">Importar fechas reales de vacaciones</h3>
            </div>
            <div class="card-body">
                <p>
                    En el legajo hay dos datos distintos. El <strong>planificado</strong> es cuántos días le corresponden:
                    sale de la tabla de vacaciones del empleado y de la antigüedad, y se ve en los saldos de la solapa
                    <strong>Vacaciones / Ausencias</strong>. No es una fecha.
                </p>
                <p>
                    En el legajo hay dos salidas, como en Anita: <strong>Fecha programada</strong> (vacempl)
                    y <strong>Fecha real</strong> (vacreal). Si se enferma, la real cambia y la programada queda.
                    <strong>Desde / Hasta</strong> es el tramo que liquida. <strong>Días</strong> es la cantidad de ese tramo,
                    <strong>Imputa</strong> es el año del período (202601 queda como 2026) y el estado queda
                    <strong>Planificada</strong>. El hasta se calcula en días corridos: salida más la cantidad, menos un día.
                    Planificada no descuenta el saldo. Solo <strong>Tomada</strong> y <strong>Liquidada</strong> lo hacen.
                </p>
                <p class="mb-0">
                    El Excel es el listado de fechas reales (Empresa, Legajo, Nombre, Período de vaca, Tabla, Días vac., Salida, Cantidad).
                    La cantidad del tramo es la columna Cantidad, no Días vac. Cada fila se carga en la empresa y el legajo de esa fila.
                    Se reemplazan las planificadas que vinieron de Anita o de una importación anterior de este Excel, de los años del archivo.
                    No se pisan las cargadas a mano, ni las tomadas, ni las liquidadas, y no se generan novedades de liquidación.
                </p>
            </div>
            <form action="{{ route('previsualizar_vacaciones_reales_sueldos') }}" method="POST" enctype="multipart/form-data" class="form-horizontal">
                @csrf
                <div class="card-body border-top">
                    <div class="form-group row mb-0">
                        <label class="col-lg-2 col-form-label" for="archivo">Excel</label>
                        <div class="col-lg-6">
                            <input type="file" name="archivo" id="archivo" class="form-control" accept=".xlsx,.xls" required>
                            @error('archivo')
                                <span class="text-danger small">{{ $message }}</span>
                            @enderror
                        </div>
                        <div class="col-lg-4">
                            <button type="submit" class="btn btn-info">
                                <i class="fa fa-search"></i> Previsualizar
                            </button>
                        </div>
                    </div>
                </div>
            </form>
        </div>

        @if ($resultado)
            <div class="card card-primary">
                <div class="card-header">
                    <h3 class="card-title">{{ ! empty($resultado['dry_run']) ? 'Previsualización' : 'Resultado' }}</h3>
                </div>
                <div class="card-body">
                    <ul>
                        <li>Filas del Excel: {{ $resultado['leidas'] }} (únicas {{ $resultado['unicas'] }}, duplicadas idénticas omitidas {{ $resultado['duplicadas'] }})</li>
                        <li>Tramos a cargar: {{ $resultado['listas'] }} @if (! empty($resultado['importadas'])) (grabados {{ $resultado['importadas'] }}) @endif</li>
                        <li>Años: {{ $resultado['anios'] === [] ? '—' : implode(', ', $resultado['anios']) }}</li>
                        <li>Planificadas previas que se reemplazan: {{ $resultado['reemplazar'] }}</li>
                        <li>Novedades activas de esas planificadas que se anulan: {{ $resultado['novedades_a_anular'] }}</li>
                        <li>Sin legajo: {{ $resultado['sin_empleado_total'] ?? count($resultado['sin_empleado']) }}</li>
                        <li>No se pisan (manual, tomada, liquidada o ya liquidada en sueldos, misma fecha): {{ $resultado['omitidas_total'] ?? count($resultado['omitidas_protegidas']) }}</li>
                        <li>Planificadas que se dejan porque ya entraron en una liquidación cerrada: {{ $resultado['dejadas_por_liquidacion_total'] ?? 0 }}</li>
                    </ul>

                    @if ($resultado['errores'] !== [])
                        <div class="alert alert-danger">
                            <ul class="mb-0">
                                @foreach ($resultado['errores'] as $error)
                                    <li>{{ $error }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif

                    @if ($resultado['sin_empleado'] !== [])
                        <h6>Sin legajo @if (($resultado['sin_empleado_total'] ?? 0) > count($resultado['sin_empleado'])) (se listan {{ count($resultado['sin_empleado']) }} de {{ $resultado['sin_empleado_total'] }}) @endif</h6>
                        <ul>
                            @foreach ($resultado['sin_empleado'] as $linea)
                                <li>{{ $linea }}</li>
                            @endforeach
                        </ul>
                    @endif

                    @if (($resultado['dejadas_por_liquidacion'] ?? []) !== [])
                        <h6>Se dejan porque ya se liquidaron</h6>
                        <ul>
                            @foreach ($resultado['dejadas_por_liquidacion'] as $linea)
                                <li>{{ $linea }}</li>
                            @endforeach
                        </ul>
                    @endif

                    @if ($resultado['omitidas_protegidas'] !== [])
                        <h6>No se pisan @if (($resultado['omitidas_total'] ?? 0) > count($resultado['omitidas_protegidas'])) (se listan {{ count($resultado['omitidas_protegidas']) }} de {{ $resultado['omitidas_total'] }}) @endif</h6>
                        <ul>
                            @foreach ($resultado['omitidas_protegidas'] as $linea)
                                <li>{{ $linea }}</li>
                            @endforeach
                        </ul>
                    @endif

                    @if ($resultado['muestra'] !== [])
                        <h6>Primeros tramos</h6>
                        <div class="table-responsive">
                            <table class="table table-sm table-bordered">
                                <thead>
                                    <tr>
                                        <th>Empresa</th>
                                        <th>Legajo</th>
                                        <th>Nombre</th>
                                        <th>Imputa</th>
                                        <th>Desde</th>
                                        <th>Hasta</th>
                                        <th class="text-right">Días</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($resultado['muestra'] as $fila)
                                        <tr>
                                            <td>{{ $fila['empresa'] }}</td>
                                            <td>{{ $fila['legajo'] }}</td>
                                            <td>{{ $fila['nombre'] }}</td>
                                            <td>{{ $fila['anio'] }}</td>
                                            <td>{{ \Carbon\Carbon::parse($fila['desde'])->format('d/m/Y') }}</td>
                                            <td>{{ \Carbon\Carbon::parse($fila['hasta'])->format('d/m/Y') }}</td>
                                            <td class="text-right">{{ number_format($fila['dias'], 0, ',', '.') }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>
                @if ($puedeConfirmar && ! empty($resultado['dry_run']) && (int) $resultado['listas'] > 0 && empty($resultado['bloqueado']))
                    <div class="card-footer">
                        <form action="{{ route('confirmar_vacaciones_reales_sueldos') }}" method="POST"
                              onsubmit="return confirm('Se cargan {{ (int) $resultado['listas'] }} tramos planificados y se reemplazan {{ (int) $resultado['reemplazar'] }} planificadas previas. ¿Continuar?');">
                            @csrf
                            <button type="submit" class="btn btn-primary">
                                <i class="fa fa-upload"></i> Importar en los legajos
                            </button>
                        </form>
                    </div>
                @endif
            </div>
        @endif
    </div>
</div>
@endsection
