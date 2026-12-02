@extends("theme.$theme.layout")
@section('titulo')
    Ajuste de percepción
@endsection

@section('scripts')
@php
    $ajustePercepcionPayload = [
        'venta' => $datos['venta'] ?? [],
        'filas' => $datos['filas'] ?? [],
        'tipos_nc' => $datos['tipos_nc'] ?? [],
        'tipos_nd' => $datos['tipos_nd'] ?? [],
        'tipo_nc' => $datos['tipo_nc'] ?? null,
        'tipo_nd' => $datos['tipo_nd'] ?? null,
        'fecha' => $datos['fecha'] ?? date('Y-m-d'),
        'tipotransaccion_id_old' => old('tipotransaccion_id'),
        'emite_nc' => $datos['emite_nc'] ?? \App\Support\Ventas\NotaCreditoClienteAprobacionSupport::payloadFrontend(),
        'url_editar_cliente' => ! empty($datos['venta']['cliente_id'])
            ? route('editar_cliente', ['id' => (int) $datos['venta']['cliente_id']])
                .'?origen=modal_consulta&vista=consulta'
            : '',
    ];
@endphp
<script>
window.AJUSTE_PERCEPCION = @json($ajustePercepcionPayload);
window.NOTA_CREDITO_CLIENTE = @json($ajustePercepcionPayload['emite_nc']);
</script>
<script src="{{ asset('assets/pages/scripts/ventas/cliente/consulta.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/ventas/cliente/consulta.js')) ?: time() }}"></script>
<script src="{{ asset('assets/pages/scripts/ventas/factura/ajuste_percepcion.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/ventas/factura/ajuste_percepcion.js')) ?: time() }}"></script>
@endsection

@section('contenido')
@include('includes.mensaje')
@php
    $venta = $datos['venta'] ?? [];
    $filas = $datos['filas'] ?? [];
    $tiposNc = $datos['tipos_nc'] ?? [];
    $tiposNd = $datos['tipos_nd'] ?? [];
    $tipoNc = $datos['tipo_nc'] ?? ($tiposNc[0] ?? null);
    $tipoNd = $datos['tipo_nd'] ?? ($tiposNd[0] ?? null);
    $accionOld = old('accion', 'devolver');
    $tipoIdOld = (int) old('tipotransaccion_id', 0);
