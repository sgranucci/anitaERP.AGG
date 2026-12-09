@php
    $ticketIdIm = (int) ($data->id ?? 0);
    $esIm = ! empty($data->es_incidente_mayor);
@endphp
<div class="card card-outline card-danger form-incidente-mayor">
    <div class="card-header py-2 d-flex align-items-center justify-content-between">
        <strong><i class="fa fa-exclamation-triangle"></i> Incidente mayor — bit&aacute;cora de avances</strong>
        <span id="im-estado-badge" class="badge {{ $esIm ? 'badge-danger' : 'badge-secondary' }}">
            {{ $esIm ? 'Activo' : 'Inactivo' }}
        </span>
    </div>
    <div class="card-body">
        <p class="text-muted small mb-3">
            Registr&aacute; qu&eacute; se hizo, qu&eacute; queda pendiente y cu&aacute;ndo es el pr&oacute;ximo aviso.
            Cada avance env&iacute;a mail a los destinatarios configurados en
            <em>Configuraci&oacute;n → Avisos por m&oacute;dulo</em>.
        </p>

        <div id="im-panel-desactivado" class="alert alert-secondary @if($esIm) d-none @endif">
            Marc&aacute; el ticket como <strong>incidente mayor</strong> en Datos principales y guard&aacute;
            para habilitar la bit&aacute;cora.
        </div>

        <div id="im-panel-activo" class="@if(! $esIm) d-none @endif">
            @if ($ticketIdIm <= 0)
                <div class="alert alert-warning mb-0">
                    Guard&aacute; el ticket primero para poder cargar avances.
                </div>
            @else
                <div class="border rounded p-3 mb-3 bg-light">
                    <div class="form-group">
                        <label for="im_hecho">Qu&eacute; se hizo <span class="text-danger">*</span></label>
                        <textarea id="im_hecho" class="form-control" rows="3" maxlength="5000" placeholder="Acciones realizadas / hallazgos"></textarea>
                    </div>
                    <div class="form-group">
                        <label for="im_pendiente">Qu&eacute; queda pendiente</label>
                        <textarea id="im_pendiente" class="form-control" rows="2" maxlength="5000" placeholder="Próximos pasos"></textarea>
                    </div>
                    <div class="form-group mb-2">
                        <label for="im_proximo_aviso_at">Pr&oacute;ximo aviso</label>
                        <input type="datetime-local" id="im_proximo_aviso_at" class="form-control" style="max-width: 280px;">
                    </div>
                    <button type="button" id="btn-guardar-avance-im" class="btn btn-danger btn-sm">
                        <i class="fa fa-save"></i> Guardar avance y notificar
                    </button>
                    <span id="im-avance-feedback" class="ml-2 small text-muted"></span>
                </div>

                <div class="table-responsive">
                    <table class="table table-sm table-bordered mb-0" id="im-avances-table">
                        <thead style="background:#F5B7B1;color:#17202A;">
                            <tr>
                                <th style="width: 16%;">Fecha/hora</th>
                                <th style="width: 14%;">Usuario</th>
                                <th>Hecho</th>
                                <th>Pendiente</th>
                                <th style="width: 16%;">Pr&oacute;ximo aviso</th>
                            </tr>
                        </thead>
                        <tbody id="tbody-im-avances">
                            <tr class="im-avances-vacio">
                                <td colspan="5" class="text-muted text-center">Sin avances cargados.</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </div>
</div>
