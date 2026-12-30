@php
    use App\Services\Contable\LibroIvaDigital\LibroIvaDigitalBorradorService as BorradorLid;
    use App\Support\Contable\LibroIvaDigital\LibroIvaDigitalBorradorAlertasSupport as AlertasLid;
    use App\Support\Contable\LibroIvaDigital\LibroIvaDigitalIvaSimpleSupport as IvaSimpleLid;

    $estadoLid = (string) ($b['estado'] ?? BorradorLid::ESTADO_BORRADOR);
    $enBorrador = $estadoLid === BorradorLid::ESTADO_BORRADOR;
    $puedeOperar = can('exportar-libro-iva-digital', false);
    $pendientesLid = AlertasLid::pendientes($b['alertas'] ?? []);
    $erroresLid = AlertasLid::errores($b['alertas'] ?? []);
    $pideConfirmarLid = $enBorrador && $erroresLid > 0;
    $textoConfirmarLid = $erroresLid === 1
        ? 'Queda 1 error sin corregir en el bloque A. ARCA puede rechazar ese comprobante. ¿Descargar igual?'
        : "Quedan {$erroresLid} errores sin corregir en el bloque A. ARCA puede rechazar esos comprobantes. ¿Descargar igual?";
    $fmt = static fn ($v, int $dec = 2): string => number_format((float) $v, $dec, ',', '.');
    $baseLid = [
        'empresa_id' => $filtros['empresa_id'],
        'anio' => $filtros['anio'],
        'mes' => $filtros['mes'],
        'por_fecha_jornada' => (int) ($filtros['por_fecha_jornada'] ?? 0),
        'completar_compras_anita' => (int) ($filtros['completar_compras_anita'] ?? 1),
        'completar_fsl_anita' => (int) ($filtros['completar_fsl_anita'] ?? 1),
        'compras_fecha_iva' => (int) ($filtros['compras_fecha_iva'] ?? 0),
    ];
    $etiquetaEstado = ['borrador' => 'Borrador', 'confirmado' => 'Confirmado', 'presentado' => 'Presentado'][$estadoLid] ?? $estadoLid;
    $colorEstado = ['borrador' => 'secondary', 'confirmado' => 'primary', 'presentado' => 'success'][$estadoLid] ?? 'secondary';
    $alicuotasLid = [3 => '0%', 4 => '10,5%', 5 => '21%', 6 => '27%', 8 => '5%', 9 => '2,5%'];
@endphp

