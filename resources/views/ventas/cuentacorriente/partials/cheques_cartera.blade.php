@php
    use App\Support\Cuentacorriente\CuentacorrienteSaldosPorMoneda;
    use App\Support\Ventas\ClienteCuentacorrienteChequesCarteraSupport;

    $chequesCartera = $chequesCartera ?? collect();
    $totalesChequesCartera = $totalesChequesCartera ?? ['cantidad' => 0, 'por_moneda' => [], 'total_pesos' => 0.0];
    $expresion = CuentacorrienteSaldosPorMoneda::resolverExpresion($expresion ?? null);
    $enPesos = CuentacorrienteSaldosPorMoneda::esExpresionPesos($expresion);
    $abrevLocal = CuentacorrienteSaldosPorMoneda::abreviaturaLocal();
    $mostrarColumnaEmpresa = (bool) ($mostrarColumnaEmpresa ?? false);
    $paraPdf = ! empty($para_pdf);
    $paraExcel = ! empty($para_excel);
    $puedeVerCheque = ! $paraPdf && ! $paraExcel && (can('listar-cheque', false) || can('editar-cheque', false));
    $cantidadCheques = (int) ($totalesChequesCartera['cantidad'] ?? $chequesCartera->count());
    $formatearMontoCheque = static function ($valor, $abreviatura = '') use ($paraExcel) {
        if ($paraExcel) {
            return number_format((float) $valor, 2, '.', '');
        }

        return CuentacorrienteSaldosPorMoneda::formatearMonto((float) $valor, (string) $abreviatura);
    };
    $resumenTotales = [];
    foreach ($totalesChequesCartera['por_moneda'] ?? [] as $filaTotal) {
        $resumenTotales[] = $formatearMontoCheque(
            (float) ($filaTotal['total'] ?? 0),
            (string) ($filaTotal['abreviatura'] ?? '')
        );
    }
    $textoTotal = $enPesos
        ? $formatearMontoCheque((float) ($totalesChequesCartera['total_pesos'] ?? 0), $abrevLocal)
        : implode(' · ', $resumenTotales);
@endphp

