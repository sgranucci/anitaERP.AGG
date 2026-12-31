<div class="modal fade" id="confirmacionImputacionModal" tabindex="-1" role="dialog" aria-labelledby="confirmacionImputacionModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-xl" role="document">
        <div class="modal-content">
            <div class="modal-header bg-warning">
                <h5 class="modal-title" id="confirmacionImputacionModalLabel">Confirmar cambio del asiento de factura</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Cerrar">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <p class="mb-2">Este asiento viene de una factura. Antes de grabar, revise el cambio:</p>
                <ul id="confirmacion-imputacion-motivos" class="mb-3"></ul>
                <div class="row">
                    <div class="col-md-6">
                        <h6>Antes</h6>
                        <div class="table-responsive">
                            <table class="table table-sm table-bordered mb-0">
                                <thead style="background:#85C1E9;color:#17202A;">
                                    <tr>
                                        <th>Cuenta</th>
                                        <th>CC</th>
                                        <th class="text-right">Debe</th>
                                        <th class="text-right">Haber</th>
                                    </tr>
                                </thead>
                                <tbody id="confirmacion-imputacion-antes"></tbody>
                            </table>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <h6>Después</h6>
                        <div class="table-responsive">
                            <table class="table table-sm table-bordered mb-0">
                                <thead style="background:#85C1E9;color:#17202A;">
                                    <tr>
                                        <th>Cuenta</th>
                                        <th>CC</th>
                                        <th class="text-right">Debe</th>
                                        <th class="text-right">Haber</th>
                                    </tr>
                                </thead>
                                <tbody id="confirmacion-imputacion-despues"></tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary btn-sm" data-dismiss="modal">Cancelar</button>
                <button type="button" class="btn btn-warning btn-sm" id="acepta-confirmacion-imputacion">Confirmar y grabar</button>
            </div>
        </div>
    </div>
</div>
