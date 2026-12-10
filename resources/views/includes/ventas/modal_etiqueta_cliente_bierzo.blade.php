@php
    use App\Support\Ventas\ClienteEtiquetaBierzoSupport;
    $opcionesVilla = ClienteEtiquetaBierzoSupport::opcionesVilla();
    $maxEtiquetas = ClienteEtiquetaBierzoSupport::MAX_ETIQUETAS;
@endphp
<div class="modal fade" id="modalEtiquetaClienteBierzo" tabindex="-1" role="dialog"
     aria-labelledby="modalEtiquetaClienteBierzoTitulo" aria-hidden="true">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <div class="modal-header py-2">
                <h5 class="modal-title" id="modalEtiquetaClienteBierzoTitulo">Imprimir etiqueta de cliente</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body py-2">
                <p class="mb-2 small text-muted" id="modalEtiquetaClienteBierzoSubtitulo"></p>
                <div class="form-group mb-2">
                    <label for="modalEtiquetaClienteBierzoCantidad" class="mb-1">Cantidad de etiquetas</label>
                    <input type="number" class="form-control" id="modalEtiquetaClienteBierzoCantidad"
                           min="1" max="{{ $maxEtiquetas }}" step="1" value="1" inputmode="numeric"
                           autocomplete="off" placeholder="1">
                    <small class="form-text text-muted">Máximo {{ $maxEtiquetas }} por impresión.</small>
                </div>
                <div class="form-group mb-2" id="modalEtiquetaClienteBierzoVillaGrupo">
                    <label for="modalEtiquetaClienteBierzoVilla" class="mb-1">Lleva Villafranca?</label>
                    <select class="form-control" id="modalEtiquetaClienteBierzoVilla">
                        @foreach ($opcionesVilla as $valor => $etiqueta)
                            <option value="{{ $valor }}">{{ $etiqueta }}</option>
                        @endforeach
                    </select>
                    <small class="form-text text-muted" id="modalEtiquetaClienteBierzoVillaAyuda">
                        Define qué números SENASA se imprimen (solo en el modelo grande).
                    </small>
                </div>
                <div id="modalEtiquetaClienteBierzoError" class="alert alert-danger py-2 d-none" role="alert"></div>
            </div>
            <div class="modal-footer py-2">
                <button type="button" class="btn btn-secondary btn-sm" data-dismiss="modal">Cancelar</button>
                <button type="button" class="btn btn-success btn-sm" id="modalEtiquetaClienteBierzoImprimir">
                    <i class="fa fa-print"></i> Imprimir
                </button>
            </div>
        </div>
    </div>
</div>
