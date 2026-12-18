@extends("theme.$theme.layout")
@section('titulo')
    Cuenta Corriente de Clientes
@endsection

@section("scripts")
<script src="{{asset("assets/pages/scripts/admin/index.js")}}" type="text/javascript"></script>
<script src="{{asset("assets/pages/scripts/ventas/cuentacorriente/consulta.js")}}" type="text/javascript"></script>
<script src="{{ asset('assets/pages/scripts/ventas/cuentacorriente/modo.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/ventas/cuentacorriente/modo.js')) ?: time() }}" type="text/javascript"></script>
<script src="{{ asset('assets/pages/scripts/includes/erp-workspace-panel.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/includes/erp-workspace-panel.js')) ?: time() }}" type="text/javascript"></script>
@endsection

<?php
use App\Helpers\biblioteca;
use App\Support\Configuracion\EmpresaFiltroExternoSupport;
use App\Support\Cuentacorriente\CuentacorrienteSaldosPorMoneda;
use App\Support\Ventas\ClienteCuentacorrientePreferenciasUsuario;
use App\Support\Ventas\ClienteCuentacorrienteGrillaSupport;

$modoCuentaCorriente = ($modoVista ?? ClienteCuentacorrientePreferenciasUsuario::MODO_CUENTA_CORRIENTE)
    === ClienteCuentacorrientePreferenciasUsuario::MODO_CUENTA_CORRIENTE;
$mostrarSaldoCorrido = (bool) ($mostrarSaldoCorrido ?? false);
$monedaId = $monedaId ?? null;
$expresion = CuentacorrienteSaldosPorMoneda::resolverExpresion($expresion ?? null);
$enPesos = CuentacorrienteSaldosPorMoneda::esExpresionPesos($expresion);
$abrevLocal = CuentacorrienteSaldosPorMoneda::abreviaturaLocal();
$verChequesCartera = (bool) ($verChequesCartera ?? false);
$queryFiltrosCliente = [
    'busqueda' => $busqueda ?? '',
    'modo_vista' => $modoVista ?? ClienteCuentacorrientePreferenciasUsuario::MODO_CUENTA_CORRIENTE,
    'moneda_id' => CuentacorrienteSaldosPorMoneda::valorQuery($monedaId),
    'expresion' => $expresion,
    'ver_cheques_cartera' => $verChequesCartera ? 1 : 0,
];
if (($retornoQuery ?? '') !== '') {
    $queryFiltrosCliente['retorno'] = $retornoQuery;
}
$empresaScope = $empresaScope ?? 'todas';
$empresaId = isset($empresaId) ? (int) $empresaId : 0;
$mostrarColumnaEmpresa = (bool) ($mostrarColumnaEmpresa ?? false);
$colspanPie = $mostrarColumnaEmpresa ? 8 : 7;
if ($empresaScope === 'todas') {
    $queryFiltrosCliente['empresa_todas'] = 1;
} elseif ($empresaId > 0) {
    $queryFiltrosCliente['empresa_id'] = $empresaId;
}
$volverListadoUrl = $volverListadoUrl ?? route('cliente');
$exportarCcCliente = [
    'ruta' => 'listar_cuentacorriente_cliente',
    'id' => $id,
    'busqueda' => $busqueda ?? '',
    'queryExtra' => $queryFiltrosCliente,
    'variant' => 'compact',
];
$chipsEmpresaCc = EmpresaFiltroExternoSupport::mostrarChips();
?>

