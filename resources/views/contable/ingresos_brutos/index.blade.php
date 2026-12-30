@extends("theme.$theme.layout")
@section('titulo')
    Ingresos Brutos — ARBA / AGIP / Río Negro / Salta
@endsection

@section('contenido')
<div class="row">
    <div class="col-lg-12">
        @include('includes.mensaje')
        <div class="card card-info">
            <div class="card-header">
                <h3 class="card-title">Ingresos Brutos (ARBA / AGIP / Río Negro / Salta)</h3>
                <div class="card-tools">
                    @if (can('listar-ingresos-brutos-config', false))
                        <a href="{{ route('ingresos_brutos_config') }}" class="btn btn-outline-secondary btn-sm" title="Configuración IIBB">
                            <i class="fa fa-cogs"></i> Configuración
                        </a>
                    @endif
                    @if (can('listar-iibb-arba-config', false))
                        <a href="{{ route('iibb_arba_config') }}" class="btn btn-outline-secondary btn-sm" title="Configuración ARBA">
                            <i class="fa fa-cogs"></i> Configuración ARBA
                        </a>
                    @endif
                    <a href="{{ route('ingresos_brutos') }}" class="btn btn-outline-secondary btn-sm" title="Limpiar filtros">
                        <i class="fa fa-eraser"></i> Limpiar
                    </a>
                </div>
            </div>
            <form method="get" action="{{ route('ingresos_brutos') }}" id="form-ingresos-brutos" class="mb-0">
                <div class="card-body pb-2">
                    <p class="text-muted small mb-3">
                        Retenciones y percepciones de IIBB para ARBA (Buenos Aires, 902), AGIP (CABA, 901),
                        Rentas Río Negro (916, retenciones de compras) o Salta (917).
                        Salta percibe por SIRCAR (diseño 1) y, aparte, el archivo de ítems de pago a cuenta
                        (<code>actasalta.txt</code>: descripción, kilos, kilogramo y precio unitario con descuento de renglón; sin flete).
                        El pago a cuenta va por fecha de factura: propone el día de hoy y el hasta acompaña al desde, salvo que se lo cambie.
                        Cada fisco aparece solo si la empresa tiene tildado Percibe o Retiene en
                        Configuración general → Agentes IIBB.
                        CABA (e-ARCIBA): un archivo con retenciones y percepciones; las notas de crédito van en otro.
                        AGIP, Rentas RN y Salta (SIRCAR) son declaración mensual.
                        Los datos salen de Anita (<code>retibrmov</code> / <code>retibmov</code> Bierzo / <code>venibr</code>) y, si no hay, del ERP.
                        Las percepciones de IIBB de gastos bancarios (ICO/IDO) no entran en esta liquidación.
                    </p>
                    @if (! empty($sin_agente))
                        <div class="alert alert-warning">
                            Esta empresa no está nominada como agente de retención ni de percepción en Buenos Aires (902), CABA (901), Río Negro (916) ni Salta (917).
                            Los tildes se cargan en Configuración general → Agentes IIBB por empresa.
                        </div>
                    @endif

                    @php
                        $colLabel = 'col-lg-2 control-label text-right pr-2';
                        $colInput = 'col-lg-4';
                        $empresasDisponibles = collect($empresa_query ?? []);
                        $periodoYm = (string) ($filtros['periodo'] ?? \App\Support\Contable\IngresosBrutos\IngresosBrutosListadoFiltros::periodoDefault());
                        if (strlen($periodoYm) !== 6) {
                            $periodoYm = \App\Support\Contable\IngresosBrutos\IngresosBrutosListadoFiltros::periodoDefault();
                        }
                        $periodoAnio = (int) substr($periodoYm, 0, 4);
                        $periodoMes = substr($periodoYm, 4, 2);
                        $mesesPeriodo = [
                            '01' => 'Enero', '02' => 'Febrero', '03' => 'Marzo', '04' => 'Abril',
                            '05' => 'Mayo', '06' => 'Junio', '07' => 'Julio', '08' => 'Agosto',
                            '09' => 'Septiembre', '10' => 'Octubre', '11' => 'Noviembre', '12' => 'Diciembre',
                        ];
                        $anioMinPeriodo = 2015;
                        $anioMaxPeriodo = (int) date('Y') + 1;
                        $porFechas = ! empty($es_acta_salta);
                    @endphp

                    <div class="form-group row">
                        <label for="empresa_id" class="{{ $colLabel }} requerido">Empresa</label>
                        <div class="{{ $colInput }}">
                            @if ($empresasDisponibles->count() > 1)
                                <select name="empresa_id" id="empresa_id" class="form-control" required>
                                    <option value="">Seleccione…</option>
                                    @foreach ($empresasDisponibles as $emp)
                                        <option value="{{ $emp->id }}" @selected((int) ($filtros['empresa_id'] ?? 0) === (int) $emp->id)>
                                            {{ $emp->nombre }}
                                        </option>
                                    @endforeach
                                </select>
                            @elseif ($empresasDisponibles->count() === 1)
                                <input type="hidden" name="empresa_id" id="empresa_id" value="{{ (int) $empresasDisponibles->first()->id }}">
                                <span class="form-control-plaintext">{{ $empresasDisponibles->first()->nombre }}</span>
                            @else
                                <p class="text-danger small mb-0">Sin empresas asignadas.</p>
                            @endif
                        </div>
                        <label for="tipo" class="{{ $colLabel }} requerido">Tipo</label>
                        <div class="{{ $colInput }}">
                            <select name="tipo" id="tipo" class="form-control" required>
                                @foreach ($tipos_enum as $value => $label)
                                    <option value="{{ $value }}" @selected(($filtros['tipo'] ?? '') === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    <div class="form-group row">
                        <label class="{{ $colLabel }} requerido">Provincia</label>
                        <div class="{{ $colInput }}">
                            <input type="hidden" class="provincia_id" id="provincia_id" name="provincia_id"
                                value="{{ (int) ($filtros['provincia_id'] ?? 0) }}" required>
                            <div class="input-group">
                                <input type="text" class="form-control codigoprovincia" id="codigoprovincia" name="codigoprovincia"
                                    value="{{ $provincia->codigo ?? '' }}" placeholder="Cód." autocomplete="off"
                                    title="C&oacute;digo provincia. F1 = consulta">
                                <input type="text" class="form-control nombreprovincia" id="nombreprovincia" name="nombreprovincia"
                                    value="{{ $provincia->nombre ?? '' }}" readonly placeholder="Nombre provincia">
                                <div class="input-group-append">
                                    <button type="button" title="Consultar provincias (F1)" class="btn btn-outline-secondary consultaprovincia tooltipsC">
                                        <i class="fa fa-search text-primary"></i>
                                    </button>
                                </div>
                            </div>
                        </div>
                        <label class="{{ $colLabel }} requerido js-iibb-periodo {{ $porFechas ? 'd-none' : '' }}">Período</label>
                        <div class="{{ $colInput }} js-iibb-periodo {{ $porFechas ? 'd-none' : '' }}">
                            <input type="hidden" name="periodo" id="periodo" value="{{ $periodoYm }}">
                            <div class="form-row">
                                <div class="col-7">
                                    <select name="periodo_mes_num" id="periodo_mes_num" class="form-control" required
                                        title="Mes del período" aria-label="Mes del período">
                                        @foreach ($mesesPeriodo as $num => $nombre)
                                            @php $mesNum = sprintf('%02d', (int) $num); @endphp
                                            <option value="{{ $mesNum }}" @selected($periodoMes === $mesNum)>{{ $nombre }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-5">
                                    <select name="periodo_anio" id="periodo_anio" class="form-control" required
                                        title="Año del período" aria-label="Año del período">
                                        @for ($y = $anioMaxPeriodo; $y >= $anioMinPeriodo; $y--)
                                            <option value="{{ $y }}" @selected($periodoAnio === $y)>{{ $y }}</option>
                                        @endfor
                                    </select>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="form-group row">
                        <label for="liquidacion" class="{{ $colLabel }} requerido">Liquidación</label>
                        <div class="{{ $colInput }}">
                            <select name="liquidacion" id="liquidacion" class="form-control" required>
                                <option value="0" @selected($porFechas) @disabled(! $porFechas)>Por fechas</option>
                                @foreach ($liquidaciones_enum as $value => $label)
                                    <option value="{{ $value }}" @selected((int) ($filtros['liquidacion'] ?? 1) === (int) $value)>
                                        {{ $label }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <label for="fecha_desde" class="{{ $colLabel }}">Desde / Hasta</label>
                        <div class="{{ $colInput }}">
                            <div class="form-row">
                                <div class="col-6">
                                    <input type="date" name="fecha_desde" id="fecha_desde" class="form-control" required
                                        data-hoy="{{ date('Y-m-d') }}" @readonly(! $porFechas)
                                        value="{{ $filtros['fecha_desde'] ?? '' }}">
                                </div>
                                <div class="col-6">
                                    <input type="date" name="fecha_hasta" id="fecha_hasta" class="form-control" required
                                        @readonly(! $porFechas)
                                        value="{{ $filtros['fecha_hasta'] ?? '' }}">
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="form-group row mb-0">
                        <div class="{{ $colLabel }}"></div>
                        <div class="{{ $colInput }}">
                            <div class="custom-control custom-checkbox">
                                <input type="checkbox" class="custom-control-input" name="conciliar_contable" id="conciliar_contable" value="1"
                                    @checked(($filtros['conciliar_contable'] ?? true))>
                                <label class="custom-control-label" for="conciliar_contable">
                                    Conciliar contra mayor contable (cuentas configuradas)
                                </label>
                            </div>
                            <div class="custom-control custom-checkbox mt-1">
                                <input type="checkbox" class="custom-control-input" name="control_periodo" id="control_periodo" value="1"
                                    @checked(! empty($filtros['control_periodo']))>
                                <label class="custom-control-label" for="control_periodo">
                                    Control del período (IIBB vs movimientos del mayor, sin saldo de ejercicio)
                                </label>
                            </div>
                            <div class="custom-control custom-checkbox mt-1">
                                <input type="checkbox" class="custom-control-input" name="incluir_anita" id="incluir_anita" value="1"
                                    @checked(! empty($filtros['incluir_anita']))>
                                <label class="custom-control-label" for="incluir_anita">
                                    Incluir Anita bridge (venibr / retibrmov; Bierzo CABA: retibmov). En AGG/Ferli dejar apagado: liquidan desde ERP.
                                </label>
                            </div>
                            <div class="custom-control custom-checkbox mt-1">
                                <input type="checkbox" class="custom-control-input" name="retencion_por_factura" id="retencion_por_factura" value="1"
                                    @checked(! empty($filtros['retencion_por_factura']))>
                                <label class="custom-control-label" for="retencion_por_factura">
                                    Retenciones e-ARCIBA por factura (letra/sucursal/nro). Sin tilde: por pago/certificado (estilo AGG/Ferli).
                                </label>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="card-footer">
                    <input type="hidden" name="consultar" value="1">
                    <button type="submit" class="btn btn-primary">
                        <i class="fa fa-search"></i> Consultar
                    </button>
                    @if ($consultado && can('exportar-ingresos-brutos', false))
                        <a href="{{ route('exportar_ingresos_brutos', $filtrosQuery) }}" class="btn btn-success">
                            <i class="fa fa-download"></i> Descargar archivo
                            @if (! empty($es_agip))
                                AGIP
                            @elseif (! empty($es_rio_negro))
                                Rentas Río Negro
                            @elseif (! empty($es_acta_salta))
                                actasalta.txt
                            @elseif (! empty($es_salta_sircar))
                                SIRCAR Salta
                            @else
                                ARBA
                            @endif
                            @if (! empty($es_agip) && ! empty($resultado['archivo_nc']))
                                (zip con notas de crédito)
                            @endif
                        </a>
                    @endif
                </div>
            </form>
        </div>

        @include('includes.proceso_overlay_aviso', [
            'overlayId' => 'ingresos-brutos-procesando-overlay',
            'tituloId' => 'ingresos-brutos-procesando-titulo',
            'subtituloId' => 'ingresos-brutos-procesando-subtitulo',
            'titulo' => 'Consultando Ingresos Brutos…',
            'subtitulo' => 'Puede demorar según el período y la conciliación contable. No cierre la página.',
        ])

        @if ($consultado && $resultado)
            @if (! empty($resultado['mensaje_config']))
                <div class="alert alert-warning">
                    {{ $resultado['mensaje_config'] }}
                </div>
            @endif

            @if (! empty($resultado['advertencia_datos']))
                <div class="alert alert-warning">
                    <i class="fa fa-exclamation-triangle"></i>
                    {{ $resultado['advertencia_datos'] }}
                </div>
            @endif

            @if (can('exportar-ingresos-brutos', false) && (($resultado['totales']['registros'] ?? 0) > 0))
                <div class="mb-2">
                    @include('includes.exportar-tabla-queryparams', [
                        'ruta' => 'listar_ingresos_brutos',
                        'queryparams' => $filtrosQuery,
                    ])
                </div>
            @endif

            @include('contable.ingresos_brutos.partials.conciliacion', [
                'conciliacion' => $resultado['conciliacion'] ?? [],
                'periodo_texto' => $periodo_texto ?? '',
            ])

            @if (! empty($arba))
                @include('contable.ingresos_brutos.partials.arba_liquidacion')
            @endif

            <div class="card card-outline card-secondary mt-3">
                <div class="card-header">
                    <h3 class="card-title">
                        Ingresos Brutos a presentar — {{ $periodo_texto }}
                        <span class="badge badge-info ml-2">{{ $resultado['totales']['registros'] ?? 0 }}</span>
                    </h3>
                </div>
                <div class="card-body p-0 table-responsive">
                    <table class="table table-sm table-striped mb-0" id="tabla-paginada">
                        @php
                            $mostrarTipoAgip = ! empty($es_agip);
                            $esActa = ! empty($es_acta_salta);
                            $colspanDetalle = $esActa ? 6 : ($mostrarTipoAgip ? 9 : 8);
                        @endphp
                        <thead style="background-color:#85C1E9;color:#17202A;">
                            <tr>
                                @if ($esActa)
                                    <th>Descripción</th>
                                    <th class="text-right">Cantidad</th>
                                    <th>Unidad</th>
                                    <th class="text-right">Precio</th>
                                    <th>Comprobante</th>
                                    <th>Fecha</th>
                                @else
                                    @if ($mostrarTipoAgip)
                                        <th>Tipo</th>
                                    @endif
                                    <th>Cert/Nro</th>
                                    <th>Documento</th>
                                    <th>Razón</th>
                                    <th>Fecha</th>
                                    <th class="text-right">Alícuota</th>
                                    <th class="text-right">Base</th>
                                    <th class="text-right">Importe</th>
                                    <th>Referencia</th>
                                @endif
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($resultado['registros'] ?? [] as $reg)
                                <tr>
                                    @if ($esActa)
                                        <td>{{ $reg['descripcion'] ?? '' }}</td>
                                        <td class="text-right">{{ number_format((float) ($reg['cantidad'] ?? 0), 2, ',', '.') }}</td>
                                        <td>{{ $reg['unidad'] ?? '' }}</td>
                                        <td class="text-right">{{ number_format((float) ($reg['precio'] ?? 0), 2, ',', '.') }}</td>
                                        <td class="small text-muted">{{ $reg['referencia'] ?? '' }}</td>
                                        <td>{{ $reg['fecha_retencion'] ?? '' }}</td>
                                    @else
                                        @if ($mostrarTipoAgip)
                                            <td>{{ ! empty($reg['es_retencion']) ? 'Retención' : 'Percepción' }}</td>
                                        @endif
                                        <td>{{ $reg['nro_cert'] ?? $reg['nro_comp'] ?? '' }}</td>
                                        <td>{{ $reg['nro_documento'] ?? '' }}</td>
                                        <td>{{ $reg['razon_social'] ?? '' }}</td>
                                        <td>{{ $reg['fecha_retencion'] ?? '' }}</td>
                                        <td class="text-right">{{ number_format((float) ($reg['alicuota'] ?? 0), 2, ',', '.') }}</td>
                                        <td class="text-right">{{ number_format((float) ($reg['base_calculo'] ?? 0), 2, ',', '.') }}</td>
                                        <td class="text-right{{ ((float) ($reg['importe'] ?? 0) < 0) ? ' text-danger' : '' }}">{{ number_format((float) ($reg['importe'] ?? 0), 2, ',', '.') }}</td>
                                        <td class="small text-muted">{{ $reg['referencia'] ?? '' }}</td>
                                    @endif
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="{{ $colspanDetalle }}" class="text-center text-muted py-4">Sin registros en el período.</td>
                                </tr>
                            @endforelse
                        </tbody>
                        @if (($resultado['totales']['registros'] ?? 0) > 0)
                            <tfoot>
                                <tr class="font-weight-bold">
                                    @if ($esActa)
                                        <td>Totales</td>
                                        <td class="text-right">{{ number_format((float) ($resultado['totales']['base_calculo'] ?? 0), 2, ',', '.') }}</td>
                                        <td></td>
                                        <td class="text-right">{{ number_format((float) ($resultado['totales']['importe'] ?? 0), 2, ',', '.') }}</td>
                                        <td colspan="2"></td>
                                    @else
                                        <td colspan="{{ $mostrarTipoAgip ? 6 : 5 }}">Totales</td>
                                        <td class="text-right">{{ number_format((float) ($resultado['totales']['base_calculo'] ?? 0), 2, ',', '.') }}</td>
                                        <td class="text-right">{{ number_format((float) ($resultado['totales']['importe'] ?? 0), 2, ',', '.') }}</td>
                                        <td></td>
                                    @endif
                                </tr>
                            </tfoot>
                        @endif
                    </table>
                </div>
            </div>
        @endif
    </div>
</div>
@include('includes.configuracion.modalconsultaprovincia')
@endsection

@section('scripts')
<script src="{{ asset('assets/pages/scripts/configuracion/provincia/consulta.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/configuracion/provincia/consulta.js')) ?: time() }}" type="text/javascript"></script>
<script src="{{ asset('assets/pages/scripts/compras/proveedor/consulta.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/compras/proveedor/consulta.js')) ?: time() }}" type="text/javascript"></script>
<script>
    window.iibbTiposPorEmpresa = @json($tipos_por_empresa ?? []);
    window.iibbProvinciasFisco = @json($provincias_fisco ?? []);
</script>
<script src="{{ asset('assets/pages/scripts/contable/ingresos_brutos/form.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/contable/ingresos_brutos/form.js')) ?: time() }}" type="text/javascript"></script>
@endsection
