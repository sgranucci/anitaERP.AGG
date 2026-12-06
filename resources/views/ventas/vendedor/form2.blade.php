<div class="card card-outline card-info mb-0">
    <div class="card-header py-2">
        <h3 class="card-title mb-0">Vendedores asociados</h3>
    </div>
    <div class="card-body">
        <p class="text-muted small mb-2">
            Los asociados suman clientes al filtro del vendedor (permiso «Solo lista clientes del vendedor»). Código + F1 / lupa.
        </p>
        <table class="table table-sm table-bordered mb-2" id="vendedor-asociado-table">
            <thead style="background:#85C1E9;color:#17202A;">
                <tr>
                    <th style="width: 40%;">Vendedor asociado</th>
                    <th style="width: 45%;">Nombre</th>
                    <th style="width: 15%;">Acciones</th>
                </tr>
            </thead>
            <tbody id="tbody-vendedor-asociado-table">
                @if (($data->vendedorasociados ?? null) && count($data->vendedorasociados) > 0)
                    @foreach ($data->vendedorasociados as $vendedorasociado)
                        <tr class="item-vendedor-asociado">
                            <td>
                                <div class="tm-vendedor-campo d-flex align-items-center flex-wrap">
                                    <input type="hidden" name="vendedorasociado[]" class="iivendedorasociado" value="{{ $loop->index + 1 }}" />
                                    <input type="hidden" class="vendedor_id" name="vendedor_ids[]" value="{{ $vendedorasociado->vendedorasociado_id ?? '' }}">
                                    <input type="hidden" class="vendedor_id_previo" name="vendedor_id_previo[]" value="{{ $vendedorasociado->vendedorasociado_id ?? '' }}">
                                    <button type="button" title="Consulta vendedores (F1)" class="btn-accion-tabla consultavendedor tooltipsC flex-shrink-0">
                                        <i class="fa fa-search text-primary"></i>
                                    </button>
                                    <input type="text" class="form-control form-control-sm codigovendedor ml-1" style="max-width: 110px;"
                                        name="codigovendedores[]" value="{{ $vendedorasociado->vendedorasociados->codigo ?? '' }}"
                                        placeholder="Cód." title="Código Anita. F1 consulta.">
                                </div>
                            </td>
                            <td>
                                <input type="text" class="form-control form-control-sm nombrevendedor" name="nombrevendedores[]"
                                    value="{{ $vendedorasociado->vendedorasociados->nombre ?? '' }}" readonly>
                            </td>
                            <td>
                                <button type="button" title="Quitar renglón" class="btn-accion-tabla eliminar_vendedorasociado tooltipsC">
                                    <i class="fa fa-times-circle text-danger"></i>
                                </button>
                            </td>
                        </tr>
                    @endforeach
                @endif
            </tbody>
        </table>
        @include('ventas.vendedor.template2')
        <button type="button" id="agrega_renglon_vendedorasociado" class="btn btn-outline-primary btn-sm">
            + Agrega renglón
        </button>
    </div>
</div>
