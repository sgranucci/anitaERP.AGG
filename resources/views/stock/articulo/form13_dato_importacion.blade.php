@php
    $adi = isset($producto) ? ($producto->datoImportacion ?? null) : null;
    $adiCertificado = old('adi_certificado', $adi->certificado ?? '');
    $adiPermiso = old('adi_permiso_transito', $adi->permiso_transito ?? '');
    $adiProcedencia = old('adi_procedencia', $adi->procedencia ?? '');
    $adiSenasa = old('adi_codigo_senasa_texto', $adi->codigo_senasa_texto ?? '');
    $adiLote = old('adi_lote', $adi->lote ?? '');
    $adiElab = old(
        'adi_fecha_elaboracion',
        optional($adi->fecha_elaboracion ?? null)->format('Y-m-d') ?? ''
    );
    $adiVto = old(
        'adi_fecha_vencimiento',
        optional($adi->fecha_vencimiento ?? null)->format('Y-m-d') ?? ''
    );
@endphp
<script>
window.articuloLineasImportacionIds = @json(\App\Support\Stock\ArticuloDatoImportacionSupport::idsLineasImportacion());
</script>
<div id="tab13" class="form13 tab-content" style="display: none">
    <div class="card-body">
        <div class="card card-outline card-info">
            <div class="card-header">
                <h3 class="card-title">Datos de importaci&oacute;n SENASA</h3>
            </div>
            <div class="card-body">
                <p class="text-muted small mb-3" id="adi-ayuda-linea">
                    Solo aplica a l&iacute;neas Importados / Importado pero Nacional.
                    El XML SENASA toma el <strong>permiso de tr&aacute;nsito</strong> en certificadoDeOrigenImportado.
                </p>
                <div class="form-group row">
                    <label for="adi_procedencia" class="col-lg-4 control-label text-right pr-2">Procedencia</label>
                    <div class="col-lg-8">
                        <input type="text" name="adi_procedencia" id="adi_procedencia" class="form-control"
                               maxlength="80" value="{{ $adiProcedencia }}">
                    </div>
                </div>
                <div class="form-group row">
                    <label for="adi_certificado" class="col-lg-4 control-label text-right pr-2">Certificado de origen</label>
                    <div class="col-lg-8">
                        <input type="text" name="adi_certificado" id="adi_certificado" class="form-control"
                               maxlength="30" value="{{ $adiCertificado }}"
                               placeholder="ES3126001671">
                    </div>
                </div>
                <div class="form-group row">
                    <label for="adi_permiso_transito" class="col-lg-4 control-label text-right pr-2">Permiso de tr&aacute;nsito</label>
                    <div class="col-lg-3">
                        <input type="text" name="adi_permiso_transito" id="adi_permiso_transito" class="form-control"
                               maxlength="20" value="{{ $adiPermiso }}"
                               placeholder="43786">
                    </div>
                </div>
                <div class="form-group row">
                    <label for="adi_codigo_senasa_texto" class="col-lg-4 control-label text-right pr-2">C&oacute;digo SENASA (texto)</label>
                    <div class="col-lg-4">
                        <input type="text" name="adi_codigo_senasa_texto" id="adi_codigo_senasa_texto" class="form-control"
                               maxlength="20" value="{{ $adiSenasa }}">
                    </div>
                </div>
                <div class="form-group row">
                    <label for="adi_lote" class="col-lg-4 control-label text-right pr-2">Lote</label>
                    <div class="col-lg-3">
                        <input type="text" name="adi_lote" id="adi_lote" class="form-control"
                               maxlength="10" value="{{ $adiLote }}">
                    </div>
                </div>
                <div class="form-group row">
                    <label for="adi_fecha_elaboracion" class="col-lg-4 control-label text-right pr-2">Fecha elaboraci&oacute;n</label>
                    <div class="col-lg-3">
                        <input type="date" name="adi_fecha_elaboracion" id="adi_fecha_elaboracion" class="form-control"
                               value="{{ $adiElab }}">
                    </div>
                </div>
                <div class="form-group row">
                    <label for="adi_fecha_vencimiento" class="col-lg-4 control-label text-right pr-2">Fecha vencimiento</label>
                    <div class="col-lg-3">
                        <input type="date" name="adi_fecha_vencimiento" id="adi_fecha_vencimiento" class="form-control"
                               value="{{ $adiVto }}">
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