@endphp
<div class="card card-primary">
    <div class="card-header">
        <div class="d-flex align-items-center justify-content-between w-100 flex-wrap">
            <h3 class="card-title mb-0 float-none">Ajuste fiscal de percepción</h3>
            <a href="{{ route('factura') }}" class="btn btn-outline-light btn-sm ml-auto">
                <i class="fa fa-reply-all"></i> Volver al listado
            </a>
        </div>
    </div>
    <div class="card-body">
        <p class="mb-3 text-muted">
            Emite una nota de crédito (devolver) o de débito (cobrar) con CAE, vinculada a la factura,
            solo por percepción de IVA y/o IIBB.
        </p>

        @php
            $exigeEmiteNc = ! empty(($datos['emite_nc'] ?? [])['exige']);
            $clienteEmiteNc = ! empty($venta['cliente_emite_nc']);
            $clienteIdAjuste = (int) ($venta['cliente_id'] ?? 0);
            $puedeAbrirCliente = ! empty(($datos['emite_nc'] ?? [])['puede_abrir_abm']) && $clienteIdAjuste > 0;
            $urlEditarCliente = $puedeAbrirCliente
                ? route('editar_cliente', ['id' => $clienteIdAjuste]).'?origen=modal_consulta&vista=consulta'
                : '';
        @endphp
        @if ($exigeEmiteNc && ! $clienteEmiteNc)
            <div class="alert alert-warning d-flex align-items-center justify-content-between flex-wrap mb-3" id="ajuste-aviso-emite-nc">
                <div class="mb-2 mb-md-0 pr-2">
                    <strong>Este cliente no tiene «Emite NC».</strong>
                    Habilitalo en la ficha, guardá, cerrá la solapa y volvé a emitir.
                </div>
                @if ($urlEditarCliente !== '')
                    <a href="{{ $urlEditarCliente }}"
                       class="btn btn-info btn-sm"
                       target="_blank"
                       rel="noopener noreferrer"
                       id="ajuste-abrir-cliente-emite-nc">
                        <i class="fa fa-edit"></i> Abrir ficha del cliente
                    </a>
                @endif
            </div>
        @endif

        <div class="row mb-3">
            <div class="col-md-6">
                <dl class="row mb-0">
                    <dt class="col-sm-4">Factura</dt>
                    <dd class="col-sm-8">{{ $venta['codigo'] ?? '' }}</dd>
                    <dt class="col-sm-4">Cliente</dt>
                    <dd class="col-sm-8">
                        {{ $venta['cliente'] ?? '' }}
                        @if ($urlEditarCliente !== '')
                            <a href="{{ $urlEditarCliente }}"
                               class="btn btn-outline-info btn-xs ml-1"
                               target="_blank"
                               rel="noopener noreferrer"
                               title="Abrir ficha del cliente">
                                <i class="fa fa-external-link-alt"></i>
                            </a>
                        @endif
                    </dd>
                    <dt class="col-sm-4">Empresa</dt>
                    <dd class="col-sm-8">{{ $venta['empresa'] ?? '' }}</dd>
                    <dt class="col-sm-4">Punto de venta</dt>
                    <dd class="col-sm-8">
                        @php
                            $pvCodigo = trim((string) ($venta['puntoventa_codigo'] ?? ''));
                            $pvNombre = trim((string) ($venta['puntoventa_nombre'] ?? ''));
                        @endphp
                        @if ($pvCodigo !== '' || $pvNombre !== '')
                            {{ $pvCodigo }}
                            @if ($pvCodigo !== '' && $pvNombre !== '')
                                —
                            @endif
                            {{ $pvNombre }}
                        @else
                            —
                        @endif
                    </dd>
                </dl>
            </div>
            <div class="col-md-6">
                <dl class="row mb-0">
                    <dt class="col-sm-4">Fecha factura</dt>
                    <dd class="col-sm-8">{{ $venta['fecha'] ?? '' }}</dd>
                    <dt class="col-sm-4">Total factura</dt>
                    <dd class="col-sm-8">{{ number_format((float) ($venta['total'] ?? 0), 2, ',', '.') }}</dd>
                    <dt class="col-sm-4">Opciones</dt>
                    <dd class="col-sm-8">
                        {{ count($tiposNc) }} tipo(s) NC · {{ count($tiposNd) }} tipo(s) ND
                        compatibles con esta factura
                    </dd>
                </dl>
            </div>
        </div>

        <div class="alert alert-info d-flex align-items-center justify-content-between flex-wrap mb-3 py-2 px-3" id="ajuste-resumen-comprobante">
            <div class="mb-1 mb-md-0">
                <span class="text-muted">Comprobante a generar:</span>
                <strong id="ajuste-tipo-label" class="ml-1">—</strong>
            </div>
            <div class="h5 mb-0">
                Total
                <strong id="ajuste-total-cabecera" class="ml-1">$ 0,00</strong>
            </div>
        </div>

        <form id="form-ajuste-percepcion" method="POST" action="{{ route('emitir_ajuste_percepcion_factura', ['id' => $ventaId]) }}" data-enter-campos="1">
            @csrf
            <div class="form-group row">
                <label class="col-lg-2 control-label text-right pr-2 requerido">Acción</label>
                <div class="col-lg-4">
                    <select name="accion" id="ajuste_accion" class="form-control" required>
                        <option value="devolver" {{ $accionOld === 'devolver' ? 'selected' : '' }}>Devolver (nota de crédito)</option>
                        <option value="cobrar" {{ $accionOld === 'cobrar' ? 'selected' : '' }}>Cobrar (nota de débito)</option>
                    </select>
                </div>
                <label class="col-lg-2 control-label text-right pr-2 requerido">Fecha</label>
                <div class="col-lg-3">
                    <input type="date" name="fechafactura" id="ajuste_fecha" class="form-control"
                           value="{{ old('fechafactura', $datos['fecha'] ?? date('Y-m-d')) }}" required>
                </div>
            </div>
            <div class="form-group row">
                <label class="col-lg-2 control-label text-right pr-2 requerido">Tipo comprobante</label>
                <div class="col-lg-4">
                    <select name="tipotransaccion_id" id="ajuste_tipotransaccion_id" class="form-control" required
                            data-selected="{{ $tipoIdOld > 0 ? $tipoIdOld : '' }}">
                        {{-- Opciones vía JS según acción (NC / ND compatibles con la FAC). --}}
                    </select>
                    <small class="form-text text-muted">
                        Solo tipos con el mismo código AFIP que corresponde a esta factura.
                    </small>
                </div>
                <label class="col-lg-2 control-label text-right pr-2">Leyenda</label>
                <div class="col-lg-3">
                    <input type="text" name="leyenda" class="form-control" maxlength="200"
                           value="{{ old('leyenda') }}"
                           placeholder="Opcional. Se antepone la referencia a la factura.">
                </div>
            </div>

            <div class="table-responsive">
                <table class="table table-sm table-bordered mb-2" id="tabla-ajuste-percepcion">
                    <thead style="background:#85C1E9;color:#17202A;">
                        <tr>
                            <th style="width:3rem;"></th>
                            <th>Concepto</th>
                            <th class="text-right">Tasa</th>
                            <th class="text-right">Base</th>
                            <th class="text-right">Origen</th>
                            <th class="text-right">Disponible</th>
                            <th class="text-right" style="width:8rem;">Importe</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($filas as $i => $fila)
                            @php
                                $bloqueada = ! empty($fila['bloqueada']);
                                $disponible = round((float) ($fila['importe_disponible'] ?? 0), 2);
                                $devuelto = round((float) ($fila['importe_devuelto'] ?? 0), 2);
                                $origenImp = round((float) ($fila['importe_origen'] ?? 0), 2);
                                $importeDevolver = $disponible >= 0.01 ? $disponible : 0.0;
                                $importeCobrar = $devuelto >= 0.01 ? $devuelto : $origenImp;
                            @endphp
                            <tr class="{{ $bloqueada ? 'table-secondary' : '' }}"
                                data-clave="{{ $fila['clave'] ?? '' }}"
                                data-tipo="{{ $fila['tipo'] ?? '' }}"
                                data-bloqueada="{{ $bloqueada ? '1' : '0' }}"
                                data-disponible="{{ $disponible }}"
                                data-devuelto="{{ $devuelto }}"
                                data-origen="{{ $origenImp }}">
                                <td class="text-center">
                                    {{-- Arranca destildado: hay que marcar solo lo que se quiere emitir. --}}
                                    <input type="checkbox"
                                           class="ajuste-fila-check"
                                           data-idx="{{ $i }}"
                                           {{ $bloqueada ? 'disabled' : '' }}>
                                </td>
                                <td>
                                    {{ $fila['concepto'] ?? '' }}
                                    @if ($bloqueada)
                                        <br><small class="text-danger">{{ $fila['motivo_bloqueo'] ?? '' }}</small>
                                    @elseif ($disponible < 0.01 && $devuelto >= 0.01)
                                        <br><small class="text-muted">Ya devuelta (podés cobrarla con ND).</small>
                                    @endif
                                    <input type="hidden" class="ajuste-concepto" value="{{ $fila['concepto'] ?? '' }}">
                                    <input type="hidden" class="ajuste-tasa" value="{{ $fila['tasa'] ?? 0 }}">
                                    <input type="hidden" class="ajuste-base" value="{{ $fila['baseimponible'] ?? 0 }}">
                                    <input type="hidden" class="ajuste-impuesto-id" value="{{ $fila['impuesto_id'] ?? '' }}">
                                    <input type="hidden" class="ajuste-provincia-id" value="{{ $fila['provincia_id'] ?? '' }}">
                                    <input type="hidden" class="ajuste-jurisdiccion" value="{{ $fila['jurisdiccion'] ?? '' }}">
                                    <input type="hidden" class="ajuste-tipo" value="{{ $fila['tipo'] ?? '' }}">
                                    <input type="hidden" class="ajuste-disponible" value="{{ $disponible }}">
                                    <input type="hidden" class="ajuste-devuelto" value="{{ $devuelto }}">
                                    <input type="hidden" class="ajuste-importe-devolver" value="{{ number_format($importeDevolver, 2, '.', '') }}">
                                    <input type="hidden" class="ajuste-importe-cobrar" value="{{ number_format($importeCobrar, 2, '.', '') }}">
                                </td>
                                <td class="text-right">{{ number_format((float) ($fila['tasa'] ?? 0), 2, ',', '.') }}</td>
                                <td class="text-right">{{ number_format((float) ($fila['baseimponible'] ?? 0), 2, ',', '.') }}</td>
                                <td class="text-right">{{ number_format($origenImp, 2, ',', '.') }}</td>
                                <td class="text-right">{{ number_format($disponible, 2, ',', '.') }}</td>
                                <td>
                                    <input type="number"
                                           step="0.01"
                                           min="0.01"
                                           class="form-control form-control-sm text-right ajuste-importe"
                                           value="{{ number_format($importeDevolver > 0 ? $importeDevolver : $importeCobrar, 2, '.', '') }}"
                                           {{ $bloqueada ? 'disabled' : '' }}>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="text-center text-muted">
                                    Esta factura no tiene percepciones de IVA ni IIBB disponibles para devolver.
                                    Podés usar <strong>Cobrar</strong> y agregar filas abajo.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div id="ajuste-cobrar-extra" class="mb-3" hidden>
                <p class="mb-2"><strong>Agregar percepción a cobrar</strong> (además o en lugar de las de la factura)</p>
                <div class="form-row align-items-end">
                    <div class="form-group col-md-4">
                        <label class="control-label">Concepto</label>
                        <input type="text" id="ajuste_nuevo_concepto" class="form-control" placeholder="Percepcion IVA 3% / Perc. …">
                    </div>
                    <div class="form-group col-md-2">
                        <label class="control-label">Tasa</label>
                        <input type="number" step="0.01" id="ajuste_nuevo_tasa" class="form-control" value="3">
                    </div>
                    <div class="form-group col-md-2">
                        <label class="control-label">Base</label>
                        <input type="number" step="0.01" id="ajuste_nuevo_base" class="form-control" value="0">
                    </div>
                    <div class="form-group col-md-2">
                        <label class="control-label">Importe</label>
                        <input type="number" step="0.01" id="ajuste_nuevo_importe" class="form-control" value="0">
                    </div>
                    <div class="form-group col-md-2">
                        <button type="button" class="btn btn-outline-primary btn-sm" id="ajuste_agregar_fila">
                            <i class="fa fa-plus"></i> Agregar
                        </button>
                    </div>
                </div>
                <small class="text-muted">
                    Para cobrar una percepción faltante de IIBB, marcá la fila de la factura (si existe) o pedí alta con provincia/jurisdicción.
                    El alta libre de esta caja está pensada para <strong>Percepcion IVA</strong> (ej. Percepcion IVA 3%).
                </small>
            </div>

            <div id="ajuste-filas-hidden"></div>

            <div class="border rounded p-3 bg-light d-flex align-items-center justify-content-between flex-wrap mt-2">
                <div>
                    <div class="text-muted small mb-1">Total del comprobante a emitir</div>
                    <div class="h4 mb-0">
                        $<span id="ajuste-total">0,00</span>
                    </div>
                    <small class="text-muted" id="ajuste-total-ayuda">Suma de las percepciones marcadas.</small>
                </div>
                <button type="submit" class="btn btn-primary btn-lg mt-2 mt-md-0" id="ajuste-submit">
                    <i class="fa fa-save"></i> Emitir comprobante
                </button>
            </div>
        </form>
    </div>
</div>

@include('includes.proceso_overlay_aviso', [
    'overlayId' => 'ajuste-percepcion-overlay',
    'tituloId' => 'ajuste-percepcion-titulo',
    'subtituloId' => 'ajuste-percepcion-subtitulo',
    'titulo' => 'Emitiendo ajuste de percepción…',
    'subtitulo' => 'Solicitando CAE. No cierre la página.',
])
@include('includes.ventas.modal_aviso_cliente_emite_nc')
@endsection
