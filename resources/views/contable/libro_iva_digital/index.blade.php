@extends("theme.$theme.layout")
@section('titulo')
    Libro IVA Digital
@endsection

@section('contenido')
@php
    use App\Support\Configuracion\EntornoEmpresaSupport;
    use App\Support\Contable\LibroIvaDigital\LibroIvaDigitalArchivosSupport;
    $esCrown = EntornoEmpresaSupport::esCrown();
    $esFerli = EntornoEmpresaSupport::esFerli();
@endphp
<div class="row">
    <div class="col-lg-12">
        @include('includes.mensaje')
        @include('includes.form-error')
        <div class="card card-info">
            <div class="card-header">
                <h3 class="card-title">Presentación Libro IVA Digital — cierre de mes</h3>
            </div>
            <div class="card-body">
                <p class="text-muted mb-3">
                    Genera los archivos ASCII/CSV exigidos por ARCA (RG 4597) para importar en el Portal IVA:
                    ventas y compras (cabecera, alícuotas y anulados), importaciones de bienes/servicios,
                    e importes agregados por <strong>actividad ARCA</strong> para IVA Simple / DJ
                    (<code>;</code> decimal <code>,</code>). Codificación ANSI ISO-8859-1 / Windows-1252.
                </p>

                <form method="get" action="{{ route('libro_iva_digital') }}" class="mb-4" id="form-libro-iva-digital">
                    @include('includes.form-empresa-asignada', [
                        'empresa_query' => $empresa_query,
                        'empresa_id' => $filtros['empresa_id'] ?? null,
                        'required' => true,
                        'col_label' => 'col-lg-2',
                        'col_input' => 'col-lg-3',
                    ])

                    @php
                        $mesPeriodo = (int) old('mes', $filtros['mes'] ?? (int) date('n', strtotime('first day of last month')));
                        $anioPeriodo = (int) old('anio', $filtros['anio'] ?? (int) date('Y', strtotime('first day of last month')));
                        $mesesPeriodo = [
                            1 => 'Enero', 2 => 'Febrero', 3 => 'Marzo', 4 => 'Abril',
                            5 => 'Mayo', 6 => 'Junio', 7 => 'Julio', 8 => 'Agosto',
                            9 => 'Septiembre', 10 => 'Octubre', 11 => 'Noviembre', 12 => 'Diciembre',
                        ];
                    @endphp
                    <div class="form-group row">
                        <label class="col-lg-2 control-label requerido" for="mes">Per&iacute;odo</label>
                        <div class="col-lg-5">
                            <div class="row">
                                <div class="col-md-6 mb-2 mb-md-0">
                                    <select name="mes" id="mes" class="form-control" required title="Mes" aria-label="Mes del per&iacute;odo">
                                        @foreach ($mesesPeriodo as $num => $nombre)
                                            <option value="{{ $num }}" @selected($mesPeriodo === $num)>
                                                {{ str_pad((string) $num, 2, '0', STR_PAD_LEFT) }} — {{ $nombre }}
                                            </option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-md-4">
                                    <input type="number" name="anio" id="anio" class="form-control"
                                           min="2000" max="2100" step="1" required
                                           title="A&ntilde;o" aria-label="A&ntilde;o del per&iacute;odo"
                                           value="{{ $anioPeriodo }}"
                                           placeholder="AAAA">
                                </div>
                            </div>
                            <small class="form-text text-muted">Mes y a&ntilde;o a presentar (ej. Jun/2026).</small>
                        </div>
                    </div>

                    <div class="form-group row">
                        <span class="col-lg-2 control-label pt-2">Fecha de ventas</span>
                        <div class="col-lg-8">
                            <input type="hidden" name="por_fecha_jornada" value="0">
                            <div class="form-check mt-2">
                                <input class="form-check-input" type="checkbox" name="por_fecha_jornada"
                                       id="por_fecha_jornada" value="1"
                                       @checked(! empty($filtros['por_fecha_jornada']))>
                                <label class="form-check-label" for="por_fecha_jornada">
                                    Usar fecha de jornada (optativo)
                                </label>
                            </div>
                            <small class="form-text text-muted">
                                Alinea el per&iacute;odo con IVA Ventas y con Anita (<code>ven_fecha_vto</code>):
                                gastronom&iacute;a, estacionamiento y vending. Si el comprobante no tiene jornada,
                                se usa la fecha del movimiento. Sin marcar, se usa la fecha del comprobante/CAE.
                            </small>
                        </div>
                    </div>

                    <div class="form-group row">
                        <span class="col-lg-2 control-label pt-2">Compras</span>
                        <div class="col-lg-8">
                            <input type="hidden" name="compras_fecha_iva" value="0">
                            <div class="form-check mt-2">
                                <input class="form-check-input" type="checkbox" name="compras_fecha_iva"
                                       id="compras_fecha_iva" value="1"
                                       @checked(! empty($filtros['compras_fecha_iva']))>
                                <label class="form-check-label" for="compras_fecha_iva">
                                    Usar fecha de IVA en el archivo (campo 1 del CBTE)
                                </label>
                            </div>
                            <small class="form-text text-muted mb-2 d-block">
                                El per&iacute;odo siempre se arma por fecha de IVA.
                                Con el tilde, cada rengl&oacute;n del TXT lleva la fecha de IVA
                                en lugar de la impresa del comprobante.
                                @if ($esFerli)
                                    En Ferli viene marcado por defecto.
                                @endif
                            </small>

                            <input type="hidden" name="prorrateo_cf_global" value="0">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" name="prorrateo_cf_global"
                                       id="prorrateo_cf_global" value="1"
                                       @checked(! empty($filtros['prorrateo_cf_global']))>
                                <label class="form-check-label" for="prorrateo_cf_global">
                                    Prorrateo CF por asignaci&oacute;n global (CF computable = 0)
                                </label>
                            </div>
                            <small class="form-text text-muted mb-2 d-block">
                                Usar si en ARCA eligi&oacute; prorrateo global: el archivo pone cr&eacute;dito fiscal
                                computable en cero y el CF se carga en la solapa <em>CF Computable Global</em>.
                            </small>

                            @if ($esCrown)
                                <label for="coeficiente_iva_indirecto" class="d-block mb-1">
                                    Coef. IVA indirecto
                                </label>
                                <input type="number" name="coeficiente_iva_indirecto"
                                       id="coeficiente_iva_indirecto"
                                       class="form-control form-control-sm mb-1"
                                       style="max-width: 9rem;"
                                       step="0.0001" min="0" max="100"
                                       value="{{ old('coeficiente_iva_indirecto', number_format((float) ($filtros['coeficiente_iva_indirecto'] ?? 1), 4, '.', '')) }}">
                                <small class="form-text text-muted mb-2 d-block">
                                    Crown (Anita <code>p-ivasimple</code>): multiplica el IVA de tipos
                                    <code>FI*</code>/<code>DI*</code> e <code>ICO</code>/<code>IDO</code>
                                    para el cr&eacute;dito fiscal computable del CSV IVA Simple.
                                    <code>FN*</code>/<code>DN*</code> quedan en 0. Con prorrateo CF global manda ese tilde.
                                </small>
                            @endif

                            <input type="hidden" name="completar_compras_anita" value="0">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" name="completar_compras_anita"
                                       id="completar_compras_anita" value="1"
                                       @checked(! empty($filtros['completar_compras_anita']))>
                                <label class="form-check-label" for="completar_compras_anita">
                                    Completar compras solo en Anita
                                </label>
                            </div>
                            <small class="form-text text-muted mb-2 d-block">
                                El libro de compras sale del ERP. Con el tilde se agregan los comprobantes
                                del per&iacute;odo que est&eacute;n en Anita y no en el ERP.
                            </small>

                            <input type="hidden" name="completar_fsl_anita" value="0">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" name="completar_fsl_anita"
                                       id="completar_fsl_anita" value="1"
                                       @checked(! empty($filtros['completar_fsl_anita']))>
                                <label class="form-check-label" for="completar_fsl_anita">
                                    Completar FSL m&aacute;quinas desde Anita (sin solapar ERP)
                                </label>
                            </div>
                            <small class="form-text text-muted">
                                Mientras el cierre de m&aacute;quinas siga en Informix, lee <code>venta</code> tipo FSL
                                del per&iacute;odo y las suma al Libro IVA / IVA Simple (actividad apuestas 920009).
                                No duplica si ya hay FSL en ERP con la misma sucursal+n&uacute;mero.
                            </small>
                        </div>
                    </div>

                    <div class="form-group row mb-0">
                        <div class="col-lg-2"></div>
                        <div class="col-lg-10">
                            <input type="hidden" name="consultar" value="1">
                            <button type="submit" class="btn btn-primary btn-sm" id="btn-consultar-libro-iva-digital">
                                <i class="fa fa-search"></i> Consultar
                            </button>
                            @if (can('exportar-libro-iva-digital', false) && !empty($resultado))
                                <a href="{{ route('exportar_libro_iva_digital', $filtros) }}"
                                   class="btn btn-success btn-sm ml-1" id="btn-exportar-libro-iva-digital">
                                    <i class="fa fa-download"></i> Descargar ZIP completo
                                </a>
                                <a href="{{ route('exportar_iva_simple_libro_iva_digital', $filtros) }}"
                                   class="btn btn-outline-success btn-sm ml-1" id="btn-exportar-iva-simple">
                                    <i class="fa fa-download"></i> Solo IVA Simple (CSV)
                                </a>
                                <small class="form-text text-muted d-inline-block ml-1">
                                    Cada descarga arma el libro de nuevo. En BSA septiembre tarda cerca de un minuto.
                                </small>
                            @endif
                        </div>
                    </div>
                </form>

                    @if ($consultado && $resultado)
                    @php
                        $conBorradorLid = ($borrador ?? null) !== null || ($borrador_error ?? null) !== null;
                        $tabActivaLid = ! $conBorradorLid || ($tab_activa ?? 'borrador') === 'detalle' ? 'detalle' : 'borrador';
                    @endphp
                    @if ($conBorradorLid)
                    <ul class="nav nav-tabs mb-3" id="tabs-libro-iva-digital" role="tablist">
                        <li class="nav-item">
                            <a class="nav-link {{ $tabActivaLid === 'borrador' ? 'active' : '' }}"
                               id="tab-lid-borrador"
                               data-toggle="tab"
                               href="#pane-lid-borrador"
                               role="tab"
                               aria-controls="pane-lid-borrador"
                               aria-selected="{{ $tabActivaLid === 'borrador' ? 'true' : 'false' }}">
                                <i class="fa fa-clipboard-check"></i> Borrador
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link {{ $tabActivaLid === 'detalle' ? 'active' : '' }}"
                               id="tab-lid-detalle"
                               data-toggle="tab"
                               href="#pane-lid-detalle"
                               role="tab"
                               aria-controls="pane-lid-detalle"
                               aria-selected="{{ $tabActivaLid === 'detalle' ? 'true' : 'false' }}">
                                <i class="fa fa-table"></i> Detalle y archivos
                            </a>
                        </li>
                    </ul>
                    @endif
                    <div class="tab-content" id="tabs-libro-iva-digital-content">
                        @if ($conBorradorLid)
                        <div class="tab-pane fade {{ $tabActivaLid === 'borrador' ? 'show active' : '' }}"
                             id="pane-lid-borrador" role="tabpanel" aria-labelledby="tab-lid-borrador">
                            @if ($borrador_error)
                                <div class="alert alert-danger">{{ $borrador_error }}</div>
                            @else
                                @include('contable.libro_iva_digital._borrador', ['b' => $borrador])
                            @endif
                        </div>
                        @endif
                        <div class="tab-pane fade {{ $tabActivaLid === 'detalle' ? 'show active' : '' }}"
                             id="pane-lid-detalle" role="tabpanel" aria-labelledby="tab-lid-detalle">
                    <p class="text-muted small mb-2">
                        Ventas filtradas por
                        @if (! empty($resultado['opciones']['por_fecha_jornada']) || ! empty($resultado['ventas']['resumen']['por_fecha_jornada']))
                            fecha de jornada
                        @else
                            fecha del comprobante
                        @endif.
                        Compras:
                        @if (! empty($resultado['opciones']['compras_fecha_iva']) || ! empty($resultado['compras']['resumen']['compras_fecha_iva']))
                            fecha de IVA en el TXT
                        @else
                            fecha del comprobante en el TXT
                        @endif
                        ;
                        @if (! empty($resultado['opciones']['prorrateo_cf_global']) || ! empty($resultado['compras']['resumen']['prorrateo_cf_global']))
                            prorrateo CF global (computable = 0)
                        @elseif ($esCrown && abs((float) ($resultado['opciones']['coeficiente_iva_indirecto'] ?? 1) - 1.0) > 0.000001)
                            CF computable = IVA &times; coef. indirecto
                            {{ number_format((float) $resultado['opciones']['coeficiente_iva_indirecto'], 4, ',', '.') }}
                            (FI/DI/ICO/IDO)
                        @else
                            CF computable = IVA del comprobante
                        @endif
                        @if (! empty($resultado['opciones']['completar_compras_anita']) || ! empty($resultado['compras']['resumen']['completar_compras_anita']))
                            ; compras del ERP, completadas con las que solo est&aacute;n en Anita
                        @endif
                        @if (! empty($resultado['opciones']['completar_fsl_anita']) || ! empty($resultado['ventas']['resumen']['completar_fsl_anita']))
                            ; FSL m&aacute;quinas completadas desde Anita
                        @endif.
                    </p>
                    @if (!empty($resultado['validaciones']))
                        <div class="alert alert-warning">
                            <strong>Validaciones:</strong>
                            <ul class="mb-0 pl-3">
                                @foreach ($resultado['validaciones'] as $aviso)
                                    <li>{{ $aviso }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif

                    @php
                        $comprasOmitidas = $resultado['compras']['omitidos'] ?? [];
                    @endphp
                    @if ($comprasOmitidas !== [])
                        <div class="alert alert-danger mb-3">
                            <strong>Compras omitidas del archivo ARCA ({{ count($comprasOmitidas) }})</strong>
                            <p class="mb-2 small">
                                No se incluyeron en <code>COMPRAS_CBTE</code>: el Portal las rechaza, o son factura del exterior y la importación de bienes se informa con el despacho 066.
                                Corregí el CUIT en Anita/ERP o revisá si el comprobante debe presentarse.
                                El detalle también va en <code>{{ LibroIvaDigitalArchivosSupport::COMPRAS_OMITIDOS }}</code> al descargar el ZIP.
                            </p>
                            <div class="table-responsive mb-0">
                                <table class="table table-bordered table-sm mb-0 bg-white" id="tabla-compras-omitidas-lid">
                                    <thead style="background-color:#F5B7B1;color:#17202A;">
                                        <tr>
                                            <th>Motivo</th>
                                            <th>Origen</th>
                                            <th>Fecha</th>
                                            <th>Comprobante</th>
                                            <th>Proveedor / vendedor</th>
                                            <th>CUIT</th>
                                            <th class="text-right">Importe</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach ($comprasOmitidas as $omitida)
                                            @php
                                                $fechaOm = (string) ($omitida['fecha'] ?? '');
                                                if (preg_match('/^\d{8}$/', $fechaOm)) {
                                                    $fechaOm = substr($fechaOm, 6, 2).'/'.substr($fechaOm, 4, 2).'/'.substr($fechaOm, 0, 4);
                                                }
                                                $tipoAfip = (string) ($omitida['tipo_comprobante'] ?? '');
                                                $pv = (int) ($omitida['punto_venta'] ?? 0);
                                                $nro = (int) ($omitida['numero_comprobante'] ?? 0);
                                                $letra = (string) ($omitida['letra'] ?? '');
                                                $abrev = (string) ($omitida['tipo_abrev'] ?? '');
                                                $compLabel = trim(
                                                    ($abrev !== '' ? $abrev.' ' : '')
                                                    .($letra !== '' ? $letra.' ' : '')
                                                    .str_pad((string) $pv, 5, '0', STR_PAD_LEFT)
                                                    .'-'
                                                    .str_pad((string) $nro, 8, '0', STR_PAD_LEFT)
                                                    .' (AFIP '.$tipoAfip.')'
                                                );
                                            @endphp
                                            <tr>
                                                <td>{{ $omitida['motivo_texto'] ?? $omitida['motivo'] ?? '' }}</td>
                                                <td>{{ strtoupper((string) ($omitida['origen'] ?? '')) }}</td>
                                                <td>{{ $fechaOm }}</td>
                                                <td><code>{{ $compLabel }}</code></td>
                                                <td>
                                                    @if (($omitida['proveedor_codigo'] ?? '') !== '')
                                                        <span class="text-muted">{{ $omitida['proveedor_codigo'] }}</span>
                                                        —
                                                    @endif
                                                    {{ $omitida['nombre_vendedor'] ?? '—' }}
                                                </td>
                                                <td><code>{{ $omitida['numero_identificacion'] ?? '0' }}</code></td>
                                                <td class="text-right">${{ number_format((float) ($omitida['importe_total'] ?? 0), 2, ',', '.') }}</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    @endif

                    <div class="table-responsive mb-4">
                        <table class="table table-bordered table-sm" id="tabla-resumen-lid">
                            <thead style="background-color:#85C1E9;color:#17202A;">
                                <tr>
                                    <th>Archivo</th>
                                    <th class="text-right">Registros</th>
                                    <th class="text-right">Importe / detalle</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr>
                                    <td><code>{{ LibroIvaDigitalArchivosSupport::VENTAS_CBTE }}</code></td>
                                    <td class="text-right">{{ number_format($resultado['ventas']['resumen']['comprobantes'] ?? 0, 0, ',', '.') }}</td>
                                    <td class="text-right">${{ number_format($resultado['ventas']['resumen']['importe_total'] ?? 0, 2, ',', '.') }}</td>
                                </tr>
                                @if (($resultado['ventas']['resumen']['ventas_emitidas'] ?? 0) > ($resultado['ventas']['resumen']['comprobantes'] ?? 0))
                                <tr>
                                    <td colspan="3" class="text-muted small py-0">
                                        {{ number_format($resultado['ventas']['resumen']['ventas_emitidas'] ?? 0, 0, ',', '.') }} facturas emitidas.
                                        Facturas B a CF an&oacute;nimo, agrupadas por d&iacute;a, PV y tipo (n&uacute;mero desde / hasta).
                                        @if (($resultado['ventas']['resumen']['ventas_b_individuales'] ?? 0) > 0)
                                            {{ number_format($resultado['ventas']['resumen']['ventas_b_individuales'], 0, ',', '.') }} Facturas B informadas individualmente
                                            (&ge; ${{ number_format(\App\Support\Configuracion\ParametroSistemaSupport::topeConsumidorFinal(), 0, ',', '.') }} o comprador identificado).
                                        @endif
                                    </td>
                                </tr>
                                @endif
                                @if (($resultado['ventas']['resumen']['ventas_rmv'] ?? 0) > 0)
                                <tr>
                                    <td colspan="3" class="text-muted small py-0">
                                        {{ number_format($resultado['ventas']['resumen']['ventas_rmv'], 0, ',', '.') }} rendiciones vending RMV
                                        (Factura B tipo 006, documento 89, sucursal &ge; 1000; mismo criterio que Anita p-rg3685).
                                    </td>
                                </tr>
                                @endif
                                @if (($resultado['ventas']['resumen']['ventas_fbi_fsl'] ?? 0) > 0)
                                <tr class="table-warning">
                                    <td colspan="3">
                                        <strong>{{ number_format($resultado['ventas']['resumen']['ventas_fbi_fsl'], 0, ',', '.') }}</strong>
                                        comprobantes bingo/m&aacute;quinas (FBI/FSL) incluidos como
                                        <strong>Factura B tipo 006</strong> (exentas, sin CAE; PV 14/26/39 seg&uacute;n empresa).
                                        @if (($resultado['ventas']['resumen']['ventas_fsl_anita'] ?? 0) > 0)
                                            De ellas,
                                            <strong>{{ number_format($resultado['ventas']['resumen']['ventas_fsl_anita'], 0, ',', '.') }}</strong>
                                            FSL vinieron de Anita.
                                        @endif
                                        En el TXT no figura la abreviatura FBI/FSL: buscar tipo <code>006</code> y el PV de cierre.
                                    </td>
                                </tr>
                                @endif
                                <tr>
                                    <td><code>{{ LibroIvaDigitalArchivosSupport::VENTAS_ALICUOTAS }}</code></td>
                                    <td class="text-right">{{ number_format($resultado['ventas']['resumen']['alicuotas'] ?? 0, 0, ',', '.') }}</td>
                                    <td class="text-muted">
                                        Factura B a CF an&oacute;nimo: un rengl&oacute;n con n&uacute;mero desde y hasta (doc. 99).
                                        B sobre el umbral o con DNI/CUIT: comprobante individual, desde = hasta.
                                    </td>
                                </tr>
                                <tr>
                                    <td><code>{{ LibroIvaDigitalArchivosSupport::VENTAS_ANULADOS }}</code></td>
                                    <td class="text-right">{{ number_format($resultado['anulados']['resumen']['ventas'] ?? 0, 0, ',', '.') }}</td>
                                    <td class="text-muted">Ventas con CAE eliminadas en el período</td>
                                </tr>
                                <tr>
                                    <td><code>{{ LibroIvaDigitalArchivosSupport::COMPRAS_CBTE }}</code></td>
                                    <td class="text-right">{{ number_format($resultado['compras']['resumen']['comprobantes'] ?? 0, 0, ',', '.') }}</td>
                                    <td class="text-right">${{ number_format($resultado['compras']['resumen']['importe_total'] ?? 0, 2, ',', '.') }}</td>
                                </tr>
                                @if (($resultado['compras']['resumen']['comprobantes_anita'] ?? 0) > 0)
                                <tr>
                                    <td colspan="3" class="text-muted small py-0">
                                        {{ number_format($resultado['compras']['resumen']['comprobantes_anita'], 0, ',', '.') }}
                                        comprobantes solo en Anita (no estaban en ERP).
                                    </td>
                                </tr>
                                @endif
                                <tr>
                                    <td><code>{{ LibroIvaDigitalArchivosSupport::COMPRAS_ALICUOTAS }}</code></td>
                                    <td class="text-right">{{ number_format($resultado['compras']['resumen']['alicuotas'] ?? 0, 0, ',', '.') }}</td>
                                    <td class="text-muted">
                                        Neto Portal ${{ number_format($resultado['compras']['resumen']['neto_portal'] ?? 0, 2, ',', '.') }}
                                        (facturas ${{ number_format($resultado['compras']['resumen']['neto_facturas'] ?? 0, 2, ',', '.') }}
                                        − NC ${{ number_format($resultado['compras']['resumen']['neto_nc'] ?? 0, 2, ',', '.') }});
                                        IVA Portal ${{ number_format($resultado['compras']['resumen']['iva_portal'] ?? 0, 2, ',', '.') }}.
                                        TXT en pesos (PES, tipo de cambio 1). Si Portal muestra miles de millones,
                                        borrar el libro de compras e importar de nuevo.
                                    </td>
                                </tr>
                                <tr>
                                    <td><code>{{ LibroIvaDigitalArchivosSupport::COMPRAS_ANULADOS }}</code></td>
                                    <td class="text-right">{{ number_format($resultado['anulados']['resumen']['compras'] ?? 0, 0, ',', '.') }}</td>
                                    <td class="text-muted">Compras anuladas en el período</td>
                                </tr>
                                <tr>
                                    <td><code>{{ LibroIvaDigitalArchivosSupport::IMPORTACION_BIENES_ALICUOTA }}</code></td>
                                    <td class="text-right">{{ number_format($resultado['importaciones']['resumen']['bienes'] ?? 0, 0, ',', '.') }}</td>
                                    <td class="text-muted">Tabla auxiliar + tipos con flag despacho (066)</td>
                                </tr>
                                <tr>
                                    <td><code>{{ LibroIvaDigitalArchivosSupport::IMPORTACION_SERVICIOS_CREDITO_FISCAL }}</code></td>
                                    <td class="text-right">{{ number_format($resultado['importaciones']['resumen']['servicios'] ?? 0, 0, ',', '.') }}</td>
                                    <td class="text-muted">Tabla <code>libro_iva_importacion_servicio</code></td>
                                </tr>
                                <tr>
                                    <td><code>{{ LibroIvaDigitalArchivosSupport::IVA_SIMPLE_DEBITO_FISCAL }}</code></td>
                                    <td class="text-right">{{ number_format($resultado['iva_simple']['resumen']['renglones_debito'] ?? 0, 0, ',', '.') }}</td>
                                    <td class="text-muted">
                                        {{ number_format($resultado['iva_simple']['resumen']['actividades'] ?? 0, 0, ',', '.') }}
                                        actividad(es) ARCA
                                    </td>
                                </tr>
                                <tr>
                                    <td><code>{{ LibroIvaDigitalArchivosSupport::IVA_SIMPLE_CREDITO_FISCAL }}</code></td>
                                    <td class="text-right">{{ number_format($resultado['iva_simple']['resumen']['renglones_credito'] ?? 0, 0, ',', '.') }}</td>
                                    <td class="text-muted">Compras ERP + Anita (concepto × alícuota, gravado e IVA pareados)</td>
                                </tr>
                                <tr>
                                    <td><code>{{ LibroIvaDigitalArchivosSupport::IVA_SIMPLE_RESTITUCION_DEBITO_FISCAL }}</code></td>
                                    <td class="text-right">{{ number_format($resultado['iva_simple']['resumen']['renglones_restitucion_debito'] ?? 0, 0, ',', '.') }}</td>
                                    <td class="text-muted">Notas de crédito ventas</td>
                                </tr>
                                <tr>
                                    <td><code>{{ LibroIvaDigitalArchivosSupport::IVA_SIMPLE_RESTITUCION_CREDITO_FISCAL }}</code></td>
                                    <td class="text-right">{{ number_format($resultado['iva_simple']['resumen']['renglones_restitucion_credito'] ?? 0, 0, ',', '.') }}</td>
                                    <td class="text-muted">Notas de crédito compras</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    @if (!empty($resultado['iva_simple']['resumen_por_actividad']))
                        <h5 class="mb-2">IVA Simple — débito fiscal por actividad ARCA</h5>
                        <p class="text-muted small">
                            Misma fuente que el Libro IVA Digital de ventas. El gravado/IVA sale de las alícuotas
                            del <code>VENTAS_CBTE</code>; el exento/no gravado es el campo
                            <code>operaciones_exentas</code> (tipo operación 3, RG 5705).
                            <strong>Neto gravado</strong> e <strong>IVA débito</strong> son solo facturas;
                            las NC van en <strong>Neto NC</strong> e <strong>IVA restitución</strong>.
                            Para cruzar con Portal: neto gravado − neto NC, IVA débito − IVA restitución.
                            Actividad <code>920009</code> (apuestas): Facturas B tipo <code>006</code> del PV de cierre.
                        </p>
                        <div class="table-responsive mb-3">
                            <table class="table table-bordered table-sm" id="tabla-iva-simple-actividad">
                                <thead style="background-color:#85C1E9;color:#17202A;">
                                    <tr>
                                        <th>Cód. actividad</th>
                                        <th>Actividad ARCA</th>
                                        <th class="text-right">Rengl. débito</th>
                                        <th class="text-right">Rengl. restitución</th>
                                        <th class="text-right">Neto gravado</th>
                                        <th class="text-right">Neto NC</th>
                                        <th class="text-right">IVA débito</th>
                                        <th class="text-right">Exento / no grav.</th>
                                        <th class="text-right">IVA restitución</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($resultado['iva_simple']['resumen_por_actividad'] as $filaActividad)
                                        <tr @if (($filaActividad['actividad_codigo'] ?? '') === '000000') class="table-warning" @elseif (($filaActividad['actividad_codigo'] ?? '') === '920009') class="table-info" @endif>
                                            <td><code>{{ $filaActividad['actividad_codigo'] ?? '' }}</code></td>
                                            <td>{{ $filaActividad['actividad_nombre'] ?? '—' }}</td>
                                            <td class="text-right">{{ number_format($filaActividad['renglones_debito'] ?? 0, 0, ',', '.') }}</td>
                                            <td class="text-right">{{ number_format($filaActividad['renglones_restitucion'] ?? 0, 0, ',', '.') }}</td>
                                            <td class="text-right">${{ number_format($filaActividad['neto_gravado'] ?? 0, 2, ',', '.') }}</td>
                                            <td class="text-right">${{ number_format($filaActividad['neto_restitucion'] ?? 0, 2, ',', '.') }}</td>
                                            <td class="text-right">${{ number_format($filaActividad['iva_debito'] ?? 0, 2, ',', '.') }}</td>
                                            <td class="text-right">${{ number_format($filaActividad['exento'] ?? 0, 2, ',', '.') }}</td>
                                            <td class="text-right">${{ number_format($filaActividad['iva_restitucion'] ?? 0, 2, ',', '.') }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                                <tfoot>
                                    <tr class="font-weight-bold">
                                        <td colspan="4">Total período</td>
                                        <td class="text-right">
                                            ${{ number_format(collect($resultado['iva_simple']['resumen_por_actividad'])->sum('neto_gravado'), 2, ',', '.') }}
                                        </td>
                                        <td class="text-right">
                                            ${{ number_format(collect($resultado['iva_simple']['resumen_por_actividad'])->sum('neto_restitucion'), 2, ',', '.') }}
                                        </td>
                                        <td class="text-right">
                                            ${{ number_format($resultado['iva_simple']['resumen']['total_iva_debito'] ?? 0, 2, ',', '.') }}
                                        </td>
                                        <td class="text-right">
                                            ${{ number_format(collect($resultado['iva_simple']['resumen_por_actividad'])->sum('exento'), 2, ',', '.') }}
                                        </td>
                                        <td class="text-right">
                                            ${{ number_format(collect($resultado['iva_simple']['resumen_por_actividad'])->sum('iva_restitucion'), 2, ',', '.') }}
                                        </td>
                                    </tr>
                                </tfoot>
                            </table>
                        </div>
                    @endif

                    @if (!empty($resultado['iva_simple']['resumen_por_concepto']))
                        <h5 class="mb-2">IVA Simple — crédito fiscal por concepto (compras)</h5>
                        <p class="text-muted small">
                            Misma fuente que el Libro IVA Digital de compras (ERP + Anita sin solapar).
                            El CSV de crédito solo admite gravado + IVA. Las NC van en <strong>Neto NC</strong>
                            e <strong>IVA restitución</strong> (Portal = gravado − NC).
                            En el TXT, las facturas C (monotributo) van en no gravado para que
                            el total cierre; el tipo 011-016 y la FCE C 211-216 las identifican. En este resumen
                            quedan en <strong>Monotributo</strong> para cruzar con el Libro IVA
                            Compras (el Portal suele sumarlas en «No gravado + exento»).
                            El descuento exento (p. ej. Edesur) netea y conserva el signo.
                            Las retenciones SIRTAC de liquidaciones FISE / medio de cobro
                            van a Otros tributos, no a esta columna.
                        </p>
                        <div class="table-responsive mb-3">
                            <table class="table table-bordered table-sm" id="tabla-iva-simple-concepto">
                                <thead style="background-color:#82E0AA;color:#17202A;">
                                    <tr>
                                        <th>Concepto</th>
                                        <th class="text-right">Rengl. crédito</th>
                                        <th class="text-right">Rengl. restitución</th>
                                        <th class="text-right">Neto gravado</th>
                                        <th class="text-right">Neto NC</th>
                                        <th class="text-right">IVA crédito</th>
                                        <th class="text-right">IVA computable</th>
                                        <th class="text-right">IVA restitución</th>
                                        <th class="text-right">Exento / no grav.</th>
                                        <th class="text-right">Monotributo</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($resultado['iva_simple']['resumen_por_concepto'] as $filaConcepto)
                                        <tr>
                                            <td>
                                                <code>{{ $filaConcepto['concepto'] ?? '' }}</code>
                                                {{ $filaConcepto['concepto_nombre'] ?? '' }}
                                            </td>
                                            <td class="text-right">{{ number_format($filaConcepto['renglones_credito'] ?? 0, 0, ',', '.') }}</td>
                                            <td class="text-right">{{ number_format($filaConcepto['renglones_restitucion'] ?? 0, 0, ',', '.') }}</td>
                                            <td class="text-right">${{ number_format($filaConcepto['neto_gravado'] ?? 0, 2, ',', '.') }}</td>
                                            <td class="text-right">${{ number_format($filaConcepto['neto_restitucion'] ?? 0, 2, ',', '.') }}</td>
                                            <td class="text-right">${{ number_format($filaConcepto['iva_credito'] ?? 0, 2, ',', '.') }}</td>
                                            <td class="text-right">${{ number_format($filaConcepto['iva_computable'] ?? 0, 2, ',', '.') }}</td>
                                            <td class="text-right">${{ number_format($filaConcepto['iva_restitucion'] ?? 0, 2, ',', '.') }}</td>
                                            <td class="text-right">—</td>
                                            <td class="text-right">—</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                                <tfoot>
                                    <tr class="font-weight-bold">
                                        <td colspan="3">Total período</td>
                                        <td class="text-right">
                                            ${{ number_format(collect($resultado['iva_simple']['resumen_por_concepto'])->sum('neto_gravado'), 2, ',', '.') }}
                                        </td>
                                        <td class="text-right">
                                            ${{ number_format(collect($resultado['iva_simple']['resumen_por_concepto'])->sum('neto_restitucion'), 2, ',', '.') }}
                                        </td>
                                        <td class="text-right">
                                            ${{ number_format($resultado['iva_simple']['resumen']['total_iva_credito'] ?? 0, 2, ',', '.') }}
                                        </td>
                                        <td class="text-right">
                                            ${{ number_format(collect($resultado['iva_simple']['resumen_por_concepto'])->sum('iva_computable'), 2, ',', '.') }}
                                        </td>
                                        <td class="text-right">
                                            ${{ number_format(collect($resultado['iva_simple']['resumen_por_concepto'])->sum('iva_restitucion'), 2, ',', '.') }}
                                        </td>
                                        <td class="text-right">
                                            ${{ number_format(
                                                ($resultado['iva_simple']['resumen']['total_exento_compras'] ?? 0)
                                                + ($resultado['iva_simple']['resumen']['total_no_integra_compras'] ?? 0),
                                                2, ',', '.'
                                            ) }}
                                        </td>
                                        <td class="text-right">
                                            ${{ number_format($resultado['iva_simple']['resumen']['total_monotributo_compras'] ?? 0, 2, ',', '.') }}
                                        </td>
                                    </tr>
                                    <tr class="table-info">
                                        <td colspan="3">A cruzar con Portal (facturas − NC)</td>
                                        <td class="text-right">
                                            ${{ number_format($resultado['iva_simple']['resumen']['total_neto_portal'] ?? 0, 2, ',', '.') }}
                                        </td>
                                        <td class="text-right">—</td>
                                        <td class="text-right">
                                            ${{ number_format($resultado['iva_simple']['resumen']['total_iva_portal'] ?? 0, 2, ',', '.') }}
                                        </td>
                                        <td colspan="4" class="text-muted small">
                                            Incluye importaciones del libro. Portal informa el neto, no el bruto de facturas.
                                        </td>
                                    </tr>
                                </tfoot>
                            </table>
                        </div>
                    @endif

                    <p class="text-muted small mb-0">
                        Período {{ $resultado['periodo']['etiqueta'] ?? '' }}.
                        Importaciones de bienes: además de la tabla auxiliar
                        (<code>libro_iva_importacion_bien</code>), los tipos de compra con el flag
                        «Despacho importación (066)» en el ABM salen como tipo 066 si tienen número
                        de despacho (lote o leyenda). Los tipos con «Factura importación exterior»
                        no entran a COMPRAS_CBTE: ARCA informa el despacho, no la factura del exterior.
                        Ajustes DJ: <code>libro_iva_ajuste_dj</code>.
                        Las ventas del Libro / IVA Simple usan el mismo filtro que el reporte
                        <strong>IVA ventas</strong> (punto de venta y tipo con tilde
                        &laquo;Va al IVA ventas&raquo;; no exige CAE; incluye letra T / TurIVA
                        cuando el tipo va al IVA ventas).
                    </p>
                        </div>
                    </div>
                @elseif ($consultado)
                    <p class="text-muted">No se generaron datos para los filtros indicados.</p>
                @endif
            </div>
        </div>
    </div>
</div>

@include('includes.proceso_overlay_aviso', [
    'overlayId' => 'libro-iva-digital-procesando-overlay',
    'tituloId' => 'libro-iva-digital-procesando-titulo',
    'subtituloId' => 'libro-iva-digital-procesando-subtitulo',
    'titulo' => 'Generando Libro IVA Digital e IVA Simple…',
    'subtitulo' => 'Armando ventas, compras (ERP y Anita) e importes por actividad/concepto. Puede demorar. No cierre la página.',
])

<script>
    (function () {
        var overlay = document.getElementById('libro-iva-digital-procesando-overlay');
        if (!overlay) {
            return;
        }

        var reloj = null;
        var inicio = 0;
        var pollDescarga = null;
        var subtituloBase = '';

        var aviso = overlay.querySelector('.alert');
        if (aviso && !document.getElementById('libro-iva-digital-procesando-cerrar')) {
            var cerrar = document.createElement('button');
            cerrar.type = 'button';
            cerrar.id = 'libro-iva-digital-procesando-cerrar';
            cerrar.className = 'btn btn-sm btn-outline-dark mt-3';
            cerrar.textContent = 'Cerrar aviso';
            cerrar.addEventListener('click', function () {
                ocultarProcesoOverlay();
            });
            aviso.appendChild(cerrar);
        }

        function textoReloj() {
            var seg = Math.max(0, Math.round((Date.now() - inicio) / 1000));
            return subtituloBase + ' Lleva ' + seg + ' s.';
        }

        function mostrarProcesoOverlay(titulo, subtitulo) {
            if (titulo) {
                var tituloEl = document.getElementById('libro-iva-digital-procesando-titulo');
                if (tituloEl) {
                    tituloEl.textContent = titulo;
                }
            }
            subtituloBase = subtitulo || 'Puede demorar. No cierre la página.';
            inicio = Date.now();
            var subEl = document.getElementById('libro-iva-digital-procesando-subtitulo');
            if (subEl) {
                subEl.textContent = textoReloj();
            }
            if (reloj) {
                window.clearInterval(reloj);
            }
            reloj = window.setInterval(function () {
                var sub = document.getElementById('libro-iva-digital-procesando-subtitulo');
                if (sub && overlay.getAttribute('aria-hidden') === 'false') {
                    sub.textContent = textoReloj();
                }
            }, 1000);
            overlay.classList.remove('d-none');
            overlay.style.setProperty('display', 'flex', 'important');
            overlay.setAttribute('aria-hidden', 'false');
        }

        function ocultarProcesoOverlay() {
            if (reloj) {
                window.clearInterval(reloj);
                reloj = null;
            }
            if (pollDescarga) {
                window.clearInterval(pollDescarga);
                pollDescarga = null;
            }
            overlay.classList.add('d-none');
            overlay.style.setProperty('display', 'none', 'important');
            overlay.setAttribute('aria-hidden', 'true');
        }

        var form = document.getElementById('form-libro-iva-digital');
        if (form) {
            form.addEventListener('submit', function () {
                if (typeof form.checkValidity === 'function' && !form.checkValidity()) {
                    return;
                }
                var btn = document.getElementById('btn-consultar-libro-iva-digital');
                if (btn) {
                    btn.disabled = true;
                }
                mostrarProcesoOverlay(
                    'Generando Libro IVA Digital e IVA Simple…',
                    'Armando ventas, compras (ERP y Anita). En BSA septiembre tarda cerca de un minuto. No cierre la página.'
                );
            });
        }

        var btnZip = document.getElementById('btn-exportar-libro-iva-digital');
        if (btnZip) {
            btnZip.addEventListener('click', function (event) {
                event.preventDefault();
                descargarConOverlay(
                    btnZip.getAttribute('href'),
                    'Armando ZIP de Libro IVA Digital…',
                    'Vuelve a armar ventas, compras y Anita. En BSA septiembre tarda cerca de un minuto.'
                );
            });
        }

        var btnIvaSimple = document.getElementById('btn-exportar-iva-simple');
        if (btnIvaSimple) {
            btnIvaSimple.addEventListener('click', function (event) {
                event.preventDefault();
                descargarConOverlay(
                    btnIvaSimple.getAttribute('href'),
                    'Armando ZIP de IVA Simple…',
                    'Vuelve a armar ventas, compras y Anita. En BSA septiembre tarda cerca de un minuto.'
                );
            });
        }

        function urlConToken(url, token) {
            return url + (url.indexOf('?') >= 0 ? '&' : '?') + 'descarga_token=' + encodeURIComponent(token);
        }

        function cookieDescarga(token) {
            var partes = document.cookie ? document.cookie.split(';') : [];
            var i;
            for (i = 0; i < partes.length; i++) {
                var item = partes[i].replace(/^\s+/, '');
                if (item.indexOf('lid_descarga=') === 0) {
                    return item.substring('lid_descarga='.length) === token;
                }
            }
            return false;
        }

        function descargarConOverlay(url, titulo, subtitulo) {
            if (!url) {
                return;
            }
            var token = String(Date.now());
            mostrarProcesoOverlay(titulo, subtitulo);
            var iframe = document.getElementById('lid-download-frame');
            if (!iframe) {
                iframe = document.createElement('iframe');
                iframe.id = 'lid-download-frame';
                iframe.setAttribute('title', 'Descarga Libro IVA Digital');
                iframe.style.display = 'none';
                document.body.appendChild(iframe);
            }
            iframe.onload = function () {
                if (cookieDescarga(token)) {
                    document.cookie = 'lid_descarga=; Max-Age=0; path=/';
                    ocultarProcesoOverlay();
                }
            };
            if (pollDescarga) {
                window.clearInterval(pollDescarga);
            }
            pollDescarga = window.setInterval(function () {
                if (!cookieDescarga(token)) {
                    return;
                }
                document.cookie = 'lid_descarga=; Max-Age=0; path=/';
                ocultarProcesoOverlay();
            }, 500);
            iframe.src = urlConToken(url, token);
        }

        document.addEventListener('click', function (event) {
            var btn = event.target.closest('.btn-copiar-importe-arca');
            if (!btn) {
                return;
            }
            var valor = btn.getAttribute('data-valor') || '';
            var avisar = function () {
                var orig = btn.innerHTML;
                btn.innerHTML = '<i class="fa fa-check"></i> Copiado';
                window.setTimeout(function () {
                    btn.innerHTML = orig;
                }, 1200);
            };
            if (navigator.clipboard && window.isSecureContext) {
                navigator.clipboard.writeText(valor).then(avisar);
                return;
            }
            var campo = document.createElement('textarea');
            campo.value = valor;
            campo.style.position = 'fixed';
            campo.style.opacity = '0';
            document.body.appendChild(campo);
            campo.select();
            try {
                document.execCommand('copy');
                avisar();
            } finally {
                document.body.removeChild(campo);
            }
        });

        document.addEventListener('click', function (event) {
            var fila = event.target.closest('.lid-fila-credito');
            if (!fila) {
                return;
            }
            var detalle = document.getElementById(fila.getAttribute('data-detalle'));
            if (detalle) {
                detalle.classList.toggle('d-none');
            }
        });

        ocultarProcesoOverlay();
        window.addEventListener('pageshow', ocultarProcesoOverlay);
        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape' || event.keyCode === 27) {
                ocultarProcesoOverlay();
            }
        });
    })();
</script>
@endsection
