{{-- Números internos Anita (cter_nro_interno) para anotar en cheques físicos. --}}
<div class="modal fade" id="modal-cobranza-nros-internos-cheque" tabindex="-1" role="dialog"
     aria-labelledby="modal-cobranza-nros-internos-titulo" aria-hidden="true">
    <div class="modal-dialog modal-lg" role="document">
        <div class="modal-content">
            <div class="modal-header" style="background:#85C1E9;color:#17202A;">
                <h5 class="modal-title" id="modal-cobranza-nros-internos-titulo">
                    <i class="fa fa-money-check"></i> Números internos de cheques
                </h5>
            </div>
            <div class="modal-body">
                <p class="mb-2">
                    Anotá estos <strong>números internos</strong> en los cheques físicos.
                    Son los que asignó el sistema (Anita / ctermae).
                </p>
                <div class="alert alert-success py-2 d-none" id="modal-cobranza-nros-internos-aviso"></div>
                <div class="table-responsive">
                    <table class="table table-sm table-bordered mb-0">
                        <thead style="background:#85C1E9;color:#17202A;">
                            <tr>
                                <th class="text-center" style="width:7rem;">Nº interno</th>
                                <th style="width:8rem;">Nº cheque</th>
                                <th>Banco</th>
                                <th class="text-right" style="width:7rem;">Monto</th>
                                <th style="width:7rem;">Fecha pago</th>
                            </tr>
                        </thead>
                        <tbody id="modal-cobranza-nros-internos-cheque-body"></tbody>
                    </table>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-primary" data-dismiss="modal">
                    Ya los anoté — continuar
                </button>
            </div>
        </div>
    </div>
</div>