<div id="panel-borrador-lid">
    {{-- Cabecera fija --}}
    <div class="d-flex flex-wrap align-items-center justify-content-between border rounded p-2 mb-3 bg-light sticky-top" style="top: 0; z-index: 5;">
        <div class="mb-1">
            <strong>{{ $b['codigo_corto'] }}</strong> — período <strong>{{ sprintf('%02d/%04d', $b['periodo']['mes'], $b['periodo']['anio']) }}</strong>
            <span class="badge badge-{{ $colorEstado }} ml-1">{{ $etiquetaEstado }}</span>
            @if (! empty($b['borrador']['transaccion_arca']))
                <span class="small text-muted ml-1">Transacción ARCA {{ $b['borrador']['transaccion_arca'] }} ({{ $b['borrador']['fecha_presentacion_arca'] }})</span>
            @endif
        </div>
        <div class="mb-1">
            <a href="{{ route('libro_iva_digital', $baseLid + ['mostrado' => 1, 'tab' => 'borrador']) }}" class="btn btn-outline-secondary btn-sm" @disabled(! $enBorrador)>
                <i class="fa fa-sync"></i> Recalcular
            </a>
            @if ($puedeOperar)
                <button type="submit" form="form-lid-datos-mes" class="btn btn-outline-primary btn-sm" @disabled(! $enBorrador)>
                    <i class="fa fa-save"></i> Guardar
                </button>
                <form method="post" action="{{ route('libro_iva_borrador_confirmar') }}" class="d-inline"
                      onsubmit="return confirm('¿Confirmar el período? Se guardan los cálculos y los archivos.');">
                    @csrf
                    @foreach ($baseLid as $k => $v) <input type="hidden" name="{{ $k }}" value="{{ $v }}"> @endforeach
                    <button type="submit" class="btn btn-primary btn-sm" @disabled(! $enBorrador || $pendientesLid > 0)
                            title="{{ $pendientesLid > 0 ? 'Hay '.$pendientesLid.' error(es) o alerta(s) sin aprobar' : '' }}">
                        <i class="fa fa-check"></i> Confirmar
                    </button>
                </form>
                @if ($pideConfirmarLid)
                    <a href="{{ route('libro_iva_borrador_zip', $baseLid + ['errores_confirmados' => $erroresLid]) }}" class="btn btn-warning btn-sm"
                       data-confirmar="{{ $textoConfirmarLid }}" onclick="return confirm(this.dataset.confirmar);">
                        <i class="fa fa-file-archive"></i> Descargar ZIP (prueba, {{ $erroresLid }} con error)
                    </a>
                @else
                <a href="{{ route('libro_iva_borrador_zip', $baseLid) }}" class="btn btn-success btn-sm">
                    <i class="fa fa-file-archive"></i> Descargar ZIP{{ $enBorrador ? ' (prueba)' : '' }}
                </a>
                @endif
                <button type="button" class="btn btn-warning btn-sm" data-toggle="collapse" data-target="#lid-form-presentado" @disabled($estadoLid !== BorradorLid::ESTADO_CONFIRMADO)>
                    <i class="fa fa-flag-checkered"></i> Marcar como presentado
                </button>
                @if (! $enBorrador)
                    <button type="button" class="btn btn-outline-danger btn-sm" data-toggle="collapse" data-target="#lid-form-reabrir">
                        <i class="fa fa-unlock"></i> Reabrir
                    </button>
                @endif
            @endif
        </div>
    </div>

    @if ($puedeOperar)
        <div class="collapse mb-3" id="lid-form-presentado">
            <form method="post" action="{{ route('libro_iva_borrador_presentado') }}" class="form-inline border rounded p-2">
                @csrf
                @foreach ($baseLid as $k => $v) <input type="hidden" name="{{ $k }}" value="{{ $v }}"> @endforeach
                <label class="mr-2 small" for="lid-fecha-arca">Fecha de presentación</label>
                <input type="date" name="fecha_presentacion_arca" id="lid-fecha-arca" class="form-control form-control-sm mr-2" required value="{{ date('Y-m-d') }}">
                <label class="mr-2 small" for="lid-transaccion-arca">N.º de transacción ARCA</label>
                <input type="text" name="transaccion_arca" id="lid-transaccion-arca" class="form-control form-control-sm mr-2" required maxlength="40">
                <button type="submit" class="btn btn-warning btn-sm">Guardar presentación</button>
            </form>
        </div>
        <div class="collapse mb-3" id="lid-form-reabrir">
            <form method="post" action="{{ route('libro_iva_borrador_reabrir') }}" class="form-inline border rounded p-2">
                @csrf
                @foreach ($baseLid as $k => $v) <input type="hidden" name="{{ $k }}" value="{{ $v }}"> @endforeach
                <label class="mr-2 small" for="lid-motivo-reabrir">Motivo</label>
                <input type="text" name="motivo" id="lid-motivo-reabrir" class="form-control form-control-sm mr-2" style="min-width: 22rem;" required minlength="5" maxlength="500">
                <button type="submit" class="btn btn-outline-danger btn-sm">Reabrir en Borrador</button>
                @if ($estadoLid === BorradorLid::ESTADO_PRESENTADO)
                    <small class="text-danger ml-2">El período ya fue presentado en ARCA.</small>
                @endif
            </form>
        </div>
    @endif

    {{-- Orden de carga en ARCA --}}
    <div class="card card-outline card-secondary mb-3">
        <div class="card-header py-2"><h4 class="card-title mb-0" style="font-size: 1rem;">Orden de carga en ARCA</h4></div>
        <div class="card-body py-2 small">
            <ol class="mb-0 pl-3">
                <li>Datos iniciales: con movimientos y prorrateo global.</li>
                <li>Libro Ventas: carpeta <code>1_VENTAS</code>.</li>
                <li>Libro Compras: carpeta <code>2_COMPRAS</code>.</li>
                <li>Libro Compras, CF Computable Global: copiar los cuatro importes del bloque D.</li>
                <li>Débito fiscal por otros conceptos: copiar neto y débito del bloque D.</li>
                <li>Apertura de débito y crédito: los cuatro CSV de <code>3_IVA_SIMPLE</code>.</li>
                <li>Vista previa: comparar con el bloque E.</li>
                <li>Percepciones: carpeta <code>4_PERCEPCIONES</code>.</li>
                <li>Presentar y volver al ERP a marcarlo como presentado.</li>
            </ol>
        </div>
    </div>

    {{-- A. Errores y alertas --}}
    <div class="card card-outline {{ $pendientesLid > 0 ? 'card-danger' : 'card-success' }} mb-3">
        <div class="card-header py-2">
            <h4 class="card-title mb-0" style="font-size: 1rem;">
                A. Errores y alertas
                <span class="badge badge-{{ $pendientesLid > 0 ? 'danger' : 'success' }} ml-1">{{ $pendientesLid }} pendiente(s)</span>
            </h4>
        </div>
        <div class="card-body py-2">
            @if (($b['alertas'] ?? []) === [])
                <p class="text-success small mb-0">Sin errores ni alertas.</p>
            @else
                <form method="post" action="{{ route('libro_iva_borrador_aprobar_alerta') }}" id="form-lid-alertas">
                    @csrf
                    @foreach ($baseLid as $k => $v) <input type="hidden" name="{{ $k }}" value="{{ $v }}"> @endforeach
                    <div class="table-responsive" style="max-height: 28rem;">
                        <table class="table table-bordered table-sm mb-2 small">
                            <thead class="thead-light">
                                <tr>
                                    <th></th>
                                    <th>Tipo</th>
                                    <th>Código</th>
                                    <th>Comprobante</th>
                                    <th>Proveedor</th>
                                    <th class="text-right">Importe</th>
                                    <th>Qué corregir</th>
                                    <th></th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($b['alertas'] as $alerta)
                                    @php $esError = $alerta['tipo'] === AlertasLid::ERROR; @endphp
                                    <tr class="{{ $esError ? 'table-danger' : ($alerta['aprobada'] ? 'table-success' : 'table-warning') }}">
                                        <td class="text-center">
                                            @if (! $esError && ! $alerta['aprobada'] && $enBorrador && $puedeOperar)
                                                <input type="checkbox" name="claves[]" value="{{ $alerta['clave'] }}" aria-label="Aprobar alerta">
                                            @endif
                                        </td>
                                        <td>{{ $alerta['tipo'] }}</td>
                                        <td><code>{{ $alerta['codigo'] }}</code></td>
                                        <td><code>{{ $alerta['referencia'] }}</code></td>
                                        <td>{{ $alerta['proveedor'] ?? '' }}</td>
                                        <td class="text-right">{{ $alerta['importe'] !== null ? $fmt($alerta['importe']) : '' }}</td>
                                        <td>
                                            {{ $alerta['mensaje'] }}
                                            @if ($alerta['aprobada'])
                                                <div class="text-success">Aprobada: {{ $alerta['aprobada'] }}</div>
                                            @endif
                                        </td>
                                        <td class="text-nowrap">
                                            @if (($alerta['comprobante_id'] ?? 0) > 0)
                                                <a href="{{ route('editar_comprobante_proveedor', ['id' => $alerta['comprobante_id']]) }}" target="_blank" rel="noopener">Abrir</a>
                                            @endif
                                            @if ($alerta['codigo'] === 'V10' && ($alerta['asiento_id'] ?? 0) > 0 && ! empty($alerta['candidatos']) && $enBorrador && $puedeOperar)
                                                <select name="comprobante_proveedor_id" form="form-lid-vincular-{{ $alerta['asiento_id'] }}" class="form-control form-control-sm d-inline-block w-auto">
                                                    @foreach ($alerta['candidatos'] as $cand)
                                                        <option value="{{ $cand['id'] }}">{{ $cand['texto'] }}</option>
                                                    @endforeach
                                                </select>
                                                <button type="submit" form="form-lid-vincular-{{ $alerta['asiento_id'] }}" class="btn btn-outline-primary btn-sm">Vincular</button>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    @if ($enBorrador && $puedeOperar)
                        <div class="form-inline">
                            <input type="text" name="motivo" class="form-control form-control-sm mr-2" style="min-width: 22rem;"
                                   placeholder="Motivo para aprobar las alertas marcadas" minlength="5" maxlength="500" required>
                            <button type="submit" class="btn btn-outline-success btn-sm">Aprobar alertas marcadas</button>
                        </div>
                        <small class="text-muted">Los errores no se aprueban: hay que corregir el comprobante y recalcular.</small>
                    @endif
                </form>
                @if ($enBorrador && $puedeOperar)
                    @foreach ($b['alertas'] as $alerta)
                        @if ($alerta['codigo'] === 'V10' && ($alerta['asiento_id'] ?? 0) > 0)
                            <form method="post" action="{{ route('libro_iva_borrador_vincular') }}" id="form-lid-vincular-{{ $alerta['asiento_id'] }}" class="d-none">
                                @csrf
                                @foreach ($baseLid as $k => $v) <input type="hidden" name="{{ $k }}" value="{{ $v }}"> @endforeach
                                <input type="hidden" name="asiento_id" value="{{ $alerta['asiento_id'] }}">
                            </form>
                        @endif
                    @endforeach
                @endif
            @endif
        </div>
    </div>

    {{-- B. Datos del mes --}}
    @php
        $datosLid = [
            'pct_prorrateo' => ['% de prorrateo', $b['datos']['pct_prorrateo'], 12, '%'],
            'invitaciones_total' => ['Invitaciones con IVA', $b['datos']['invitaciones_total'], 2, ''],
            'reintegro_invitaciones' => ['Reintegro por invitaciones', $b['datos']['reintegro_invitaciones'], 2, ''],
            'ajustes_sin_comprobante' => ['Ajustes sin comprobante', $b['datos']['ajustes_sin_comprobante'], 2, ''],
        ];
        $pr = $b['prorrateo'];
        $inv = $b['invitaciones'];
    @endphp
    <div class="card card-outline card-primary mb-3">
        <div class="card-header py-2"><h4 class="card-title mb-0" style="font-size: 1rem;">B. Datos del mes</h4></div>
        <div class="card-body py-2">
            <form method="post" action="{{ route('libro_iva_borrador_corregir') }}" id="form-lid-datos-mes">
                @csrf
                @foreach ($baseLid as $k => $v) <input type="hidden" name="{{ $k }}" value="{{ $v }}"> @endforeach
                <table class="table table-bordered table-sm small mb-2">
                    <thead class="thead-light">
                        <tr><th>Dato</th><th class="text-right">Calculado</th><th>Corrección</th><th class="text-right">Valor usado</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($datosLid as $campo => [$etiqueta, $dato, $dec, $sufijo])
                            <tr>
                                <td>{{ $etiqueta }}</td>
                                <td class="text-right">{{ $fmt($dato['calculado'], $dec) }}{{ $sufijo }}</td>
                                <td>
                                    <input type="hidden" name="anteriores[{{ $campo }}]" value="{{ number_format((float) $dato['valor'], $dec, '.', '') }}">
                                    <input type="number" step="any" name="valores[{{ $campo }}]" class="form-control form-control-sm"
                                           value="{{ $dato['corregido'] ? number_format((float) $dato['valor'], $dec, '.', '') : '' }}"
                                           placeholder="Vacío = calculado" @disabled(! $enBorrador || ! $puedeOperar)>
                                </td>
                                <td class="text-right {{ $dato['corregido'] ? 'font-weight-bold text-primary' : '' }}">
                                    {{ $fmt($dato['valor'], $dec) }}{{ $sufijo }}
                                    @if ($dato['corregido']) <span class="badge badge-primary">corregido</span> @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                @if ($enBorrador && $puedeOperar)
                    <input type="text" name="motivo" class="form-control form-control-sm mb-2" placeholder="Motivo de la corrección (obligatorio para guardar)" minlength="5" maxlength="500">
                @endif
            </form>
            <details class="small">
                <summary>Cómo se calcula</summary>
                <div class="mt-2">
                    <strong>% de prorrateo</strong> = ventas gravadas / (ventas gravadas + sala neta + máquinas netas + shows):
                    {{ $fmt($pr['ventas_gravadas']) }} / ({{ $fmt($pr['ventas_gravadas']) }} + {{ $fmt($pr['sala']) }} + {{ $fmt($pr['maquinas']) }} + {{ $fmt($pr['shows']) }}).
                    <br>
                    <strong>Reintegro por invitaciones</strong>: invitaciones netas {{ $fmt($inv['netas']) }}; ventas del bar {{ $fmt($inv['bar_cuentas']) }}
                    + cigarrillos {{ $fmt($inv['cigarrillos']) }} = {{ $fmt($inv['bar']) }};
                    % invitaciones {{ $fmt($inv['pct'], 6) }}%;
                    crédito de gastronomía {{ $fmt($inv['credito_movimientos']) }} + alquileres {{ $fmt($inv['credito_alquileres']) }} = {{ $fmt($inv['credito_gastronomia']) }};
                    reintegro calculado {{ $fmt($inv['reintegro']) }}.
                    @if (! empty($b['saldo_inicial_prorrateo']) && abs((float) ($b['saldo_inicial_prorrateo']['saldo'] ?? 0)) > 0.005)
                        <br>
                        <strong>Saldo inicial 114010-002 / 003</strong>: {{ $fmt($b['saldo_inicial_prorrateo']['saldo']) }}
                        × % prorrateo = ajuste {{ $fmt($b['saldo_inicial_prorrateo']['ajuste']) }} (incluido en Ajustes sin comprobante).
                    @endif
                </div>
            </details>
        </div>
    </div>

    {{-- C. Crédito computable --}}
    <div class="card card-outline card-info mb-3">
        <div class="card-header py-2"><h4 class="card-title mb-0" style="font-size: 1rem;">C. Crédito computable</h4></div>
        <div class="card-body py-2">
            <p class="small text-muted mb-1">Clic en una fila para ver los comprobantes que la componen.</p>
            <div class="table-responsive">
                <table class="table table-bordered table-sm small mb-0">
                    <thead class="thead-light">
                        <tr>
                            <th>Concepto</th><th>Alícuota</th>
                            <th class="text-right">Neto</th><th class="text-right">IVA facturado</th>
                            <th class="text-right">Computable directo</th><th class="text-right">Computable por prorrateo</th>
                            <th class="text-right">Computable total</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($b['credito']['filas'] as $i => $fila)
                            <tr class="lid-fila-credito" data-detalle="lid-credito-detalle-{{ $i }}" style="cursor: pointer;">
                                <td>{{ $fila['concepto'] }} — {{ IvaSimpleLid::etiquetaConceptoCredito((int) $fila['concepto']) }}</td>
                                <td>{{ $alicuotasLid[$fila['alicuota_codigo']] ?? $fila['alicuota_codigo'] }}</td>
                                <td class="text-right">{{ $fmt($fila['neto']) }}</td>
                                <td class="text-right">{{ $fmt($fila['iva']) }}</td>
                                <td class="text-right">{{ $fmt($fila['directo']) }}</td>
                                <td class="text-right">{{ $fmt($fila['prorrateo']) }}</td>
                                <td class="text-right font-weight-bold">{{ $fmt($fila['computable']) }}</td>
                            </tr>
                            <tr id="lid-credito-detalle-{{ $i }}" class="d-none">
                                <td colspan="7" class="p-0">
                                    <div style="max-height: 16rem; overflow: auto;">
                                        <table class="table table-sm mb-0">
                                            @foreach ($fila['comprobantes'] as $cbte)
                                                <tr>
                                                    <td>
                                                        @if ($cbte['comprobante_id'] > 0)
                                                            <a href="{{ route('editar_comprobante_proveedor', ['id' => $cbte['comprobante_id']]) }}" target="_blank" rel="noopener">{{ $cbte['referencia'] }}</a>
                                                        @else
                                                            {{ $cbte['referencia'] }} <span class="text-muted">(Anita)</span>
                                                        @endif
                                                    </td>
                                                    <td class="text-right">{{ $fmt($cbte['neto']) }}</td>
                                                    <td class="text-right">{{ $fmt($cbte['iva']) }}</td>
                                                    <td class="text-right">{{ $fmt($cbte['computable']) }}</td>
                                                </tr>
                                            @endforeach
                                        </table>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                    @php $tc = $b['credito']['totales']; @endphp
                    <tfoot class="font-weight-bold bg-light">
                        <tr>
                            <td colspan="3">Total</td>
                            <td class="text-right">{{ $fmt($tc['iva_facturado']) }}</td>
                            <td class="text-right">{{ $fmt($tc['directo']) }}</td>
                            <td class="text-right">{{ $fmt($tc['prorrateo']) }}</td>
                            <td class="text-right">{{ $fmt($tc['computable']) }}</td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>
    </div>

    <div class="row">
        {{-- D. Importes para copiar en ARCA --}}
        <div class="col-lg-7 mb-3">
            <div class="card card-outline card-secondary h-100">
                <div class="card-header py-2"><h4 class="card-title mb-0" style="font-size: 1rem;">D. Importes para copiar en ARCA</h4></div>
                <div class="card-body py-2">
                    <table class="table table-bordered table-sm small mb-0">
                        <thead class="thead-light"><tr><th>Pantalla de ARCA</th><th>Campo</th><th class="text-right">Importe</th><th></th></tr></thead>
                        <tbody>
                            @foreach ($b['importes'] as $item)
                                <tr>
                                    <td>{{ $item['pantalla'] }}</td>
                                    <td>{{ $item['campo'] }}</td>
                                    <td class="text-right"><code>{{ $item['copiar'] }}</code></td>
                                    <td class="text-center">
                                        <button type="button" class="btn btn-xs btn-outline-secondary btn-copiar-importe-arca" data-valor="{{ $item['copiar'] }}">
                                            <i class="fa fa-copy"></i> Copiar
                                        </button>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        {{-- E. Control del resultado --}}
        @php $ctl = $b['control']; @endphp
        <div class="col-lg-5 mb-3">
            <div class="card card-outline card-secondary h-100">
                <div class="card-header py-2"><h4 class="card-title mb-0" style="font-size: 1rem;">E. Control del resultado</h4></div>
                <div class="card-body py-2">
                    <table class="table table-bordered table-sm small mb-0">
                        <tr>
                            <td>Débito fiscal total
                                <div class="text-muted">ventas {{ $fmt($ctl['debito_ventas']) }} + otros conceptos {{ $fmt($ctl['debito_otros']) }} + restitución CF {{ $fmt($ctl['restituir']) }}</div>
                            </td>
                            <td class="text-right">{{ $fmt($ctl['debito_total']) }}</td>
                        </tr>
                        <tr>
                            <td>Crédito fiscal total
                                <div class="text-muted">computable {{ $fmt($ctl['computable']) }} + restitución DF {{ $fmt($ctl['restitucion_debito']) }}</div>
                            </td>
                            <td class="text-right">{{ $fmt($ctl['credito_total']) }}</td>
                        </tr>
                        <tr class="font-weight-bold"><td>Saldo técnico del mes</td><td class="text-right">{{ $fmt($ctl['saldo_tecnico']) }}</td></tr>
                        <tr><td>Percepciones y retenciones</td><td class="text-right">{{ $fmt($ctl['percepciones']) }}</td></tr>
                    </table>
                </div>
            </div>
        </div>
    </div>

    {{-- F. Descargas --}}
    <div class="card card-outline card-success mb-0">
        <div class="card-header py-2"><h4 class="card-title mb-0" style="font-size: 1rem;">F. Descargas</h4></div>
        <div class="card-body py-2">
            <table class="table table-bordered table-sm small mb-2">
                <thead class="thead-light"><tr><th>Archivo</th><th class="text-right">Registros</th><th class="text-right">Total</th><th></th></tr></thead>
                <tbody>
                    @foreach ($b['archivos'] as $archivo)
                        <tr>
                            <td><code>{{ $archivo['ruta'] }}</code></td>
                            <td class="text-right">{{ number_format($archivo['registros'], 0, ',', '.') }}</td>
                            <td class="text-right">{{ $archivo['total'] !== null ? $fmt($archivo['total']) : '' }}</td>
                            <td class="text-center">
                                @if ($puedeOperar && $pideConfirmarLid)
                                    <a href="{{ route('libro_iva_borrador_archivo', $baseLid + ['ruta' => $archivo['ruta'], 'errores_confirmados' => $erroresLid]) }}" class="btn btn-xs btn-outline-warning"
                                       data-confirmar="{{ $textoConfirmarLid }}" onclick="return confirm(this.dataset.confirmar);">
                                        <i class="fa fa-download"></i>
                                    </a>
                                @elseif ($puedeOperar)
                                    <a href="{{ route('libro_iva_borrador_archivo', $baseLid + ['ruta' => $archivo['ruta']]) }}" class="btn btn-xs btn-outline-success">
                                        <i class="fa fa-download"></i>
                                    </a>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <small class="text-muted">
                En Borrador el ZIP sale como prueba (<code>PRUEBA_IVA_{{ $b['codigo_corto'] }}_{{ $b['periodo']['etiqueta'] }}.zip</code>) y cada descarga recalcula.
                Confirmado, se descargan siempre los archivos guardados al confirmar.
            </small>
        </div>
    </div>
</div>