@if (! $paraPdf && ! $paraExcel)
    <div class="card card-outline card-info mt-3 mb-2">
        <div class="card-header py-2">
            <h3 class="card-title mb-0">
                Cheques en cartera posdatados
                <span class="badge badge-info ml-1">{{ $cantidadCheques }}</span>
            </h3>
            @if ($textoTotal !== '')
                <div class="card-tools">
                    <span class="font-weight-bold">{{ $textoTotal }}</span>
                </div>
            @endif
        </div>
        <div class="card-body p-0">
            <p class="text-muted small px-3 pt-2 mb-2">
                Cheques recibidos del cliente, todavía en cartera y con fecha de pago posterior a hoy.
                La cobranza ya bajó la cuenta corriente; el importe todavía no está acreditado.
            </p>
            <div class="table-responsive p-0">
                <table class="table table-sm table-bordered table-hover mb-0">
                    <thead style="background:#85C1E9;color:#17202A;">
                        <tr>
                            <th>ID</th>
                            @if ($mostrarColumnaEmpresa)
                                <th>Empresa</th>
                            @endif
                            <th>Número</th>
                            <th>Int.</th>
                            <th>Emisión</th>
                            <th>Pago</th>
                            <th>Banco</th>
                            <th>Tipo</th>
                            <th>Moneda</th>
                            <th class="text-right">Monto</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($chequesCartera as $cheque)
                            @php
                                $montoCheque = ClienteCuentacorrienteChequesCarteraSupport::montoMostrar($cheque, $enPesos);
                                $abrevCheque = ClienteCuentacorrienteChequesCarteraSupport::abreviaturaMostrar($cheque, $enPesos);
                            @endphp
                            <tr>
                                <td>
                                    @if ($puedeVerCheque)
                                        <a href="{{ route('editar_cheque', ['id' => $cheque->id, 'origen' => 'modal_consulta', 'vista' => 'consulta']) }}"
                                           class="text-primary"
                                           target="_blank"
                                           rel="noopener">{{ $cheque->id }}</a>
                                    @else
                                        {{ $cheque->id }}
                                    @endif
                                </td>
                                @if ($mostrarColumnaEmpresa)
                                    <td>{{ $cheque->empresas->nombre ?? '' }}</td>
                                @endif
                                <td>{{ $cheque->numerocheque }}</td>
                                <td>{{ $cheque->nro_interno_anita }}</td>
                                <td>{{ ClienteCuentacorrienteChequesCarteraSupport::fechaDmy($cheque->fechaemision) }}</td>
                                <td>{{ ClienteCuentacorrienteChequesCarteraSupport::fechaDmy($cheque->fechapago) }}</td>
                                <td>{{ $cheque->bancos->nombre ?? '' }}</td>
                                <td>
                                    {{ ClienteCuentacorrienteChequesCarteraSupport::etiquetaTipo($cheque) }}
                                    @if (ClienteCuentacorrienteChequesCarteraSupport::estaCaucionado($cheque))
                                        <span class="badge badge-warning">Cauc.</span>
                                    @endif
                                </td>
                                <td>{{ $enPesos ? $abrevLocal : ($cheque->monedas->abreviatura ?? '') }}</td>
                                <td class="text-right">{{ $formatearMontoCheque($montoCheque, $abrevCheque) }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="{{ $mostrarColumnaEmpresa ? 10 : 9 }}" class="text-center text-muted">
                                    El cliente no tiene cheques en cartera posdatados.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                    @if ($cantidadCheques > 0)
                        <tfoot>
                            <tr class="font-weight-bold bg-light">
                                <td colspan="{{ $mostrarColumnaEmpresa ? 9 : 8 }}" class="text-right">Total cheques posdatados</td>
                                <td class="text-right">{{ $textoTotal }}</td>
                            </tr>
                        </tfoot>
                    @endif
                </table>
            </div>
        </div>
    </div>
@else
    <p @if ($paraPdf) style="margin: 14px 0 6px; font-weight: bold;" @endif>
        Cheques en cartera posdatados
        @if ($cantidadCheques > 0)
            · {{ $cantidadCheques }}
            @if ($textoTotal !== '')
                · {{ $textoTotal }}
            @endif
        @endif
    </p>
    <table class="{{ $paraPdf ? 'data' : '' }}">
        <thead>
            <tr class="columnas">
                <th>ID</th>
                @if ($mostrarColumnaEmpresa)
                    <th>Empresa</th>
                @endif
                <th>Número</th>
                <th>Int.</th>
                <th>Emisión</th>
                <th>Pago</th>
                <th>Banco</th>
                <th>Tipo</th>
                <th>Moneda</th>
                <th style="text-align:right;">Monto</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($chequesCartera as $cheque)
                @php
                    $montoCheque = ClienteCuentacorrienteChequesCarteraSupport::montoMostrar($cheque, $enPesos);
                    $abrevCheque = ClienteCuentacorrienteChequesCarteraSupport::abreviaturaMostrar($cheque, $enPesos);
                @endphp
                <tr>
                    <td>{{ $cheque->id }}</td>
                    @if ($mostrarColumnaEmpresa)
                        <td>{{ $cheque->empresas->nombre ?? '' }}</td>
                    @endif
                    <td>{{ $cheque->numerocheque }}</td>
                    <td>{{ $cheque->nro_interno_anita }}</td>
                    <td>{{ ClienteCuentacorrienteChequesCarteraSupport::fechaDmy($cheque->fechaemision) }}</td>
                    <td>{{ ClienteCuentacorrienteChequesCarteraSupport::fechaDmy($cheque->fechapago) }}</td>
                    <td>{{ $cheque->bancos->nombre ?? '' }}</td>
                    <td>{{ ClienteCuentacorrienteChequesCarteraSupport::etiquetaTipo($cheque) }}</td>
                    <td>{{ $enPesos ? $abrevLocal : ($cheque->monedas->abreviatura ?? '') }}</td>
                    <td style="text-align:right;">{{ $formatearMontoCheque($montoCheque, $abrevCheque) }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="{{ $mostrarColumnaEmpresa ? 10 : 9 }}" style="text-align:center;">
                        El cliente no tiene cheques en cartera posdatados.
                    </td>
                </tr>
            @endforelse
        </tbody>
    </table>
@endif