@section('contenido')
<div class="row">
    <div class="col-lg-12">
        @include('includes.mensaje')
        <div class="card card-info">
            <div class="card-header">
                <h3 class="card-title">Cuenta Corriente Cliente: {{ $nombrecliente }}</h3>
                <div class="card-tools d-flex flex-wrap align-items-center justify-content-end">
                    @if (can('aplicar-cuentacorriente-cliente', false))
                        <a href="{{ route('aplicacion_cuentacorriente_cliente', ['cliente_id' => $id, 'origen' => 'modal_consulta', 'vista' => 'consulta', 'volver_cliente_id' => $id]) }}" target="_blank" rel="noopener" class="btn btn-light btn-sm mr-1">
                            <i class="fa fa-compress-alt"></i> Aplicar comprobantes
                        </a>
                    @endif
                    <a href="{{ $volverListadoUrl }}" class="btn btn-light btn-sm mr-1" data-modo-consulta-omitir="1" title="Volver al index de clientes">
                        <i class="fa fa-fw fa-reply-all"></i> Volver al listado
                    </a>
                </div>
                <div class="d-md-flex justify-content-md-end flex-wrap align-items-center mt-2 mt-md-0">
                    <form action="{{ route('listar_cuentacorriente_cliente', ['id' => $id]) }}" method="GET" id="form-cuentacorriente-filtros" class="d-flex flex-wrap align-items-center">
                        <input type="hidden" name="modo_vista" id="modo_vista" value="{{ $modoVista ?? ClienteCuentacorrientePreferenciasUsuario::MODO_CUENTA_CORRIENTE }}">
                        <input type="hidden" name="moneda_id" value="{{ CuentacorrienteSaldosPorMoneda::valorQuery($monedaId) }}">
                        <input type="hidden" name="expresion" value="{{ $expresion }}">
                        @if (($retornoQuery ?? '') !== '')
                            <input type="hidden" name="retorno" value="{{ $retornoQuery }}">
                        @endif
                        @if ($empresaScope === 'todas')
                            <input type="hidden" name="empresa_todas" value="1">
                        @elseif ($empresaId > 0)
                            <input type="hidden" name="empresa_id" value="{{ $empresaId }}">
                        @endif
                        <div class="custom-control custom-switch mr-3 mb-2">
                            <input type="checkbox"
                                   class="custom-control-input"
                                   id="switch-modo-vista"
                                   @checked(! $modoCuentaCorriente)>
                            <label class="custom-control-label" for="switch-modo-vista" id="label-modo-vista">
                                @if ($modoCuentaCorriente)
                                    Cuenta corriente (Debe / Haber)
                                @else
                                    Deuda (facturas impagas)
                                @endif
                            </label>
                        </div>
                        <div class="custom-control custom-checkbox mr-3 mb-2">
                            <input type="hidden" name="ver_cheques_cartera" value="0">
                            <input type="checkbox"
                                   class="custom-control-input"
                                   id="switch-cheques-cartera"
                                   name="ver_cheques_cartera"
                                   value="1"
                                   @checked($verChequesCartera)>
                            <label class="custom-control-label" for="switch-cheques-cartera" title="Cheques recibidos del cliente, todavía en cartera y con fecha de pago posterior a hoy">
                                Cheques en cartera posdatados
                            </label>
                        </div>
                        <div class="btn-group mb-2">
                            <input type="text" name="busqueda" class="form-control" placeholder="Busqueda ..." value="{{ $busqueda ?? '' }}">
                            <button type="submit" class="btn btn-default">
                                <span class="fa fa-search"></span>
                            </button>
                        </div>
                    </form>
                </div>
            </div>
            @include('ventas.cuentacorriente.partials.filtros_empresa')
            <div class="card-body">
                @include('includes.cuentacorriente.saldos_por_moneda', [
                    'saldosPorMoneda' => $saldosPorMoneda ?? [],
                    'equivalentePesos' => $equivalentePesos ?? [],
                    'monedaId' => $monedaId,
                    'expresion' => $expresion,
                    'ruta' => 'listar_cuentacorriente_cliente',
                    'id' => $id,
                    'queryFiltros' => $queryFiltrosCliente,
                    'exportar' => $chipsEmpresaCc ? null : $exportarCcCliente,
                    'totalesChequesTerceros' => $verChequesCartera
                        ? ($totalesChequesCartera ?? ['cantidad' => 0, 'por_moneda' => [], 'total_pesos' => 0.0])
                        : null,
                ])

                <div class="table-responsive p-0">
                    <table class="table table-striped table-bordered table-hover" id="tabla-paginada">
                        <thead>
                            <tr>
                                <th class="width20">ID</th>
                                @if ($mostrarColumnaEmpresa)
                                    <th>Empresa</th>
                                @endif
                                <th>Fecha</th>
                                <th>Vencimiento</th>
                                <th>Comprobante</th>
                                <th>Moneda</th>
                                @if ($modoCuentaCorriente)
                                    <th style="width: 11%; text-align: right;">Debe</th>
                                    <th style="width: 11%; text-align: right;">Haber</th>
                                    <th style="width: 12%; text-align: right;">Saldo</th>
                                    <th style="width: 13%; text-align: right;">{{ CuentacorrienteSaldosPorMoneda::etiquetaColumnaSaldoPesos() }}</th>
                                @else
                                    <th style="width: 12%; text-align: right;">Importe</th>
                                    <th style="width: 12%; text-align: right;">Aplicado</th>
                                    <th style="width: 12%; text-align: right;">Saldo pendiente</th>
                                @endif
                                <th class="width160" data-orderable="false">Acciones</th>
                            </tr>
                        </thead>
                        <tbody>
                            @php
                                $saldosCorridos = $saldosAnterioresPorMoneda ?? [];
                                $saldoPesos = (float) ($saldoAnteriorPesos ?? 0);
                            @endphp
                            @foreach ($cuentacorriente as $data)
                                @php
                                    $etiquetaComprobante = ClienteCuentacorrienteGrillaSupport::etiquetaComprobante($data);
                                    $importes = CuentacorrienteSaldosPorMoneda::importesParaGrilla(
                                        $data,
                                        $enPesos,
                                        $modoCuentaCorriente
                                            ? static fn ($total, $aplicado) => ClienteCuentacorrienteGrillaSupport::saldoPendienteAbsoluto((float) $total, $aplicado)
                                            : static fn ($total, $aplicado) => ClienteCuentacorrienteGrillaSupport::saldoPendiente((float) $total, $aplicado)
                                    );
                                    $totalMostrar = $importes['total'];
                                    $aplicadoMostrar = $importes['aplicado'];
                                    $saldoPendiente = $importes['saldo_pendiente'];
                                    $abreviaturaFila = $importes['abreviatura'];
                                    $etiquetaMoneda = $importes['etiqueta_moneda'];
                                    $monedaFilaId = $importes['moneda_id'];
                                    if ($modoCuentaCorriente) {
                                        $saldosCorridos = CuentacorrienteSaldosPorMoneda::acumularSaldoCorrido(
                                            $saldosCorridos,
                                            $monedaFilaId,
                                            (float) $data->total
                                        );
                                        $saldoFila = $saldosCorridos[$monedaFilaId] ?? 0.0;
                                        $saldoPesos = CuentacorrienteSaldosPorMoneda::acumularSaldoCorridoPesos(
                                            $saldoPesos,
                                            $data,
                                            (float) $data->total
                                        );
                                        $saldoFilaPesos = $saldoPesos;
                                    }
                                @endphp
                                <tr>
                                    <td class="cuentacorriente_id">{{ $data->id }}</td>
                                    @if ($mostrarColumnaEmpresa)
                                        <td>{{ $data->empresas->nombre ?? '' }}</td>
                                    @endif
                                    <td>{{ date('d/m/Y', strtotime($data->fecha ?? '')) }}</td>
                                    <td>{{ date('d/m/Y', strtotime($data->fechavencimiento ?? '')) }}</td>
                                    <td class="comprobante">
                                        @include('ventas.cuentacorriente.partials.comprobante_grilla', [
                                            'data' => $data,
                                            'etiquetaComprobante' => $etiquetaComprobante,
                                        ])
                                    </td>
                                    <td>
                                        {{ $etiquetaMoneda }}
                                        <input type="hidden" name="moneda" class="form-control moneda" value="{{ $data->monedas->id ?? '' }}">
                                    </td>
                                    @if ($modoCuentaCorriente)
                                        <td class="debe" style="text-align: right;">
                                            @if ($totalMostrar >= 0)
                                                {{ CuentacorrienteSaldosPorMoneda::formatearMonto($totalMostrar, $abreviaturaFila) }}
                                            @endif
                                        </td>
                                        <td class="haber" style="text-align: right;">
                                            @if ($totalMostrar < 0)
                                                {{ CuentacorrienteSaldosPorMoneda::formatearMonto(abs($totalMostrar), $abreviaturaFila) }}
                                            @endif
                                        </td>
                                        <td style="text-align: right;">
                                            {{ CuentacorrienteSaldosPorMoneda::formatearMonto((float) $saldoFila, $data->monedas->abreviatura ?? $abreviaturaFila) }}
                                        </td>
                                        <td style="text-align: right;">
                                            {{ CuentacorrienteSaldosPorMoneda::formatearMonto((float) $saldoFilaPesos, $abrevLocal) }}
                                        </td>
                                    @else
                                        <td style="text-align: right;">
                                            {{ CuentacorrienteSaldosPorMoneda::formatearMonto($totalMostrar, $abreviaturaFila) }}
                                        </td>
                                        <td style="text-align: right;">
                                            @if ($aplicadoMostrar != 0)
                                                {{ CuentacorrienteSaldosPorMoneda::formatearMonto($aplicadoMostrar, $abreviaturaFila) }}
                                            @endif
                                        </td>
                                        <td style="text-align: right;">
                                            {{ CuentacorrienteSaldosPorMoneda::formatearMonto($saldoPendiente, $abreviaturaFila) }}
                                        </td>
                                    @endif
                                    <td>
                                        <input type="hidden" name="total" id="total" class="form-control total" value="{{ $data->total }}"/>
                                        @include('ventas.cuentacorriente.partials.acciones_grilla', ['data' => $data])
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                        @if ($modoCuentaCorriente)
                            <tfoot>
                                <tr class="font-weight-bold bg-light">
                                    <td colspan="{{ $colspanPie }}" class="text-right">Saldos acumulados</td>
                                    <td style="text-align: right;">
                                        {{ CuentacorrienteSaldosPorMoneda::formatearResumen($saldosPorMoneda ?? [], 'saldo_cc') }}
                                    </td>
                                    <td style="text-align: right;">
                                        {{ CuentacorrienteSaldosPorMoneda::formatearMonto((float) ($equivalentePesos['saldo_cc'] ?? 0), $abrevLocal) }}
                                    </td>
                                    <td></td>
                                </tr>
                            </tfoot>
                        @else
                            @php
                                $pendienteFirmado = static fn ($fila) => ClienteCuentacorrienteGrillaSupport::saldoPendiente((float) $fila->total, $fila->aplicado ?? null);
                                $deudaPantalla = $enPesos
                                    ? CuentacorrienteSaldosPorMoneda::deudaPantallaEnPesos(
                                        $cuentacorriente,
                                        static fn ($total, $aplicado) => ClienteCuentacorrienteGrillaSupport::saldoPendiente((float) $total, $aplicado)
                                    )
                                    : CuentacorrienteSaldosPorMoneda::totalesEnPantalla($cuentacorriente, $pendienteFirmado);
                            @endphp
                            <tfoot>
                                <tr class="font-weight-bold bg-light">
                                    <td colspan="{{ $colspanPie }}" class="text-right">{{ $enPesos ? 'Total deuda en pantalla ('.$abrevLocal.')' : 'Total deuda en pantalla' }}</td>
                                    <td style="text-align: right;">
                                        @if ($enPesos)
                                            {{ CuentacorrienteSaldosPorMoneda::formatearMonto((float) $deudaPantalla, $abrevLocal) }}
                                        @else
                                            {{ CuentacorrienteSaldosPorMoneda::formatearResumen($deudaPantalla, 'total') }}
                                        @endif
                                    </td>
                                    <td></td>
                                </tr>
                            </tfoot>
                        @endif
                    </table>
                </div>
                @if ($verChequesCartera)
                    @include('ventas.cuentacorriente.partials.cheques_cartera', [
                        'chequesCartera' => $chequesCartera ?? collect(),
                        'totalesChequesCartera' => $totalesChequesCartera ?? [],
                        'expresion' => $expresion,
                        'mostrarColumnaEmpresa' => $mostrarColumnaEmpresa,
                    ])
                @endif
            </div>
        </div>
    </div>
</div>
@include('ventas.cuentacorriente.modalaplicacion')
{{ $cuentacorriente->appends($queryFiltrosCliente)->links() }}
@endsection
