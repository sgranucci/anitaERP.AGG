@php
    $puedeGuardar = can('actualizar-recepcion-proveedor', false);
    $puedeEliminar = can('borrar-recepcion-proveedor', false);
@endphp
@if($puedeGuardar || $puedeEliminar || can('listar-recepcion-proveedor', false))
<div class="{{ $claseContenedor ?? 'd-flex flex-wrap align-items-center' }}">
    @include('stock.recepcion_proveedor.partials.boton_imprimir_com_pdf', [
        'recepcionId' => $recepcion->id ?? null,
        'clase' => 'btn btn-outline-danger mr-2 mb-2',
    ])
    @if($puedeGuardar)
    <button type="submit" class="btn btn-primary btn-sm mr-2 mb-1" form="form-recepcion-proveedor">
        <i class="fa fa-save"></i> Guardar
    </button>
    @include('stock.recepcion_proveedor.partials.boton_guardar_confirmar', [
        'claseBoton' => 'btn-success btn-sm mb-1',
    ])
    @endif
    @if($puedeEliminar)
    <button type="submit" class="btn btn-outline-danger btn-sm mb-1" form="form-recepcion-eliminar"
            onclick="return confirm('¿Eliminar este borrador? Esta acción no se puede deshacer.');">
        <i class="fa fa-trash"></i> Eliminar borrador
    </button>
    @endif
</div>
@endif
