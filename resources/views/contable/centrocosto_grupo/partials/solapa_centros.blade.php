@php
    $soloConsultaCentros = ! empty($soloConsulta);
    $centrosForm = [];
    $oldIds = old('centrocosto_ids');
    if (is_array($oldIds)) {
        foreach ($oldIds as $i => $idOld) {
            $centrosForm[] = [
                'id' => (int) $idOld,
                'codigo' => (string) old('centrocosto_codigos.'.$i, ''),
                'nombre' => (string) old('centrocosto_nombres.'.$i, ''),
            ];
        }
    } else {
        $centrosForm = $centrosAsignados ?? [];
    }
    $puedeAbrirAbmCc = can('editar-centro-costo', false) || can('listar-centro-costo', false);
@endphp
<input type="hidden" name="centrocosto_ids_sync" value="1">
<div class="card card-outline card-info mb-0">
    <div class="card-header py-2">
        <h3 class="card-title">Centros de costo del grupo</h3>
    </div>
    <div class="card-body p-2">
        <p class="text-muted small mb-2">
            Un centro pertenece a un solo grupo. Si ya estaba en otro, al guardar pasa a este.
            Tambi&eacute;n se puede asignar desde el ABM de centros de costo.
        </p>
        <div class="table-responsive">
            <table class="table table-sm table-bordered mb-2" id="tabla-centros-grupo">
                <thead style="background:#85C1E9;color:#17202A;">
                    <tr>
                        <th style="width:8rem;">C&oacute;digo</th>
                        <th>Nombre</th>
                        <th class="width80" data-orderable="false">Acciones</th>
                    </tr>
                </thead>
                <tbody id="tbody-centros-grupo">
                    @foreach ($centrosForm as $centro)
                        @php
                            $ccId = (int) ($centro['id'] ?? 0);
                            $ccCodigo = (string) ($centro['codigo'] ?? '');
                            $ccNombre = (string) ($centro['nombre'] ?? '');
                            $urlCc = ($ccId > 0 && $puedeAbrirAbmCc)
                                ? route('editar_centrocosto', ['id' => $ccId, 'origen' => 'modal_consulta', 'vista' => 'consulta'])
                                : '';
                        @endphp
                        <tr class="fila-centro-grupo tm-centrocosto-campo">
                            <td>
                                <input type="hidden" name="centrocosto_ids[]" class="centrocosto_id" value="{{ $ccId }}">
                                <input type="hidden" name="centrocosto_codigos[]" class="centrocosto_codigo_keep" value="{{ $ccCodigo }}">
                                <input type="hidden" name="centrocosto_nombres[]" class="centrocosto_nombre_keep" value="{{ $ccNombre }}">
                                @if ($soloConsultaCentros)
                                    {{ $ccCodigo }}
                                @else
                                    <div class="d-flex flex-nowrap align-items-center" style="gap:4px;">
                                        <button type="button" title="Consulta centros de costo (F1)" class="btn-accion-tabla consultacentrocosto flex-shrink-0">
                                            <i class="fa fa-search text-primary"></i>
                                        </button>
                                        <input type="text" class="form-control form-control-sm codigocentrocosto" value="{{ $ccCodigo }}"
                                               placeholder="C&oacute;d." autocomplete="off" style="width:5.5rem;">
                                    </div>
                                @endif
                            </td>
                            <td>
                                <input type="text" class="form-control form-control-sm descripcioncentrocosto" value="{{ $ccNombre }}" readonly>
                            </td>
                            <td class="text-nowrap">
                                @if ($urlCc !== '')
                                    <a href="{{ $urlCc }}" class="btn-accion-tabla tooltipsC" title="Consultar centro de costo" target="_blank" rel="noopener">
                                        <i class="fa fa-edit"></i>
                                    </a>
                                @endif
                                @if (! $soloConsultaCentros)
                                    <button type="button" class="btn-accion-tabla quitar-centro-grupo tooltipsC" title="Quitar del grupo">
                                        <i class="fa fa-times-circle text-danger"></i>
                                    </button>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @if (! $soloConsultaCentros)
            <button type="button" class="btn btn-outline-primary btn-sm" id="btn-agregar-centro-grupo">
                + Agrega centro
            </button>
        @endif
        @if ($centrosForm === [])
            <p class="text-muted mb-0 mt-2" id="centros-grupo-vacio">No hay centros asignados.</p>
        @else
            <p class="text-muted mb-0 mt-2 d-none" id="centros-grupo-vacio">No hay centros asignados.</p>
        @endif
    </div>
</div>
<template id="template-centro-grupo">
    <tr class="fila-centro-grupo tm-centrocosto-campo">
        <td>
            <input type="hidden" name="centrocosto_ids[]" class="centrocosto_id" value="">
            <input type="hidden" name="centrocosto_codigos[]" class="centrocosto_codigo_keep" value="">
            <input type="hidden" name="centrocosto_nombres[]" class="centrocosto_nombre_keep" value="">
            <div class="d-flex flex-nowrap align-items-center" style="gap:4px;">
                <button type="button" title="Consulta centros de costo (F1)" class="btn-accion-tabla consultacentrocosto flex-shrink-0">
                    <i class="fa fa-search text-primary"></i>
                </button>
                <input type="text" class="form-control form-control-sm codigocentrocosto" value=""
                       placeholder="C&oacute;d." autocomplete="off" style="width:5.5rem;">
            </div>
        </td>
        <td>
            <input type="text" class="form-control form-control-sm descripcioncentrocosto" value="" readonly>
        </td>
        <td class="text-nowrap">
            <a href="#" class="btn-accion-tabla btn-link-editar-centrocosto d-none" title="Consultar centro de costo" target="_blank" rel="noopener">
                <i class="fa fa-edit"></i>
            </a>
            <button type="button" class="btn-accion-tabla quitar-centro-grupo tooltipsC" title="Quitar del grupo">
                <i class="fa fa-times-circle text-danger"></i>
            </button>
        </td>
    </tr>
</template>
