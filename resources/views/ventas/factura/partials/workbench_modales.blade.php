{{-- Diseñador de columnas (sin QBE / vistas nombradas). --}}
@php
    use App\Support\Listado\ListadoGrillaConfigSupport;
    $layout = $grillaLayout ?? [];
    $catalogo = $catalogoColumnas ?? \App\Support\Ventas\FacturaListadoColumnas::catalogoActivo();
    $rutaGuardarColumnas = $rutaGuardarColumnas ?? 'guardar_columnas_listado_factura';
    $filtrosHidden = $filtrosQuery ?? [];
@endphp

<div class="modal fade lw-modal" id="modal-lw-grilla" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-dialog-scrollable modal-lg" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">
                    <i class="fa fa-th"></i> Diseñar vista
                    <span class="badge badge-light border ml-1">Vista estándar</span>
                </h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Cerrar"><span aria-hidden="true">&times;</span></button>
            </div>
            <form method="post" action="{{ route($rutaGuardarColumnas) }}" id="form-lw-grilla-aplicar">
                @csrf
                @foreach ($filtrosHidden as $hk => $hv)
                    @if ($hk === 'columnas')
                        @continue
                    @endif
                    @include('includes.listado.hidden_nested', [
                        'prefix' => '',
                        'data' => [$hk => $hv],
                    ])
                @endforeach
                <div class="modal-body p-0">
                    <div class="px-3 pt-2 pb-1 small text-muted">
                        Título editable, visible, ancho preferido (px) y alineación.
                        En pantalla los anchos se ajustan al ancho útil (máx. ~{{ ListadoGrillaConfigSupport::ANCHO_PRESUPUESTO_PANTALLA }}&nbsp;px).
                        Flechas reordenan; también podés arrastrar desde el encabezado de la grilla.
                    </div>
                    <div class="table-responsive lw-grilla-config-scroll">
                        <table class="table table-sm table-bordered mb-0 lw-grilla-config-table" id="lw-grilla-config-table">
                            <thead style="background:#85C1E9;color:#17202A;position:sticky;top:0;z-index:1;">
                                <tr>
                                    <th style="width:40px;">#</th>
                                    <th>Campo</th>
                                    <th style="min-width:160px;">Título</th>
                                    <th style="width:70px;" class="text-center">Ver</th>
                                    <th style="width:90px;">Ancho</th>
                                    <th style="width:120px;">Alinea</th>
                                    <th style="width:80px;" class="text-center">Orden</th>
                                </tr>
                            </thead>
                            <tbody id="lw-grilla-config-tbody">
                                @foreach ($layout as $i => $fila)
                                    @php
                                        $key = $fila['key'];
                                        $meta = $catalogo[$key] ?? ['label' => $key];
                                    @endphp
                                    <tr data-key="{{ $key }}" class="lw-grilla-fila">
                                        <td class="text-muted lw-grilla-orden-num">{{ $i + 1 }}</td>
                                        <td>
                                            <code class="small">{{ $key }}</code>
                                            <div class="text-muted" style="font-size:0.7rem;">{{ $meta['label'] ?? '' }}</div>
                                            <input type="hidden" name="grilla[{{ $i }}][key]" value="{{ $key }}" class="lw-grilla-key">
                                            <input type="hidden" name="grilla[{{ $i }}][orden]" value="{{ $i }}" class="lw-grilla-orden">
                                        </td>
                                        <td>
                                            <input type="text" name="grilla[{{ $i }}][titulo]" class="form-control form-control-sm"
                                                   value="{{ $fila['titulo'] }}" maxlength="120">
                                        </td>
                                        <td class="text-center align-middle">
                                            <input type="hidden" name="grilla[{{ $i }}][visible]" value="0">
                                            <input type="checkbox" name="grilla[{{ $i }}][visible]" value="1"
                                                   @if (! empty($fila['visible'])) checked @endif>
                                        </td>
                                        <td>
                                            <input type="number" name="grilla[{{ $i }}][ancho]" class="form-control form-control-sm"
                                                   value="{{ $fila['ancho'] }}" min="40" max="600" step="1">
                                        </td>
                                        <td>
                                            <select name="grilla[{{ $i }}][alinea]" class="form-control form-control-sm">
                                                <option value="izquierda" @if ($fila['alinea'] === 'izquierda') selected @endif>Izquierda</option>
                                                <option value="centro" @if ($fila['alinea'] === 'centro') selected @endif>Centro</option>
                                                <option value="derecha" @if ($fila['alinea'] === 'derecha') selected @endif>Derecha</option>
                                            </select>
                                        </td>
                                        <td class="text-center text-nowrap">
                                            <div class="lw-grilla-orden-btns">
                                                <button type="button" class="btn btn-sm btn-outline-primary lw-grilla-up" title="Subir columna">
                                                    <i class="fa fa-chevron-up"></i>
                                                </button>
                                                <button type="button" class="btn btn-sm btn-outline-primary lw-grilla-down" title="Bajar columna">
                                                    <i class="fa fa-chevron-down"></i>
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <div class="px-3 py-2 small text-muted border-top">
                        Total de campos: {{ count($layout) }}
                        · Visibles: {{ collect($layout)->where('visible', true)->count() }}
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-dismiss="modal">Cerrar</button>
                    <button type="submit" class="btn btn-primary">
                        <i class="fa fa-check"></i> Aplicar grilla
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
