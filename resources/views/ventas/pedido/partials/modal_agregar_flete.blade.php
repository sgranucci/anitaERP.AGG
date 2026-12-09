{{-- Modal kilos de flete (El Bierzo). Se abre desde el modal de facturación del pedido. --}}
<div class="modal fade" id="agregarFletePedidoModal" tabindex="-1" role="dialog" aria-labelledby="agregarFletePedidoModalLabel" aria-hidden="true" data-backdrop="static">
    <div class="modal-dialog modal-sm" role="document">
        <div class="modal-content">
            <div class="modal-header py-2">
                <h5 class="modal-title" id="agregarFletePedidoModalLabel">Agregar flete</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Cerrar">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <p class="small text-muted mb-2" id="agregar-flete-pedido-ayuda">
                    Artículo <strong id="agregar-flete-pedido-sku">903</strong>. Se multiplica por el precio de lista del cliente.
                </p>
                <div class="form-group mb-0">
                    <label for="agregar_flete_pedido_kilos" class="control-label text-right d-block">Kilos</label>
                    <input type="number" id="agregar_flete_pedido_kilos" class="form-control"
                           value="" min="0.01" step="0.01" inputmode="decimal"
                           placeholder="Kilos de flete" autocomplete="off">
                    <small id="agregar-flete-pedido-error" class="form-text text-danger d-none"></small>
                </div>
            </div>
            <div class="modal-footer py-2">
                <button type="button" class="btn btn-secondary btn-sm" data-dismiss="modal">Cancelar</button>
                <button type="button" class="btn btn-primary btn-sm" id="aceptaAgregarFletePedido">Agregar</button>
            </div>
        </div>
    </div>
</div>
