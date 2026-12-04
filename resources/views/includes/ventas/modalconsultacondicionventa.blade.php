@once('anita-modal-consulta-condicionventa')
<div class="modal fade" id="consultacondicionventaModal" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-lg" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Condiciones de venta</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <div class="form-group row">
                    <label for="consultacondicionventa" class="col-sm-2 col-form-label">Buscar</label>
                    <div class="col-sm-10">
                        <input type="text" class="form-control" id="consultacondicionventa" autocomplete="off"
                               placeholder="Código o nombre…">
                    </div>
                </div>
                <table class="table table-striped table-bordered table-hover table-sm">
                    <thead style="background:#85C1E9;color:#17202A;">
                        <tr>
                            <th class="d-none">ID</th>
                            <th>Código</th>
                            <th>Nombre</th>
                            <th>Abre cobranza</th>
                            <th>Acciones</th>
                        </tr>
                    </thead>
                    <tbody id="datoscondicionventa"></tbody>
                </table>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">Cierra</button>
                <button type="button" class="btn btn-primary" id="aceptaconsultacondicionventaModal">Acepta</button>
            </div>
        </div>
    </div>
</div>
@endonce
